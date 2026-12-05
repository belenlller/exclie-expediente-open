<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\DTOs\RequestFullRecordExportDTO;
use App\Domain\Privacy\Services\FullRecordExport\ExportEvents;
use App\Domain\Privacy\Services\FullRecordExport\ExportScope;
use App\Domain\Privacy\Services\FullRecordExport\PackagePassword;
use App\Domain\Privacy\Services\FullRecordExport\PackageStorage;
use App\Jobs\Privacy\FullRecordExport\StartFullRecordExportJob;
use App\Models\FullRecordExport;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * «Mi copia»: registra la solicitud (bitácora antes de generar nada), guarda la contraseña cifrada en caché y encola la
 * cadena de jobs en la cola de respaldos. Una copia a la vez por usuario, con enfriamiento, y solo si hay espacio.
 */
final class RequestFullRecordExportAction
{
    public const CONSENT_VERSION = '2026-11-28';

    public function __construct(private readonly PackageStorage $storage) {}

    public function execute(User $user, RequestFullRecordExportDTO $dto): FullRecordExport
    {
        $scope = ExportScope::for($user);
        if ($scope === null) {
            throw ValidationException::withMessages(['export' => 'Solo el médico titular o el administrador del establecimiento pueden pedir una copia completa.']);
        }

        // Dos envíos simultáneos pasarían juntos la revisión de «ya hay una activa»: un candado corto por usuario.
        $lock = Cache::lock('copia-completa:pedir:'.$user->id, 30);
        if (! $lock->get()) {
            throw ValidationException::withMessages(['export' => 'Ya estamos registrando una solicitud tuya. Espera un momento.']);
        }

        try {
            return $this->create($user, $scope, $dto);
        } finally {
            $lock->release();
        }
    }

    private function create(User $user, ExportScope $scope, RequestFullRecordExportDTO $dto): FullRecordExport
    {
        $mine = FullRecordExport::query()->where('user_id', $user->id);
        if ((clone $mine)->whereIn('status', [FullRecordExport::STATUS_PENDING, FullRecordExport::STATUS_BUILDING])->exists()) {
            throw ValidationException::withMessages(['export' => 'Ya estamos preparando una copia tuya. Espera a que termine.']);
        }
        // Una parte 2 en adelante solo como continuación de la anterior (y entonces no espera el enfriamiento).
        $continues = $dto->part > 1
            && FullRecordExport::previousPartFor((int) $user->id, $scope->organizationId, $scope->kind, $dto->part) !== null;
        if ($dto->part > 1 && ! $continues) {
            throw ValidationException::withMessages(['export' => "La parte {$dto->part} solo se puede pedir después de terminar la parte anterior. Empieza desde la parte 1."]);
        }
        $cooldown = (int) config('copia-completa.cooldown_minutes');
        if ($cooldown > 0 && ! $continues &&(clone $mine)->where('status', '!=', FullRecordExport::STATUS_FAILED)->where('created_at', '>', now()->subMinutes($cooldown))->exists()) {
            throw ValidationException::withMessages(['export' => "Pediste una copia hace poco. Puedes pedir otra pasados {$cooldown} minutos de la anterior."]);
        }
        // Revisión barata: ¿hay al menos espacio para empezar? El tamaño real se mide al contar y al cifrar.
        $refusal = $this->storage->refusal(0);
        if ($refusal !== null) {
            throw ValidationException::withMessages(['export' => $refusal]);
        }

        $export = DB::transaction(function () use ($user, $scope, $dto) {
            $export = FullRecordExport::create([
                'user_id' => $user->id,
                'organization_id' => $scope->organizationId,
                'scope' => $scope->kind,
                'status' => FullRecordExport::STATUS_PENDING,
                'progress' => 0,
                'part' => $dto->part,
                'encryption' => 'aes-256',
                'format_version' => (string) config('copia-completa.format_version'),
                'consent_version' => self::CONSENT_VERSION,
                'consented_at' => now(),
                'requested_ip' => $dto->ip,
                'user_agent' => $dto->userAgent,
            ]);
            ExportEvents::byUser('copia_completa.solicitada', $export, ExportEvents::request($export));
            PackagePassword::put($export, $dto->password);
            $id = $export->id;
            DB::afterCommit(fn () => StartFullRecordExportJob::dispatch($id));

            return $export;
        }, attempts: 3);

        return $export->refresh();
    }
}
