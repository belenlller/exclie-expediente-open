<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\Consultation;
use App\Models\ConsultationFile;
use App\Models\Patient;
use App\Models\RadiologyUpload;
use App\Models\StoredFile;
use Illuminate\Support\Collection;

/**
 * Lo que el expediente rediseñado (28-nov-2026) necesita además de sus pestañas:
 *  - cuántos elementos tiene cada pestaña, para mostrar solo las que tienen algo;
 *  - el resumen clínico (última toma de signos, diagnósticos recientes, medicamentos actuales).
 *
 * Trabaja sobre las colecciones que PatientController::show ya cargó, así que no agrega consultas a
 * la base. La excepción es Radiología, cuya lista se arma en el navegador (PacsController::studies):
 * para contarla hacen falta dos COUNT baratos.
 *
 * Visibilidad: las consultas que recibe ya vienen filtradas como las ve el usuario (si no tiene
 * `view_all_consultations`, solo las que él creó). Nada de aquí lee consultas por su cuenta.
 */
final class PatientRecordOverviewService
{
    /** Diagnósticos "activos": los de las últimas N consultas visibles (mismo criterio que el Panel). */
    public const DIAGNOSIS_LOOKBACK = 6;

    public const DIAGNOSIS_LIMIT = 6;

    /** Signos de la última toma: [columna, clave del rango de referencia, etiqueta, unidad]. */
    private const VITALS = [
        ['bp', 'bp_sys', 'Presión', 'mmHg'],
        ['weight_kg', null, 'Peso', 'kg'],
        ['bmi', 'bmi', 'IMC', ''],
        ['pulse', 'hr', 'Pulso', 'lpm'],
        ['temperature_c', 'temp', 'Temp.', '°C'],
        ['oxygen_saturation', 'spo2', 'SpO₂', '%'],
        ['respiratory_rate', 'rr', 'Resp.', 'rpm'],
        ['glucose_mg_dl', 'glucose', 'Glucosa', 'mg/dL'],
    ];

    /**
     * Cuenta de cada pestaña del expediente, con las mismas claves que usa la pantalla.
     * `$radiologyStudies` sale de radiologyStudyCount() (lo único que pide consultas a la base).
     *
     * @param  Collection<int, Consultation>  $consultations  visibles, con `prescriptions` cargadas
     * @return array<string, int>
     */
    public function tabCounts(
        Collection $consultations,
        Collection $results,
        Collection|array $sharedResources,
        Collection|array $insuranceReports,
        Collection|array $images,
        Collection $biosignals,
        int $radiologyStudies,
        Collection $dermatomes,
        Collection|array $questionnaires,
    ): array {
        return [
            // Una receta por consulta con al menos un medicamento (así las lista la pestaña).
            'recetas' => $consultations->filter(fn (Consultation $c) => $c->relationLoaded('prescriptions') && $c->prescriptions->isNotEmpty())->count(),
            'resultados' => $results->count(),
            'archivos_medico' => count($sharedResources),
            'seguros' => count($insuranceReports),
            'fotos' => count($images),
            'biosignals' => $biosignals->count(),
            'radiologia' => $radiologyStudies,
            'dermatomas' => $dermatomes->count(),
            'cuestionarios' => count($questionnaires),
        ];
    }

    /**
     * Número de estudios que lista la pestaña Radiología (PacsController::studies), con sus mismas
     * reglas: estudios de cargas completadas con UID real o enlace PACS (únicos), DICOM local que no
     * está respaldado por uno de esos, y ZIP/DCM legacy de consultation_files.
     *
     * @param  Collection<int, RadiologyUpload>  $completedUploads  con `file_path` y `studies_json`
     */
    public function radiologyStudyCount(Patient $patient, Collection $completedUploads): int
    {
        $healthcare = $completedUploads
            ->flatMap(function (RadiologyUpload $upload) {
                $studies = $upload->studies_json;
                $studies = is_string($studies) ? (json_decode($studies, true) ?: []) : (is_array($studies) ? $studies : []);

                return collect($studies)
                    ->filter(fn ($s) => is_array($s) && (! empty($s['study_instance_uid']) || RadiologyUpload::studyHasPacsLink($s)))
                    ->map(fn (array $s) => RadiologyUpload::studyHasPacsLink($s) ? 'pacs-'.$upload->id : 'hc-'.$s['study_instance_uid']);
            })
            ->unique()
            ->count();

        $backedPaths = $completedUploads
            ->filter(function (RadiologyUpload $upload) {
                $studies = is_array($upload->studies_json) ? $upload->studies_json : [];

                return ! empty($upload->file_path) && collect($studies)->contains(fn ($s) => is_array($s) && ! empty($s['study_instance_uid']));
            })
            ->pluck('file_path')
            ->values()
            ->all();

        $prefix = "patients/{$patient->id}/";
        $local = StoredFile::query()
            ->where(function ($q) use ($prefix) {
                foreach (["{$prefix}radiology/dicom/", "{$prefix}dicom/", "{$prefix}dicom_uploads/"] as $p) {
                    $q->orWhere('path', 'like', $p.'%');
                }
            })
            ->when($backedPaths !== [], fn ($q) => $q->whereNotIn('path', $backedPaths))
            ->count();

        $legacy = ConsultationFile::query()
            ->whereHas('consultation', fn ($q) => $q->where('patient_id', $patient->id))
            ->where(function ($q) {
                $q->where('file_type', 'like', '%zip%')
                    ->orWhere('file_name', 'like', '%.zip')
                    ->orWhere('file_name', 'like', '%.dcm');
            })
            ->count();

        return $healthcare + $local + $legacy;
    }

