<?php

namespace App\Jobs\Privacy\FullRecordExport;

use App\Domain\Clinical\Services\CadenaDeHuellas;
use App\Domain\Privacy\Services\FullRecordExport\ExportEvents;
use App\Domain\Privacy\Services\FullRecordExport\PackagePassword;
use App\Domain\Privacy\Services\FullRecordExport\PackageStorage;
use App\Domain\Privacy\Services\FullRecordExport\PatientRecordWriter;
use App\Models\FullRecordExport;
use RuntimeException;

/**
 * Paso 2 (se repite): escribe bloques de pacientes hasta el tope de tiempo o de número del lote y encola el siguiente
 * lote; al terminar la lista, encola el sellado.
 *
 * Antes de cada bloque comprueba que la contraseña siga viva y la renueva (PackagePassword::touch): si caducó, la copia
 * falla y se borra lo escrito, en vez de seguir horas escribiendo expedientes en claro que nunca se podrían cifrar.
 * Reanudable: el avance (`patients_done`) se guarda después de cada bloque y la carpeta de cada paciente se reescribe
 * completa si un lote se repite.
 */
class WriteFullRecordExportBatchJob extends FullRecordExportJob
{
    public int $timeout = 600;

    public function handle(PatientRecordWriter $writer, PackageStorage $storage): void
    {
        $export = $this->export();
        if ($export === null) {
            return;
        }
        $scope = $this->scopeFor($export);
        if ($scope === null) {
            return;
        }
        if (! PackagePassword::touch($export)) {
            $this->failExport($export, 'La contraseña de la copia ya no está disponible en el servidor (se reinició o la copia dejó de avanzar). Vuelve a pedirla.');

            return;
        }

        $staging = $this->stagingDir($export);
        $ids = json_decode((string) @file_get_contents("{$staging}/.pacientes.json"), true);
        if (! is_array($ids)) {
            throw new RuntimeException('Falta la lista de pacientes de la copia.');
        }

        $total = count($ids);
        $done = (int) $export->patients_done;
        $slice = array_slice($ids, $done, max(1, (int) config('copia-completa.batch_patients')));
        // Se vuelve a aplicar el alcance: un paciente que dejó de ser suyo mientras se armaba no entra.
        $stillMine = $slice === [] ? [] : array_flip($scope->patientsQuery()->whereIn('patients.id', $slice)->pluck('patients.id')->map(fn ($id) => (int) $id)->all());

        $deadline = microtime(true) + (int) config('copia-completa.batch_seconds');
        $request = ExportEvents::request($export);
        $index = fopen("{$staging}/.indice.jsonl", 'ab');
        if ($index === false) {
            throw new RuntimeException('No se pudo abrir el índice de la copia.');
        }

        try {
            foreach (array_chunk($slice, max(1, (int) config('copia-completa.chunk_patients')), true) as $chunk) {
                if (! PackagePassword::touch($export)) {
                    $this->failExport($export, 'La contraseña de la copia caducó mientras se armaba. Vuelve a pedirla.');

                    return;
                }
                // Espacio libre antes de cada bloque, no solo al sellar: si se acaba, se borra lo escrito.
                $refusal = $storage->writingRefusal();
                if ($refusal !== null) {
                    $this->failExport($export, $refusal);

                    return;
                }

                $folders = [];
                $positions = [];
                $lastPosition = $done;
                foreach ($chunk as $offset => $patientId) {
                    $lastPosition = $done + $offset + 1;
                    $positions[(int) $patientId] = $lastPosition;
                    if (isset($stillMine[(int) $patientId])) {
                        $folders[(int) $patientId] = sprintf('%05d', $lastPosition);
                    }
                }

                // El plazo se revisa después de cada paciente, no solo entre bloques: un paciente con muchos archivos
                // del sistema anterior o documentos emitidos puede llevarse minutos. Si se pasa, el bloque termina con
                // ese paciente y lo que falta sigue en el siguiente trabajo.
                $files = $missing = $records = 0;
                $timeUp = false;
                // Una lectura por paciente en la bitácora: se sellan juntas al terminar el bloque, no una por una.
                CadenaDeHuellas::enTanda(function () use ($writer, $scope, $folders, $staging, $index, $request, $deadline, $positions, &$files, &$missing, &$records, &$lastPosition, &$timeUp) {
                    $writer->writeChunk($scope, $folders, $staging, function (int $patientId, ?array $summary) use ($index, $request, $deadline, $positions, &$files, &$missing, &$records, &$lastPosition, &$timeUp) {
                        if ($summary !== null) {
                            fwrite($index, json_encode($summary, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE)."\n");
                            ExportEvents::patientIncluded($patientId, $request);
                            $files += $summary['archivos'];
                            $missing += $summary['archivos_faltantes'];
                            $records += $summary['registros'];
                        }
                        if (microtime(true) > $deadline) {
                            $timeUp = true;
                            $lastPosition = $positions[$patientId];

                            return false;
                        }

                        return true;
                    });
                });

                $export->forceFill([
                    'patients_done' => $lastPosition,
                    'files_total' => $export->files_total + $files,
                    'files_missing' => $export->files_missing + $missing,
                    'records_total' => $export->records_total + $records,
                    'progress' => 2 + (int) floor(78 * $lastPosition / max(1, $total)),
                ])->save();

                if ($timeUp || microtime(true) > $deadline) {
                    break;
                }
            }
        } finally {
            if (is_resource($index)) {
                fclose($index);
            }
        }

        $export->refresh();
        if ($export->status !== FullRecordExport::STATUS_BUILDING) {
            return;
        }
        $export->patients_done >= $total
            ? SealFullRecordExportJob::dispatch($export->id)
            : self::dispatch($export->id);
    }
}
