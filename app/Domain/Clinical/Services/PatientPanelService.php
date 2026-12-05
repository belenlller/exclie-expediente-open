<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\BiosignalStudy;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\PatientAnthropometric;
use App\Models\PatientMeasurement;
use App\Models\PatientMedication;
use App\Models\RadiologyUpload;
use App\Models\StoredFile;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Panel clínico del paciente (vista del médico, /v2/patients/{id}/panel).
 *
 * Junta en un solo payload lo que el EMR guarda en lugares distintos:
 *  - Signos vitales de cada consulta (columnas de `consultations`).
 *  - Antropometría (`patient_anthropometrics`): la captura el módulo de Dietas, la consulta de
 *    Nutrición/Bariatría (SyncNutritionAnthropometryAction) y las cargas de datos. Antes el panel
 *    solo leía las columnas de la consulta, así que un paciente con el peso registrado aquí salía
 *    «sin datos» (2026-11-09).
 *  - Capa reportada por el paciente (`patient_measurements`, app/portal «Mi Salud»): se entrega
 *    aparte y marcada; nunca se mezcla con el registro clínico.
 *  - Laboratorios (`clinical_results`): tendencia de los que tienen valor numérico y lista de los
 *    recientes (incluye los que solo traen texto o archivo).
 *  - Estudios (bioseñales, radiología y DICOM local) y tratamiento (receta más reciente).
 *
 * Visibilidad: las consultas pasan por el DoctorPatientScope (relación del paciente) y, si el médico
 * no tiene `view_all_consultations`, solo cuentan las que él creó (misma regla que el expediente).
 */
final class PatientPanelService
{
    public const CONSULTATION_LIMIT = 80;

    public const SERIES_LIMIT = 60;

    /** Analitos que se muestran primero si existen (clave normalizada => orden). */
    private const KEY_LABS = [
        'hba1c' => ['hba1c', 'a1c', 'hemoglobina glucosilada', 'hemoglobina glicosilada'],
        'glucosa' => ['glucosa'],
        'ldl' => ['ldl'],
        'hdl' => ['hdl'],
        'colesterol' => ['colesterol'],
        'trigliceridos' => ['triglicerid'],
        'alt' => ['alt', 'tgp', 'alanina'],
        'ast' => ['ast', 'tgo', 'aspartato'],
        'acido_urico' => ['acido urico'],
        'creatinina' => ['creatinina'],
        'hemoglobina' => ['hemoglobina'],
        'tsh' => ['tsh'],
    ];

    public function build(Patient $patient, bool $canViewAllConsultations, ?int $userId): array
    {
        $consultationsQuery = $this->visibleConsultationsQuery($patient, $canViewAllConsultations, $userId);
        $consultationsTotal = (clone $consultationsQuery)->count();
        $firstConsultationAt = (clone $consultationsQuery)->min('consulted_at');
        // Las más recientes primero: el límite corta las más viejas, no las de hoy.
        $consultations = $consultationsQuery
            ->with([
                'prescriptions:id,consultation_id,medication,dosage,frequency,duration,route,presentation',
                'diagnoses:id,consultation_id,code_system,code,description,is_primary',
            ])
            ->orderByDesc('consulted_at')
            ->limit(self::CONSULTATION_LIMIT)
            ->get();

        // Las más recientes (el límite corta lo más viejo) y luego en orden cronológico:
        // si hay dos registros el mismo día, gana el último.
        $anthropometrics = PatientAnthropometric::query()
            ->where('patient_id', $patient->id)
            ->orderByDesc('recorded_at')
            ->limit(300)
            ->get()
            ->sortBy('recorded_at');

        $reported = PatientMeasurement::query()
            ->where('patient_id', $patient->id)
            ->orderByDesc('measured_at')
            ->limit(600)
            ->get()
            ->sortBy('measured_at');

        $series = app(VitalSeriesMerger::class)->merge($consultations, $anthropometrics, self::SERIES_LIMIT);
        $results = $this->clinicalResults($patient);

        return [
            'summary' => [
                'consultations_count' => $consultationsTotal,
                'first_consultation_at' => $firstConsultationAt ? substr((string) $firstConsultationAt, 0, 10) : null,
                'last_consultation_at' => $consultations->first()?->consulted_at?->format('Y-m-d'),
                'age' => $patient->birth_date?->age,
                'restricted_to_own_consultations' => ! $canViewAllConsultations,
            ],
            'vitals' => $series,
            'reported' => $this->reportedSeries($reported),
            'labs' => [
                'trends' => $this->labTrends($results),
                'recent' => $this->recentResults($results),
                'total' => $results->count(),
            ],
            'studies' => $this->studies($patient),
            'treatment' => $this->treatment($consultations, $patient),
            'diagnoses' => $this->recentDiagnoses($consultations),
        ];
    }