    /**
     * Resumen clínico del panel derecho.
     *
     * @param  Collection<int, Consultation>  $consultations  visibles, más recientes primero, con `diagnoses` y `prescriptions`
     * @param  array<string, array<string, mixed>>  $referenceRanges  PatientController::getReferenceRanges
     * @return array<string, mixed>
     */
    public function clinicalSummary(Collection $consultations, array $referenceRanges, int $antecedentsCount): array
    {
        $dated = $consultations->filter(fn (Consultation $c) => $c->consulted_at !== null)->values();

        return [
            'last_vitals' => $this->lastVitals($dated, $referenceRanges),
            'diagnoses' => $this->recentDiagnoses($dated),
            'medications' => $this->currentMedications($dated),
            'antecedents_count' => $antecedentsCount,
            'last_visit_at' => $dated->first()?->consulted_at?->format('Y-m-d\TH:i:s'),
        ];
    }

    /**
     * Diagnósticos de todas las consultas visibles, para `historicalDiagnoses` (sin otra consulta a la base
     * y sin los de consultas que el usuario no puede ver).
     *
     * @param  Collection<int, Consultation>  $consultations
     * @return Collection<int, array<string, mixed>>
     */
    public function historicalDiagnoses(Collection $consultations): Collection
    {
        return $consultations
            ->flatMap(fn (Consultation $c) => $c->diagnoses->map(fn ($d) => [
                'code' => $d->code,
                'name' => $d->description,
                'code_system' => $d->code_system,
                'date' => $c->consulted_at?->format('Y-m-d H:i:s'),
                'consultation_id' => $c->id,
            ]))
            ->sortByDesc('date')
            ->unique('name')
            ->values();
    }

    /**
     * Puntos de signos de las consultas visibles (misma forma que el antiguo getVitalSignsChartData:
     * las 20 más antiguas en orden cronológico).
     *
     * @param  Collection<int, Consultation>  $consultations
     * @return array<string, Collection<int, array<string, mixed>>>
     */
    public function vitalSignsChart(Collection $consultations): array
    {
        $rows = $consultations->filter(fn (Consultation $c) => $c->consulted_at !== null)
            ->sortBy('consulted_at')
            ->take(20)
            ->values();
        $series = fn (string $col) => $rows->map(fn ($c) => ['date' => $c->consulted_at->format('Y-m-d'), 'value' => $c->{$col}])
            ->filter(fn ($p) => $p['value'] !== null)->values();

        return [
            'weight' => $series('weight_kg'),
            'bmi' => $series('bmi'),
            'glucose' => $series('glucose_mg_dl'),
            'blood_pressure' => $rows->map(fn ($c) => ['date' => $c->consulted_at->format('Y-m-d'), 'systolic' => $c->bp_systolic, 'diastolic' => $c->bp_diastolic])
                ->filter(fn ($p) => $p['systolic'] !== null && $p['diastolic'] !== null)->values(),
            'oxygen' => $series('oxygen_saturation'),
            'pulse' => $series('pulse'),
        ];
    }

    /**
     * Marca de resultados con valor numérico fuera de su rango de referencia: [id => 'alto'|'bajo'].
     * Solo cuando el dato existe (valor numérico y rango legible); si no, no se marca nada.
     *
     * @param  Collection<int, \App\Models\ClinicalResult>  $results
     * @return array<int, string>
     */
    public function resultFlags(Collection $results): array
    {
        $flags = [];
        foreach ($results as $r) {
            $value = $r->numeric_value ?? null;
            if ($value === null || ! is_numeric($value)) {
                continue;
            }
            $flag = $this->rangeFlag((float) $value, $r->reference_range ?? null);
            if ($flag !== null) {
                $flags[(int) $r->id] = $flag;
            }
        }

        return $flags;
    }

    // -------------------------------------------------------------------

