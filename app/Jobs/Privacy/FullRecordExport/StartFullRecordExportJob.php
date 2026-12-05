<?php

namespace App\Jobs\Privacy\FullRecordExport;

use App\Domain\Privacy\Services\FullRecordExport\ExportScope;
use App\Domain\Privacy\Services\FullRecordExport\PackagePassword;
use App\Domain\Privacy\Services\FullRecordExport\PackageStorage;
use App\Models\FullRecordExport;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use RuntimeException;

/**
 * Paso 1: fija la lista de pacientes del alcance, estima cuánto pesará cada uno y revisa que quepa.
 *
 * Si el total pasa del tope por copia, la copia sale por partes: bloques consecutivos de pacientes (en orden de id) de
 * hasta el 90 % del tope cada uno. Esta copia arma la parte que se pidió; la pantalla ofrece pedir la siguiente.
 */
class StartFullRecordExportJob extends FullRecordExportJob
{
    /** Estimado por paciente y por consulta para la parte de datos (JSON + su .js), sin archivos. */
    public const BYTES_PER_PATIENT = 40_000;

    public const BYTES_PER_CONSULTATION = 16_000;

    /** PDF de un documento emitido (se genera con DomPDF al armar la copia; no hay tamaño guardado). */
    public const BYTES_PER_ISSUED_PDF = 150_000;

    /** Imagen de consulta o foto del paciente (no tienen tamaño registrado). */
    public const BYTES_PER_IMAGE = 400_000;

    /** Tamaño supuesto de un archivo del sistema anterior si no se puede medir una muestra. */
    private const LEGACY_DEFAULT_BYTES = 300_000;

    public function handle(PackageStorage $storage): void
    {
        $export = $this->export(FullRecordExport::STATUS_PENDING);
        if ($export === null) {
            return;
        }
        $export->forceFill(['status' => FullRecordExport::STATUS_BUILDING, 'phase' => FullRecordExport::PHASE_COUNTING, 'progress' => 1])->save();

        $scope = $this->scopeFor($export);
        if ($scope === null) {
            return;
        }
        if (! PackagePassword::touch($export)) {
            $this->failExport($export, 'La contraseña de la copia ya no está disponible en el servidor (se reinició o tardó demasiado). Vuelve a pedirla.');

            return;
        }

        $staging = $this->stagingDir($export);
        $storage->ensureDir($staging);

        // Copia por partes: la parte 2 en adelante sigue después del último paciente de la anterior (ver
        // FullRecordExport::previousPartFor), así ningún paciente sale en dos partes ni se queda fuera.
        $part = max(1, (int) $export->part);
        $after = 0;
        if ($part > 1) {
            $previous = FullRecordExport::previousPartFor((int) $export->user_id, $scope->organizationId, $scope->kind, $part, $export->id);
            if ($previous === null) {
                $this->failExport($export, 'No encontramos la parte anterior de tu copia. Empieza otra vez desde la parte 1.');

                return;
            }
            $after = (int) $previous->part_last_patient_id;
        }

        $ids = $scope->patientsQuery()->where('patients.id', '>', $after)->orderBy('patients.id')
            ->pluck('patients.id')->map(fn ($id) => (int) $id)->values()->all();
        if ($part > 1 && $ids === []) {
            $this->failExport($export, 'Tu copia ya está completa en '.($part - 1).' partes: no hay una parte '.$part.'.');

            return;
        }
        $perPatient = $this->estimatePerPatient($scope, $ids);

        // Bloques consecutivos de hasta el 90 % del tope; esta copia es el primero de lo que falta.
        $target = (int) floor((float) config('copia-completa.max_package_gb') * 1073741824 * 0.9);
        $blocks = [[]];
        $sizes = [0];
        foreach ($ids as $id) {
            $bytes = $perPatient[$id];
            $last = count($blocks) - 1;
            if ($blocks[$last] !== [] && $sizes[$last] + $bytes > $target) {
                $blocks[] = [];
                $sizes[] = 0;
                $last++;
            }
            $blocks[$last][] = $id;
            $sizes[$last] += $bytes;
        }
        $partsTotal = $part - 1 + count($blocks);
        $mine = $blocks[0];
        $estimate = $sizes[0];

        if (file_put_contents("{$staging}/.pacientes.json", json_encode($mine)) === false) {
            throw new RuntimeException('No se pudo guardar la lista de pacientes de la copia.');
        }

        $refusal = $storage->refusal($estimate, $export->id);
        if ($refusal !== null) {
            $this->failExport($export, count($mine) === 1 && $partsTotal > 1
                ? 'Un solo paciente de esta parte pesa más que el tope por copia. Escríbenos a soporte para entregártelo aparte.'
                : $refusal);

            return;
        }

        $export->forceFill([
            'part' => $part,
            'parts_total' => $partsTotal,
            'part_first_patient_id' => $mine[0] ?? null,
            'part_last_patient_id' => $mine === [] ? null : $mine[count($mine) - 1],
            'patients_total' => count($mine),
            'patients_done' => 0,
            'estimated_bytes' => $estimate,
            'phase' => FullRecordExport::PHASE_PATIENTS,
            'progress' => 2,
        ])->save();

        WriteFullRecordExportBatchJob::dispatch($export->id);
    }

