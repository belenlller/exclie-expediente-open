<?php

declare(strict_types=1);

namespace Exclie\DataExport\Console;

use Exclie\DataExport\Enums\ExportStatus;
use Exclie\DataExport\Models\DataExport;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Barre los paquetes vencidos. Sin esto, los ZIP no descargados se acumulan en el disco
 * de producción (51 GB libres) hasta llenarlo.
 *
 * Programación: en routes/console.php de la app (Console\Kernel es código muerto en este
 * proyecto). Sugerido: hourly().
 */
class PurgeExpiredExports extends Command
{
    protected $signature = 'data-export:purge';

    protected $description = 'Borra los paquetes de exportación vencidos o ya descargados';

    public function handle(): int
    {
        $purgeable = DataExport::query()
            ->whereNull('purged_at')
            ->whereNotNull('path')
            ->where(function ($q) {
                $q->where('expires_at', '<', now())
                    ->orWhereNotNull('downloaded_at')
                    ->orWhere('created_at', '<', now()->subHours((int) config('data-export.retention_hours')));
            })
            ->get();

        foreach ($purgeable as $export) {
            $disk = Storage::disk($export->disk ?? config('data-export.disk'));

            // Se borra el directorio de la exportación completo, no solo el ZIP.
            $dir = dirname($export->path);
            if ($dir !== '.' && $disk->exists($dir)) {
                $disk->deleteDirectory($dir);
            }

            $export->update([
                'purged_at' => now(),
                'status' => $export->downloaded_at !== null
                    ? ExportStatus::Downloaded
                    : ExportStatus::Expired,
            ]);

            $this->line("Purgada exportación {$export->uuid} ({$export->path})");
        }

        $this->info('Purgadas: '.$purgeable->count());

        return self::SUCCESS;
    }
}