    /** @param Collection<int, Consultation> $dated */
    private function lastVitals(Collection $dated, array $ranges): ?array
    {
        $c = $dated->first(fn (Consultation $c) => $c->bp_systolic !== null || $c->weight_kg !== null || $c->pulse !== null
            || $c->temperature_c !== null || $c->oxygen_saturation !== null || $c->glucose_mg_dl !== null || $c->bmi !== null);
        if (! $c) {
            return null;
        }

        $items = [];
        foreach (self::VITALS as [$col, $rangeKey, $label, $unit]) {
            if ($col === 'bp') {
                if ($c->bp_systolic === null || $c->bp_diastolic === null) {
                    continue;
                }
                $status = $this->worst(
                    $this->vitalStatus($ranges['bp_sys'] ?? null, (float) $c->bp_systolic),
                    $this->vitalStatus($ranges['bp_dia'] ?? null, (float) $c->bp_diastolic),
                );
                $items[] = ['key' => 'bp', 'label' => $label, 'value' => ((int) $c->bp_systolic).'/'.((int) $c->bp_diastolic), 'unit' => $unit, 'status' => $status];

                continue;
            }
            $v = $c->{$col};
            if ($v === null || $v === '') {
                continue;
            }
            $num = (float) $v;
            $items[] = [
                'key' => $col,
                'label' => $label,
                'value' => $this->formatNumber($num),
                'unit' => $unit,
                'status' => $rangeKey ? $this->vitalStatus($ranges[$rangeKey] ?? null, $num) : null,
            ];
        }

        return $items === [] ? null : [
            'date' => $c->consulted_at->format('Y-m-d\TH:i:s'),
            'consultation_id' => $c->id,
            'items' => $items,
        ];
    }

    /** @param Collection<int, Consultation> $dated */
    private function recentDiagnoses(Collection $dated): array
    {
        // "Desde": la primera consulta visible donde aparece (todas las visibles ya están en memoria).
        $since = [];
        foreach ($dated->reverse() as $c) {
            foreach ($c->diagnoses as $d) {
                $key = mb_strtolower(trim((string) $d->description));
                $since[$key] ??= $c->consulted_at->format('Y-m-d');
            }
        }

        $out = [];
        $seen = [];
        foreach ($dated->take(self::DIAGNOSIS_LOOKBACK) as $c) {
            foreach ($c->diagnoses->sortByDesc('is_primary') as $d) {
                $label = trim((string) $d->description);
                $key = mb_strtolower($label);
                if ($label === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $out[] = [
                    'label' => $label,
                    'code' => $d->code_system !== 'custom' ? $d->code : null,
                    'since' => $since[$key] ?? null,
                    'last' => $c->consulted_at->format('Y-m-d'),
                ];
                if (count($out) >= self::DIAGNOSIS_LIMIT) {
                    return $out;
                }
            }
        }

        return $out;
    }

    /** Receta de la consulta visible más reciente que tiene medicamentos (criterio del Panel). */
    private function currentMedications(Collection $dated): ?array
    {
        /** @var Consultation|null $c */
        $c = $dated->first(fn (Consultation $c) => $c->prescriptions->isNotEmpty());
        if (! $c) {
            return null;
        }

        return [
            'date' => $c->consulted_at->format('Y-m-d\TH:i:s'),
            'consultation_id' => $c->id,
            'items' => $c->prescriptions->map(fn ($rx) => [
                'medication' => trim((string) $rx->medication),
                'detail' => trim(implode(' · ', array_filter([$rx->dosage, $rx->frequency, $rx->duration]))),
            ])->values()->all(),
        ];
    }

    /** 'normal' | 'vigilar' | 'fuera' | null (sin rango), con la regla de Panel.vue (rangeStatus). */
    private function vitalStatus(?array $range, float $value): ?string
    {
        if (! $range) {
            return null;
        }
        $in = fn ($pair) => is_array($pair) && count($pair) === 2 && ! ((float) $pair[0] === 0.0 && (float) $pair[1] === 0.0)
            && $value >= (float) $pair[0] && $value <= (float) $pair[1];

        if ($in($range['normal'] ?? null)) {
            return 'normal';
        }

        return $in($range['warn'] ?? null) ? 'vigilar' : 'fuera';
    }

    private function worst(?string $a, ?string $b): ?string
    {
        $rank = ['fuera' => 2, 'vigilar' => 1, 'normal' => 0];

        return ($rank[$a] ?? -1) >= ($rank[$b] ?? -1) ? $a : $b;
    }

    /** 'alto' | 'bajo' | null según un rango «a-b», «< b» o «> a» (misma lectura que PatientPanelService). */
    private function rangeFlag(float $value, ?string $range): ?string
    {
        if (! $range) {
            return null;
        }
        $r = str_replace(',', '.', $range);

        if (preg_match('/(-?\d+(?:\.\d+)?)\s*(?:-|–|a)\s*(-?\d+(?:\.\d+)?)/u', $r, $m)) {
            [$min, $max] = [(float) $m[1], (float) $m[2]];
            if ($min > $max) {
                return null;
            }

            return $value < $min ? 'bajo' : ($value > $max ? 'alto' : null);
        }
        if (preg_match('/^\s*(?:<|≤|<=|menor (?:a|de))\s*(\d+(?:\.\d+)?)/u', $r, $m)) {
            return $value > (float) $m[1] ? 'alto' : null;
        }
        if (preg_match('/^\s*(?:>|≥|>=|mayor (?:a|de))\s*(\d+(?:\.\d+)?)/u', $r, $m)) {
            return $value < (float) $m[1] ? 'bajo' : null;
        }

        return null;
    }

    private function formatNumber(float $n): string
    {
        return rtrim(rtrim(number_format($n, 1, '.', ''), '0'), '.');
    }
}
