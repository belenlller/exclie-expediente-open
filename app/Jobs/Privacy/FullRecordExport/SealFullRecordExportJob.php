<?php

namespace App\Jobs\Privacy\FullRecordExport;

use App\Domain\Privacy\Services\FullRecordExport\ExportEvents;
use App\Domain\Privacy\Services\FullRecordExport\PackageDocs;
use App\Domain\Privacy\Services\FullRecordExport\PackagePassword;
use App\Domain\Privacy\Services\FullRecordExport\PackageRefusedException;
use App\Domain\Privacy\Services\FullRecordExport\PackageSealer;
use App\Models\FullRecordExport;
use Illuminate\Support\Facades\File;

/**
 * Paso 3: visor, LEEME y manifiesto; cifra todo en un ZIP AES-256, borra la carpeta de trabajo y la contraseña, y
 * publica la descarga con su caducidad.
 */
class SealFullRecordExportJob extends FullRecordExportJob
{
    public int $timeout = 900;

    public function handle(PackageDocs $docs, PackageSealer $sealer): void
    {
        $export = $this->export();
        if ($export === null) {
            return;
        }
        $scope = $this->scopeFor($export);
        if ($scope === null) {
            return;
        }
        $password = PackagePassword::get($export);
        if ($password === null) {
            $this->failExport($export, 'La contraseña de la copia ya no está disponible en el servidor (se reinició o tardó demasiado). Vuelve a pedirla.');

            return;
        }

        $export->forceFill(['phase' => FullRecordExport::PHASE_SEALING, 'progress' => 80])->save();
        $staging = $this->stagingDir($export);
        $ficha = $docs->write($export, $scope, $staging);

        $shown = 80;
        try {
            $result = $sealer->seal($export, $staging, $password, function (float $rate) use ($export, &$shown) {
                $progress = min(99, 80 + (int) floor(19 * $rate));
                if ($progress > $shown) {
                    $shown = $progress;
                    $export->forceFill(['progress' => $progress])->saveQuietly();
                }
            });
        } catch (PackageRefusedException $refused) {
            $this->failExport($export, $refused->getMessage());

            return;
        } finally {
            unset($password);
        }

        PackagePassword::forget($export);
        File::deleteDirectory($staging);

        $totals = $ficha['totales'];
        $export->forceFill([
            'status' => FullRecordExport::STATUS_READY,
            'phase' => null,
            'progress' => 100,
            'path' => $result['file'],
            'bytes_total' => $result['bytes'],
            'patients_total' => $totals['pacientes'],
            'records_total' => $totals['registros'],
            'files_total' => $totals['archivos'],
            'files_missing' => $totals['archivos_faltantes'],
            'ready_at' => now(),
            'expires_at' => now()->addHours((int) config('copia-completa.link_ttl_hours')),
        ])->save();

        ExportEvents::bySystem('copia_completa.lista', $export, [
            'pacientes' => $totals['pacientes'],
            'archivos' => $totals['archivos'],
            'faltantes' => $totals['archivos_faltantes'],
            'bytes' => $result['bytes'],
        ]);
    }
}
