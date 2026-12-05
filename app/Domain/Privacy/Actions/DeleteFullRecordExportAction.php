<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\Services\FullRecordExport\ExportEvents;
use App\Domain\Privacy\Services\FullRecordExport\PackageStorage;
use App\Models\FullRecordExport;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** «Borrar del servidor»: quien pidió la copia la quita antes de que caduque. La fila de bitácora se queda. */
final class DeleteFullRecordExportAction
{
    public function __construct(private readonly PackageStorage $storage) {}

    public function execute(FullRecordExport $export, Request $request): void
    {
        if ($export->status !== FullRecordExport::STATUS_READY || $export->purged_at !== null) {
            throw ValidationException::withMessages(['export' => 'Esta copia ya no está en el servidor.']);
        }

        $this->storage->deleteWorkDir($export);
        $export->forceFill([
            'status' => FullRecordExport::STATUS_DELETED,
            'purged_at' => now(),
            'purge_reason' => 'usuario',
            'path' => null,
        ])->save();

        ExportEvents::byUser('copia_completa.borrada', $export, $request);
    }
}
