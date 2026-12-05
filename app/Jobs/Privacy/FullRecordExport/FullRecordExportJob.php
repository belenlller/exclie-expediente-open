<?php

namespace App\Jobs\Privacy\FullRecordExport;

use App\Domain\Privacy\Services\FullRecordExport\ExportEvents;
use App\Domain\Privacy\Services\FullRecordExport\ExportScope;
use App\Domain\Privacy\Services\FullRecordExport\PackagePassword;
use App\Domain\Privacy\Services\FullRecordExport\PackageStorage;
use App\Models\FullRecordExport;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Base de la cadena de «Mi copia»: StartFullRecordExportJob → WriteFullRecordExportBatchJob (n veces) →
 * SealFullRecordExportJob. Cada job lleva solo el id de la copia (nunca la contraseña) y corre en la cola de respaldos,
 * que tiene worker propio. Cada paso es corto o reanudable, así sobrevive al --timeout y al reinicio horario del worker.
 */
abstract class FullRecordExportJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 2;

    public function __construct(public int $exportId)
    {
        $this->onQueue((string) config('copia-completa.queue'));
        $this->onConnection(config('copia-completa.connection'));
    }

    /** La copia, si sigue armándose; si no, null (otro proceso la terminó, la canceló o falló). */
    protected function export(string ...$statuses): ?FullRecordExport
    {
        $export = FullRecordExport::query()->find($this->exportId);

        return $export !== null && in_array($export->status, $statuses ?: [FullRecordExport::STATUS_BUILDING], true) ? $export : null;
    }

    /** El alcance de hoy de quien la pidió. Si cambió (otro establecimiento, otro rol), la copia se detiene. */
    protected function scopeFor(FullRecordExport $export): ?ExportScope
    {
        $owner = $export->user;
        $scope = $owner !== null ? ExportScope::for($owner) : null;
        if ($scope === null || $scope->organizationId !== (int) $export->organization_id || $scope->kind !== $export->scope) {
            $this->failExport($export, 'Tu cuenta ya no tiene el mismo acceso que cuando pediste la copia. Vuelve a pedirla.');

            return null;
        }

        return $scope;
    }

    protected function stagingDir(FullRecordExport $export): string
    {
        return $export->workDir().'/staging';
    }

    /** Marca la copia como fallida, borra lo que se alcanzó a armar y la contraseña, y lo deja en la bitácora. */
    protected function failExport(FullRecordExport $export, string $message, ?Throwable $error = null): void
    {
        PackagePassword::forget($export);
        try {
            app(PackageStorage::class)->deleteWorkDir($export);
        } catch (Throwable) {
            // La limpieza de huérfanas (exclie:copia-completa:purgar) la vuelve a intentar.
        }
        $export->forceFill([
            'status' => FullRecordExport::STATUS_FAILED,
            'phase' => null,
            'failed_at' => now(),
            'error' => mb_substr($message, 0, 500),
            'path' => null,
        ])->save();

        if ($error !== null) {
            Log::error('Mi copia: no se pudo generar', ['copia' => $export->uuid, 'error' => get_class($error).': '.mb_substr($error->getMessage(), 0, 300)]);
        }
        ExportEvents::bySystem('copia_completa.fallida', $export, ['motivo' => mb_substr($message, 0, 200)]);
    }

    public function failed(Throwable $error): void
    {
        $export = FullRecordExport::query()->find($this->exportId);
        if ($export !== null && $export->isActive()) {
            $this->failExport($export, 'No se pudo generar la copia. Vuelve a pedirla; si se repite, escríbenos a soporte.', $error);
        }
    }
}
