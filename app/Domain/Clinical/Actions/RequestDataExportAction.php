<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Actions;

use App\Domain\Privacy\Services\FullRecordExport\ExportScope;
use App\Export\ExclieExportProfile;
use App\Models\User;
use Exclie\DataExport\Enums\ExportStatus;
use Exclie\DataExport\Jobs\StartExport;
use Exclie\DataExport\Models\DataExport;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Crea la exportación del expediente del médico y arranca la cadena de jobs.
 *
 * La bitácora (fila en data_exports) se escribe ANTES de generar nada: si el proceso falla
 * a la mitad, igual queda constancia de que se solicitó y quién lo hizo (LFPDPPP 2025).
 */
final readonly class RequestDataExportAction
{
    public function execute(User $owner, ?string $ip = null, ?string $userAgent = null): DataExport
    {
        // Solo el dueño de los datos o el administrador de su establecimiento (2026-11-28). La ruta ya lo niega en el
        // FormRequest; esto cubre el comando de consola (exclie:data-export).
        if (ExportScope::for($owner) === null) {
            throw ValidationException::withMessages([
                'export' => 'Solo el médico titular o el administrador del establecimiento pueden pedir el respaldo.',
            ]);
        }

        // Un respaldo a la vez por titular + cooldown: es un proceso caro.
        $active = DataExport::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->id)
            ->whereIn('status', [ExportStatus::Pending, ExportStatus::Building])
            ->exists();

        if ($active) {
            throw ValidationException::withMessages([
                'export' => 'Ya hay un respaldo en preparación. Espera a que termine.',
            ]);
        }

        $cooldown = (int) config('data-export.cooldown_minutes');
        $recent = DataExport::query()
            ->where('owner_type', $owner->getMorphClass())
            ->where('owner_id', $owner->id)
            ->where('created_at', '>', now()->subMinutes($cooldown))
            ->exists();

        if ($recent) {
            throw ValidationException::withMessages([
                'export' => "Ya generaste un respaldo hace poco. Puedes pedir otro en {$cooldown} minutos.",
            ]);
        }

        $export = DB::transaction(fn () => DataExport::create([
            'owner_type' => $owner->getMorphClass(),
            'owner_id' => $owner->id,
            'status' => ExportStatus::Pending,
            'profile' => ExclieExportProfile::class,
            'label' => app(ExclieExportProfile::class)->label(),
            'consented_at' => now(),
            'consent_version' => '2026-08-19',
            'requested_ip' => $ip,
            'user_agent' => $userAgent !== null ? mb_substr($userAgent, 0, 500) : null,
        ]), attempts: 3);

        StartExport::dispatch($export);

        return $export;
    }
}
