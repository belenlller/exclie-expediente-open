<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\Services\FullRecordExport\ExportEvents;
use App\Domain\Privacy\Services\FullRecordExport\PackagePassword;
use App\Domain\Privacy\Services\FullRecordExport\PackageStorage;
use App\Models\FullRecordExport;

/**
 * Limpieza de «Mi copia» (tarea programada cada 15 minutos):
 *  - copias listas cuyo enlace caducó: se borra el paquete y queda en la bitácora (copia_completa.caducada);
 *  - copias que dejaron de avanzar (idle_hours) o pasaron del tope total (max_build_hours): se marcan fallidas y se
 *    borra lo armado;
 *  - carpetas en disco sin copia viva (restos de un proceso cortado): se borran.
 * Nunca borra filas: son la bitácora.
 */
final class PurgeFullRecordExportsAction
{
    public function __construct(private readonly PackageStorage $storage) {}

    /** @return array{caducadas:int, atoradas:int, huerfanas:int} */
    public function execute(): array
    {
        $expired = 0;
        FullRecordExport::query()
            ->where('status', FullRecordExport::STATUS_READY)
            ->whereNull('purged_at')
            ->where('expires_at', '<=', now())
            ->orderBy('id')
            ->each(function (FullRecordExport $export) use (&$expired) {
                $this->storage->deleteWorkDir($export);
                $export->forceFill([
                    'status' => FullRecordExport::STATUS_EXPIRED,
                    'purged_at' => now(),
                    'purge_reason' => 'caducidad',
                    'path' => null,
                ])->save();
                ExportEvents::bySystem('copia_completa.caducada', $export, ['descargas' => $export->downloads_count]);
                $expired++;
            });

        $stuck = 0;
        FullRecordExport::query()
            ->whereIn('status', [FullRecordExport::STATUS_PENDING, FullRecordExport::STATUS_BUILDING])
            // Sin avance en idle_hours (la contraseña ya caducó) o más de max_build_hours en total.
            ->where(fn ($q) => $q->where('updated_at', '<', now()->subHours((int) config('copia-completa.idle_hours')))
                ->orWhere('created_at', '<', now()->subHours((int) config('copia-completa.max_build_hours'))))
            ->orderBy('id')
            ->each(function (FullRecordExport $export) use (&$stuck) {
                PackagePassword::forget($export);
                $this->storage->deleteWorkDir($export);
                $export->forceFill([
                    'status' => FullRecordExport::STATUS_FAILED,
                    'phase' => null,
                    'failed_at' => now(),
                    'error' => 'La copia se detuvo sin terminar. Vuelve a pedirla.',
                    'path' => null,
                ])->save();
                ExportEvents::bySystem('copia_completa.fallida', $export, ['motivo' => 'detenida']);
                $stuck++;
            });

        $live = FullRecordExport::query()
            ->whereNull('purged_at')
            ->whereIn('status', [FullRecordExport::STATUS_PENDING, FullRecordExport::STATUS_BUILDING, FullRecordExport::STATUS_READY])
            ->pluck('uuid')->flip();
        $orphans = 0;
        foreach ($this->storage->workDirs() as $dir) {
            if (! isset($live[basename($dir)])) {
                $this->storage->deleteDir($dir);
                $orphans++;
            }
        }

        return ['caducadas' => $expired, 'atoradas' => $stuck, 'huerfanas' => $orphans];
    }
}