    /**
     * Estimado por paciente: tamaños registrados de sus archivos, los del sistema anterior (contados y multiplicados
     * por el promedio de una muestra) y su parte de datos. Consultas agrupadas por bloques de 1000 pacientes (nueve por
     * bloque), con la lista de ids ya fijada: no se vuelve a evaluar el alcance en cada tabla.
     *
     * @param  list<int>  $ids
     * @return array<int, int>
     */
    private function estimatePerPatient(ExportScope $scope, array $ids): array
    {
        $estimate = array_fill_keys($ids, self::BYTES_PER_PATIENT);
        $org = $scope->organizationId;
        $add = function (iterable $rows, int $factor = 1) use (&$estimate) {
            foreach ($rows as $row) {
                $id = (int) $row->pid;
                if (isset($estimate[$id])) {
                    $estimate[$id] += (int) $row->total * $factor;
                }
            }
        };

        $legacyFiles = [];
        foreach (array_chunk($ids, 1000) as $chunk) {
            $add(DB::table('clinical_results')->join('stored_files', 'stored_files.id', '=', 'clinical_results.file_id')
                ->whereIn('clinical_results.patient_id', $chunk)->whereNull('clinical_results.deleted_at')
                ->groupBy('clinical_results.patient_id')->selectRaw('clinical_results.patient_id as pid, coalesce(sum(stored_files.size_bytes), 0) as total')->get());
            $add(DB::table('consultation_files')->whereIn('patient_id', $chunk)->groupBy('patient_id')->selectRaw('patient_id as pid, coalesce(sum(file_size), 0) as total')->get());
            $add(DB::table('clinical_media')->whereIn('patient_id', $chunk)->groupBy('patient_id')->selectRaw('patient_id as pid, coalesce(sum(size_bytes), 0) as total')->get());
            $add(DB::table('biosignal_studies')->whereIn('patient_id', $chunk)->whereNull('deleted_at')->groupBy('patient_id')->selectRaw('patient_id as pid, coalesce(sum(size_bytes), 0) as total')->get());
            $add(DB::table('radiology_uploads')->whereIn('patient_id', $chunk)->where('organization_id', $org)->groupBy('patient_id')->selectRaw('patient_id as pid, coalesce(sum(size_bytes), 0) as total')->get());
            $add(DB::table('archivos_medicos')->whereIn('paciente_id', $chunk)->groupBy('paciente_id')->selectRaw('paciente_id as pid, coalesce(sum(tamano_bytes), 0) as total')->get());
            $add(DB::table('consultations')->whereIn('patient_id', $chunk)->where('organization_id', $org)->whereNull('deleted_at')
                ->groupBy('patient_id')->selectRaw('patient_id as pid, count(*) as total')->get(), self::BYTES_PER_CONSULTATION);
            // Lo que no tiene tamaño registrado: PDF de documentos emitidos, imágenes de consulta y foto del paciente.
            $add(DB::table('issued_documents')->whereIn('patient_id', $chunk)->where('organization_id', $org)
                ->groupBy('patient_id')->selectRaw('patient_id as pid, count(*) as total')->get(), self::BYTES_PER_ISSUED_PDF);
            $add(DB::table('consultation_images')->join('consultations', 'consultations.id', '=', 'consultation_images.consultation_id')
                ->whereIn('consultations.patient_id', $chunk)->where('consultations.organization_id', $org)->where('consultation_images.path', 'not like', 'legacy/%')
                ->groupBy('consultations.patient_id')->selectRaw('consultations.patient_id as pid, count(*) as total')->get(), self::BYTES_PER_IMAGE);
            $add(DB::table('patients')->whereIn('id', $chunk)->whereNotNull('profile_photo_path')->where('profile_photo_path', '!=', '')
                ->selectRaw('id as pid, 1 as total')->get(), self::BYTES_PER_IMAGE);

            // Archivos del sistema anterior: los mismos que entran (resultado del establecimiento con su archivo e
            // imágenes de consulta). No tienen tamaño registrado: se cuentan aquí y se multiplican abajo.
            foreach (DB::table('clinical_results')->whereIn('patient_id', $chunk)->where('organization_id', $org)
                ->whereNull('deleted_at')->whereNotNull('legacy_filename')->where('legacy_filename', '!=', '')
                ->groupBy('patient_id')->selectRaw('patient_id as pid, count(*) as total')->get() as $row) {
                $legacyFiles[] = $row;
            }
            foreach (DB::table('consultation_images')->join('consultations', 'consultations.id', '=', 'consultation_images.consultation_id')
                ->whereIn('consultations.patient_id', $chunk)->where('consultations.organization_id', $org)->where('consultation_images.path', 'like', 'legacy/%')
                ->groupBy('consultations.patient_id')->selectRaw('consultations.patient_id as pid, count(*) as total')->get() as $row) {
                $legacyFiles[] = $row;
            }
        }
        if ($legacyFiles !== []) {
            $add($legacyFiles, $this->legacyAverageBytes($scope));
        }

        return $estimate;
    }

    /** Promedio de una muestra de hasta 50 archivos del sistema anterior de este alcance (o un supuesto). */
    private function legacyAverageBytes(ExportScope $scope): int
    {
        $sample = DB::table('clinical_results')->join('patients', 'patients.id', '=', 'clinical_results.patient_id')
            ->whereIn('clinical_results.patient_id', $scope->patientsQuery()->select('patients.id'))
            ->where('clinical_results.organization_id', $scope->organizationId)
            ->whereNotNull('clinical_results.legacy_filename')->where('patients.legacy_id', '>', 0)
            ->limit(50)->get(['patients.legacy_id', 'clinical_results.legacy_filename']);
        $sizes = [];
        foreach ($sample as $row) {
            try {
                $sizes[] = (int) Storage::disk('legacy_v1')->size('archivos/'.(int) $row->legacy_id.'/'.basename((string) $row->legacy_filename));
            } catch (\Throwable) {
                // Archivo que no está: no cuenta para el promedio.
            }
        }

        return $sizes === [] ? self::LEGACY_DEFAULT_BYTES : max(1, (int) (array_sum($sizes) / count($sizes)));
    }
}