    /**
     * Resumen compacto para el Residente (Regla 12): mismo origen de datos que el panel.
     */
    public function summaryForAssistant(Patient $patient, bool $canViewAllConsultations, ?int $userId): array
    {
        $panel = $this->build($patient, $canViewAllConsultations, $userId);

        $trend = function (array $points, string $unit): ?array {
            if ($points === []) {
                return null;
            }
            $first = $points[0];
            $last = $points[count($points) - 1];

            return array_filter([
                'primero' => "{$first['value']} {$unit} ({$first['date']})",
                'ultimo' => "{$last['value']} {$unit} ({$last['date']})",
                'cambio' => count($points) > 1 ? round($last['value'] - $first['value'], 1).' '.$unit : null,
                'registros' => count($points),
            ], fn ($v) => $v !== null);
        };

        $lastBp = $panel['vitals']['bp'] === [] ? null : end($panel['vitals']['bp']);

        return [
            'consultas_visibles' => $panel['summary']['consultations_count'],
            'peso' => $trend($panel['vitals']['weight'], 'kg'),
            'imc' => $trend($panel['vitals']['bmi'], 'kg/m²'),
            'cintura' => $trend($panel['vitals']['waist'], 'cm'),
            'ultima_ta' => $lastBp ? "{$lastBp['value']}/{$lastBp['value2']} mmHg ({$lastBp['date']})" : null,
            'laboratorios' => array_map(fn ($l) => array_filter([
                'analito' => $l['title'],
                'ultimo' => "{$l['last']['value']} {$l['unit']} ({$l['last']['date']})",
                'anterior' => $l['previous'] ? "{$l['previous']['value']} {$l['unit']} ({$l['previous']['date']})" : null,
                'referencia' => $l['reference_range'],
                'fuera_de_rango' => $l['flag'],
            ]), $panel['labs']['trends']),
            'estudios_recientes' => array_map(fn ($s) => "{$s['date']} · {$s['title']} ({$s['kind_label']})", $panel['studies']),
            'tratamiento_mas_reciente' => $panel['treatment']['current'] ? [
                'fecha' => $panel['treatment']['current']['date'],
                'medicamentos' => array_map(
                    fn ($i) => trim("{$i['medication']} {$i['dosage']} {$i['frequency']} {$i['duration']}"),
                    $panel['treatment']['current']['items']
                ),
            ] : null,
            'mediciones_reportadas_por_paciente' => array_map(
                fn ($points) => count($points),
                array_filter($panel['reported'], fn ($p) => $p !== [])
            ),
        ];
    }

    /**
     * ¿El usuario ve todas las consultas del paciente o solo las que él creó? Misma regla que
     * PatientController::canViewAllConsultations (expediente y panel): admin, creador del paciente o
     * pivote `doctor_patient` con permissions.view_all_consultations. La usa el Residente.
     */
    public function canViewAllConsultations(Patient $patient, User $user): bool
    {
        if ($user->hasRole(['Super Admin', 'Administrador'])) {
            return true;
        }
        if ((int) $patient->created_by_user_id === (int) $user->id) {
            return true;
        }

        $pivot = $patient->doctors()->where('users.id', $user->id)->first();
        if (! $pivot) {
            return false;
        }
        $permissions = $pivot->pivot->permissions ?? null;
        $permissions = is_string($permissions) ? json_decode($permissions, true) : $permissions;

        return is_array($permissions) && ! empty($permissions['view_all_consultations']);
    }

    // -------------------------------------------------------------------
    // Consultas visibles
    // -------------------------------------------------------------------

    private function visibleConsultationsQuery(Patient $patient, bool $canViewAll, ?int $userId): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        $query = $patient->consultations()->whereNotNull('consulted_at');

        if (! $canViewAll && $userId) {
            $query->where('created_by_user_id', $userId);
        }

