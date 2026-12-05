<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\Services\FullRecordExport\ExportEvents;
use App\Models\FullRecordExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Deja constancia de una descarga de «Mi copia». Se puede bajar varias veces mientras no caduque (un paquete de varios
 * GB puede cortarse y el navegador lo reanuda por partes); cada descarga queda en la bitácora, y las peticiones por
 * partes de una misma descarga (10 minutos) cuentan como una.
 */
final class RecordFullRecordExportDownloadAction
{
    public function execute(FullRecordExport $export, Request $request): void
    {
        if (! Cache::add("copia-completa:descarga:{$export->id}:{$request->user()?->id}", 1, now()->addMinutes(10))) {
            return;
        }

        $export->forceFill([
            'downloads_count' => $export->downloads_count + 1,
            'first_downloaded_at' => $export->first_downloaded_at ?? now(),
            'last_downloaded_at' => now(),
        ])->save();

        ExportEvents::byUser('copia_completa.descargada', $export, $request, ['descarga' => $export->downloads_count]);
    }
}