        return $query;
    }

    // -------------------------------------------------------------------
    // Capa reportada por el paciente (no es registro clínico)
    // -------------------------------------------------------------------

    private function reportedSeries(Collection $reported): array
    {
        $map = ['weight' => 'weight', 'bp' => 'bp', 'glucose' => 'glucose', 'pulse' => 'pulse', 'sat' => 'sat', 'temp' => 'temp'];
        $out = array_fill_keys(array_values($map), []);
        $tz = function_exists('orgTimezone') ? orgTimezone() : config('app.timezone');

        foreach ($reported as $m) {
            $key = $map[$m->type] ?? null;
            if ($key === null || $m->measured_at === null || $m->value === null) {
                continue;
            }
            // measured_at se guarda en UTC (now()); la fecha se muestra en la zona de la organización.
            $date = Carbon::parse($m->measured_at)->setTimezone($tz)->format('Y-m-d');
            $point = [
                'date' => $date,
                'value' => round((float) $m->value, 2),
                'source' => 'paciente',
                'validated' => $m->validated_at !== null,
            ];
            if ($key === 'bp') {
                if ($m->value2 === null) {
                    continue;
                }
                $point['value2'] = round((float) $m->value2, 2);
            }
            $out[$key][$date] = $point; // la última del día
        }

        return array_map(fn ($points) => array_slice(array_values($points), -self::SERIES_LIMIT), $out);
    }

    // -------------------------------------------------------------------
    // Laboratorios
    // -------------------------------------------------------------------

    private function clinicalResults(Patient $patient): Collection
    {
        return $patient->clinicalResults()
            ->orderByDesc('observed_at')
            ->orderByDesc('id')
            ->limit(400)
            ->get(['id', 'patient_id', 'consultation_id', 'title', 'result_text', 'numeric_value', 'unit', 'reference_range', 'observed_at', 'file_id', 'link', 'created_at']);
    }

    private function labTrends(Collection $results): array
    {
        $groups = $results
            ->filter(fn (ClinicalResult $r) => $r->numeric_value !== null && is_numeric($r->numeric_value) && trim((string) $r->title) !== '')
            ->groupBy(fn (ClinicalResult $r) => $this->normalizeTitle($r->title));

        $trends = $groups->map(function (Collection $items, string $key) {
            $points = $items
                ->map(fn (ClinicalResult $r) => [
                    'date' => ($r->observed_at ?? $r->created_at)?->format('Y-m-d'),
                    'value' => round((float) $r->numeric_value, 2),
                ])
                ->filter(fn ($p) => $p['date'] !== null)
                ->sortBy('date')
                ->values()
                ->all();

            if ($points === []) {
                return null;
            }

            $latest = $items->first(); // ya vienen de la más reciente a la más vieja
            $last = $points[count($points) - 1];
            $previous = count($points) > 1 ? $points[count($points) - 2] : null;

            return [
                'key' => $key,
                'title' => trim((string) $latest->title),
                'unit' => $latest->unit,
                'reference_range' => $latest->reference_range,
                'points' => array_slice($points, -12),
                'last' => $last,
                'previous' => $previous,
                'delta' => $previous ? round($last['value'] - $previous['value'], 2) : null,
                'flag' => $this->rangeFlag($last['value'], $latest->reference_range),
                'priority' => $this->labPriority($key),
            ];
        })->filter()->values();

        return $trends
            ->sort(fn ($a, $b) => [$a['priority'], $b['last']['date']] <=> [$b['priority'], $a['last']['date']])
            ->take(12)
            ->map(function ($t) {
                unset($t['priority']);

                return $t;
            })
            ->values()
            ->all();
    }

    private function recentResults(Collection $results): array
    {
        // Los numéricos ya salen como tendencia: aquí van los de texto o archivo (biometrías, reportes, PDF).
        return $results->filter(fn (ClinicalResult $r) => $r->numeric_value === null)->take(8)->map(fn (ClinicalResult $r) => [
            'id' => $r->id,
            'title' => trim((string) ($r->title ?: 'Resultado')),
            'date' => ($r->observed_at ?? $r->created_at)?->format('Y-m-d'),
            'value' => $r->numeric_value !== null ? round((float) $r->numeric_value, 2) : null,
            'unit' => $r->unit,
            'reference_range' => $r->reference_range,
            'excerpt' => $r->result_text ? Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($r->result_text))), 140) : null,
            'has_attachment' => (bool) ($r->file_id || $r->link),
        ])->values()->all();
    }

    private function normalizeTitle(?string $title): string
    {
        $t = Str::of((string) $title)->ascii()->lower()->replaceMatches('/[^a-z0-9%]+/', ' ')->squish()->toString();

        return $t === '' ? 'resultado' : $t;
    }

    private function labPriority(string $normalized): int
    {
        $i = 0;
        foreach (self::KEY_LABS as $needles) {
            foreach ($needles as $needle) {
                // Coincidencia por palabra completa: «alt» no debe atrapar «alta».
                if (preg_match('/(^|\s)'.preg_quote($needle, '/').'(\s|$)/', $normalized)) {
                    return $i;
                }
            }
            $i++;
        }

        return 100;
    }

    /** 'alto' | 'bajo' | null según un rango «a-b», «< b» o «> a» (si se puede leer). */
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

    // -------------------------------------------------------------------
    // Estudios
    // -------------------------------------------------------------------

    private function studies(Patient $patient): array
    {
        $items = collect();

        foreach ($patient->biosignalStudies()->whereIn('status', ['ready', 'processing', 'pending'])->latest()->limit(10)->get() as $b) {
            $items->push([
                'id' => 'bio-'.$b->id,
                'kind' => 'biosignal',
                'kind_label' => strtoupper((string) ($b->file_type ?: 'Bioseñal')),
                'title' => $b->original_filename ?: 'Estudio de bioseñales',
                'date' => $b->created_at?->format('Y-m-d'),
                'status' => $b->status,
                'tab' => 'biosignals',
            ]);
        }

        $radiology = $patient->radiologyUploads()->where('status', 'completed')->latest()->limit(10)->get();
        foreach ($radiology as $r) {
            $studies = is_string($r->studies_json) ? json_decode($r->studies_json, true) : ($r->studies_json ?? []);
            $items->push([
                'id' => 'rad-'.$r->id,
                'kind' => 'radiology',
                'kind_label' => 'Imagen DICOM',
                'title' => $r->original_name ?: 'Estudio de imagen',
                'date' => $r->created_at?->format('Y-m-d'),
                'status' => 'ready',
                'detail' => is_array($studies) && count($studies) ? count($studies).' estudio(s)' : null,
                'tab' => 'radiologia',
            ]);
        }

        // DICOM local (zip/dcm guardado en el disco del servidor, visor LocalDicomService).
        $prefix = "patients/{$patient->id}/";
        $alreadyListed = $radiology->pluck('file_path')->filter()->all();
        $localDicom = StoredFile::query()
            ->where(function ($q) use ($prefix) {
                foreach (["{$prefix}radiology/dicom/", "{$prefix}dicom/", "{$prefix}dicom_uploads/"] as $p) {
                    $q->orWhere('path', 'like', $p.'%');
                }
            })
            ->when($alreadyListed !== [], fn ($q) => $q->whereNotIn('path', $alreadyListed))
            ->latest()
            ->limit(10)
            ->get();
        foreach ($localDicom as $f) {
            $items->push([
                'id' => 'dcm-'.$f->id,
                'kind' => 'radiology',
                'kind_label' => 'Imagen DICOM',
                'title' => $f->original_name ?: 'Estudio DICOM',
                'date' => $f->created_at?->format('Y-m-d'),
                'status' => 'ready',
                'tab' => 'radiologia',
            ]);
        }

        return $items->filter(fn ($s) => $s['date'] !== null)
            ->sortByDesc('date')
            ->take(6)
            ->values()
            ->all();
    }

    // -------------------------------------------------------------------
    // Tratamiento y diagnósticos
    // -------------------------------------------------------------------

    private function treatment(Collection $consultations, Patient $patient): array
    {
        /** @var Consultation|null $withRx */
        $withRx = $consultations->first(fn (Consultation $c) => $c->prescriptions->isNotEmpty());

        $current = $withRx ? [
            'consultation_id' => $withRx->id,
            'date' => $withRx->consulted_at?->format('Y-m-d'),
            'items' => $withRx->prescriptions->map(fn ($rx) => [
                'medication' => trim((string) $rx->medication),
                'dosage' => $rx->dosage,
                'frequency' => $rx->frequency,
                'duration' => $rx->duration,
                'route' => $rx->route,
            ])->values()->all(),
        ] : null;

        $reportedMeds = PatientMedication::query()
            ->where('patient_id', $patient->id)
            ->where('active', true)
            ->orderBy('name')
            ->limit(15)
            ->get(['name', 'strength', 'frequency'])
            ->map(fn ($m) => trim("{$m->name} {$m->strength}").($m->frequency ? " · {$m->frequency}" : ''))
            ->values()
            ->all();

        return [
            'current' => $current,
            'prescriptions_total' => $consultations->sum(fn (Consultation $c) => $c->prescriptions->count()),
            'reported_by_patient' => $reportedMeds,
        ];
    }

    private function recentDiagnoses(Collection $consultations): array
    {
        $seen = [];
        $out = [];

        foreach ($consultations->take(6) as $c) {
            foreach ($c->diagnoses->sortByDesc('is_primary') as $d) {
                $label = trim(($d->code_system !== 'custom' && $d->code ? "{$d->code} " : '').(string) $d->description);
                $key = mb_strtolower($label);
                if ($label === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $out[] = [
                    'label' => $label,
                    'date' => $c->consulted_at?->format('Y-m-d'),
                    'is_primary' => (bool) $d->is_primary,
                ];
                if (count($out) >= 6) {
                    return $out;
                }
            }
        }

        return $out;
    }
}
