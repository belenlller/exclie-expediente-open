<?php

namespace App\Domain\Clinical\Services;

use App\Ai\Vertex\VertexAnthropic;
use App\Ai\Vertex\VertexGemini;
use App\Models\Consultation;
use App\Models\Doctor;
use App\Models\Patient;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Process;
use RuntimeException;

final class InformesAseguradoraService
{
    private ?array $lastUsage = null;

    private ?string $lastModel = null;

    public const AVAILABLE = [
        // Activas — PDFs con campos rellenables
        'AXA' => ['name' => 'AXA Seguros', 'file' => 'AXA.pdf', 'fields_file' => 'AXA_fields.json', 'status' => 'active'],
        'MetLife' => ['name' => 'MetLife México', 'file' => 'MetLife.pdf', 'fields_file' => 'MetLife_fields.json', 'status' => 'active'],
        'Chubb' => ['name' => 'Chubb Seguros', 'file' => 'Chubb.pdf', 'fields_file' => 'Chubb_fields.json', 'status' => 'active'],
        'BBVA' => ['name' => 'BBVA Seguros', 'file' => 'BBVA.pdf', 'fields_file' => 'BBVA_fields.json', 'status' => 'active'],
        'GNP' => ['name' => 'GNP Seguros', 'file' => 'GNP.pdf', 'fields_file' => 'GNP_fields.json', 'status' => 'active'],
        'Mapfre' => ['name' => 'Mapfre México', 'file' => 'Mapfre.pdf', 'fields_file' => 'Mapfre_fields.json', 'status' => 'active'],
        'Monterrey' => ['name' => 'Seguros Monterrey', 'file' => 'Monterrey.pdf', 'fields_file' => 'Monterrey_fields.json', 'status' => 'active'],
        'Qualitas' => ['name' => 'Qualitas', 'file' => 'Qualitas.pdf', 'fields_file' => 'Qualitas_fields.json', 'status' => 'active'],
        'Zurich' => ['name' => 'Zurich México', 'file' => 'Zurich.pdf', 'fields_file' => 'Zurich_fields.json', 'status' => 'active'],
        // PDFs planos — overlay mode con coordenadas detectadas via pdfplumber
        'Allianz' => ['name' => 'Allianz México', 'file' => 'Allianz.pdf', 'fields_file' => 'Allianz_fields.json', 'status' => 'active'],
        'Atlas' => ['name' => 'Atlas Seguros', 'file' => 'Atlas.pdf', 'fields_file' => 'Atlas_fields.json', 'status' => 'active'],
        'Banorte' => ['name' => 'Banorte Seguros', 'file' => 'Banorte.pdf', 'fields_file' => 'Banorte_fields.json', 'status' => 'active'],
        'HDI' => ['name' => 'HDI Seguros', 'file' => 'HDI.pdf', 'fields_file' => 'HDI_fields.json', 'status' => 'active'],
        'Inbursa' => ['name' => 'Inbursa Seguros', 'file' => 'Inbursa.pdf', 'fields_file' => 'Inbursa_fields.json', 'status' => 'active'],
        'SURA' => ['name' => 'SURA Seguros', 'file' => 'SURA.pdf', 'fields_file' => 'SURA_fields.json', 'status' => 'active'],
    ];

    /** Ruta de un archivo de formato en la carpeta de la instalación (config('aseguradoras.ruta')). */
    public static function rutaFormato(string $archivo): string
    {
        return rtrim((string) config('aseguradoras.ruta', storage_path('app/informes')), '/').'/'.$archivo;
    }

    /** Campos que declara el mapa del formato; 0 si la instalación no ha puesto el formato. */
    public static function fieldsCount(array $config): int
    {
        $ruta = self::rutaFormato($config['fields_file']);

        return is_file($ruta) ? count(json_decode((string) file_get_contents($ruta), true) ?: []) : 0;
    }

    /** 'pending' si la aseguradora está en config('aseguradoras.pendientes'); si no, el estado del catálogo. */
    public static function statusOf(string $key): string
    {
        if (in_array($key, (array) config('aseguradoras.pendientes', []), true)) {
            return 'pending';
        }

        return self::AVAILABLE[$key]['status'] ?? 'active';
    }

    /** Claves que el médico sí puede generar. */
    public static function activeKeys(): array
    {
        return array_values(array_filter(array_keys(self::AVAILABLE), fn ($k) => self::statusOf($k) === 'active'));
    }

    public function buildConsultationContext(Consultation $consultation): array
    {
        $consultation->loadMissing([
            'patient',
            'patient.antecedents',
            'patient.activeAllergies',
            'patient.insurances',
            'patient.addressState',
            'patient.addressMunicipality',
            'doctor',
            'diagnoses',
            'prescriptions',
            'service',
        ]);

        $patient = $consultation->patient;
        $doctor = $consultation->doctor;
        $user = auth()->user();
        $tz = config('app.timezone');

        return [
            // Fecha del informe en la zona de la organización (APP_TIMEZONE es UTC: después de las
            // 18:00 en Chihuahua el informe salía con la fecha de mañana).
            'fecha_actual' => orgNow()->format('d/m/Y'),
            'fecha_actual_dia' => orgNow()->format('d'),
            'fecha_actual_mes' => orgNow()->format('m'),
            'fecha_actual_anio' => orgNow()->format('Y'),
            'lugar_fecha' => ($doctor?->institution ?? $user?->institution ?? 'Chihuahua').', '.orgNow()->format('d/m/Y'),
            'paciente' => $this->buildPatientSection($patient),
            'medico' => $this->buildDoctorSection($doctor, $user),
            'consulta' => $this->buildConsultationSection($consultation, $tz),
            'signos_vitales' => $this->buildVitalsSection($consultation),
            'diagnosticos' => $consultation->diagnoses->map(fn ($d) => [
                'codigo' => $d->code ?? '',
                'descripcion' => $d->description ?? '',
                'es_principal' => (bool) $d->is_primary,
            ])->toArray(),
            'prescripciones' => $consultation->prescriptions->map(fn ($p) => [
                'medicamento' => $p->medication ?? '',
                'dosis' => $p->dosage ?? '',
                'frecuencia' => $p->frequency ?? '',
                'duracion' => $p->duration ?? '',
                'via' => $p->route ?? '',
                'presentacion' => $p->presentation ?? '',
            ])->toArray(),
            'antecedentes' => ($patient?->antecedents ?? collect())->map(fn ($a) => [
                'tipo' => $a->antecedent_type ?? '',
                'descripcion' => $a->description ?? '',
                'negado' => (bool) $a->is_denied,
                'desde' => $a->since_date?->format('d/m/Y') ?? $a->since_text ?? '',
            ])->toArray(),
            'alergias' => ($patient?->activeAllergies ?? collect())->map(fn ($a) => [
                'alergeno' => $a->allergen ?? '',
                'severidad' => $a->severity ?? '',
                'reaccion' => $a->reaction_description ?? '',
            ])->toArray(),
            'seguro_paciente' => ($patient?->insurances ?? collect())
                ->where('is_active', true)
                ->map(fn ($ins) => [
                    'compania' => $ins->insurance_company ?? '',
                    'numero_poliza' => $ins->policy_number ?? '',
                    'numero_certificado' => $ins->certificate_number ?? '',
                    'tipo_plan' => $ins->plan_type ?? '',
                    'vigencia_desde' => $ins->effective_date?->format('d/m/Y') ?? '',
                    'vigencia_hasta' => $ins->expiration_date?->format('d/m/Y') ?? '',
                ])->values()->toArray(),
            'consultas_previas' => $patient ? $this->buildPreviousConsultations($patient, $consultation->id, $tz) : [],
            'diagnosticos_historicos' => $patient ? $this->buildHistoricalDiagnoses($patient) : [],
            'resultados_laboratorio' => $patient ? $this->buildLabResults($patient, $tz) : [],
            'tendencia_vitales' => $patient ? $this->buildVitalsTrend($patient, $tz) : [],
        ];
    }

    private function buildPatientSection(?Patient $patient): array
    {
        if (! $patient) {
            return [];
        }

        $addressParts = array_filter([
            $patient->address_street,
            $patient->address_ext_number ? "#{$patient->address_ext_number}" : null,
            $patient->address_int_number ? "Int. {$patient->address_int_number}" : null,
            $patient->address_neighborhood ? "Col. {$patient->address_neighborhood}" : null,
            $patient->addressMunicipality?->name,
            $patient->addressState?->name,
            $patient->address_postal_code ? "CP {$patient->address_postal_code}" : null,
        ]);

        return [
            'nombre' => $patient->first_name ?? '',
            'apellido_paterno' => $patient->paternal_last_name ?? '',
            'apellido_materno' => $patient->maternal_last_name ?? '',
            'nombre_completo' => trim("{$patient->first_name} {$patient->paternal_last_name} {$patient->maternal_last_name}"),
            'fecha_nacimiento' => $patient->birth_date?->format('d/m/Y') ?? '',
            'nacimiento_dia' => $patient->birth_date?->format('d') ?? '',
            'nacimiento_mes' => $patient->birth_date?->format('m') ?? '',
            'nacimiento_anio' => $patient->birth_date?->format('Y') ?? '',
            'edad' => $patient->age ?? '',
            'sexo' => $patient->sex === 'M' ? 'Masculino' : 'Femenino',
            'sexo_codigo' => $patient->sex ?? '',
            'curp' => $patient->curp ?? '',
            'rfc' => $patient->rfc ?? '',
            'nss' => $patient->nss ?? '',
            'pasaporte' => $patient->passport_number ?? '',
            'tipo_sangre' => $patient->blood_type ?? '',
            'estado_civil' => $patient->marital_status ?? '',
            'ocupacion' => $patient->occupation ?? '',
            'escolaridad' => $patient->education_level ?? '',
            'nacionalidad' => $patient->nationality ?? '',
            'religion' => $patient->religion ?? '',
            'idioma' => $patient->preferred_language ?? '',
            'email' => $patient->email ?? '',
            'telefono_movil' => $patient->mobile_phone ?? '',
            'telefono_casa' => $patient->home_phone ?? '',
            'contacto_emergencia_nombre' => $patient->emergency_contact_name ?? '',
            'contacto_emergencia_telefono' => $patient->emergency_phone ?? '',
            'contacto_emergencia_parentesco' => $patient->emergency_contact_relationship ?? '',
            'domicilio_completo' => implode(', ', $addressParts),
            'domicilio_calle' => $patient->address_street ?? '',
            'domicilio_num_ext' => $patient->address_ext_number ?? '',
            'domicilio_num_int' => $patient->address_int_number ?? '',
            'domicilio_colonia' => $patient->address_neighborhood ?? '',
            'domicilio_cp' => $patient->address_postal_code ?? '',
            'domicilio_municipio' => $patient->addressMunicipality?->name ?? '',
            'domicilio_estado' => $patient->addressState?->name ?? '',
            'lugar_nacimiento' => $patient->birth_place ?? '',
            'referido_por' => $patient->referred_by ?? '',
        ];
    }

    private function buildDoctorSection(?Doctor $doctor, ?User $user): array
    {
        return [
            'titulo' => $user?->professional_title ?? 'Dr.',
            'nombre_completo' => ($user?->professional_title ?? 'Dr.').' '.($doctor
                ? trim("{$doctor->first_name} {$doctor->paternal_last_name} {$doctor->maternal_last_name}")
                : ($user?->name ?? '')),
            'nombre' => $doctor?->first_name ?? $user?->name ?? '',
            'apellido_paterno' => $doctor?->paternal_last_name ?? '',
            'apellido_materno' => $doctor?->maternal_last_name ?? '',
            'especialidad' => $doctor?->specialty ?? $user?->specialty ?? '',
            'cedula_profesional' => $doctor?->professional_license ?? $user?->professional_license ?? '',
            'cedula_especialidad' => $user?->specialty_license ?? '',
            'rfc' => $user?->rfc ?? '',
            'telefono' => $user?->mobile_phone ?? '',
            'email' => $user?->email ?? '',
            'institucion' => $doctor?->institution ?? $user?->institution ?? '',
        ];
    }

    private function buildConsultationSection(Consultation $consultation, string $tz): array
    {
        return [
            'fecha' => $consultation->consulted_at?->timezone($tz)->format('d/m/Y') ?? '',
            'fecha_dia' => $consultation->consulted_at?->timezone($tz)->format('d') ?? '',
            'fecha_mes' => $consultation->consulted_at?->timezone($tz)->format('m') ?? '',
            'fecha_anio' => $consultation->consulted_at?->timezone($tz)->format('Y') ?? '',
            'motivo' => $consultation->reason ?? '',
            'subjetivo' => $consultation->subjective ?? '',
            'objetivo' => $consultation->objective ?? '',
            'analisis' => $consultation->assessment ?? '',
            'plan' => $consultation->plan ?? '',
            'exploracion_fisica' => $consultation->physical_exam ?? '',
            'revision_sistemas' => $consultation->review_of_systems ?? '',
            'tipo_visita' => $consultation->visit_kind ?? '',
        ];
    }

    private function buildVitalsSection(Consultation $consultation): array
    {
        return [
            'peso_kg' => $consultation->weight_kg ?? '',
            'talla_m' => $consultation->height_m ?? '',
            'imc' => $consultation->bmi ?? '',
            'tension_arterial' => ($consultation->bp_systolic && $consultation->bp_diastolic)
                ? "{$consultation->bp_systolic}/{$consultation->bp_diastolic}"
                : '',
            'ta_sistolica' => $consultation->bp_systolic ?? '',
            'ta_diastolica' => $consultation->bp_diastolic ?? '',
            'frecuencia_cardiaca' => $consultation->pulse ?? '',
            'frecuencia_respiratoria' => $consultation->respiratory_rate ?? '',
            'temperatura' => $consultation->temperature_c ?? '',
            'saturacion_o2' => $consultation->oxygen_saturation ?? '',
            'glucosa' => $consultation->glucose_mg_dl ?? '',
        ];
    }

    private function buildPreviousConsultations(Patient $patient, int $currentConsultationId, string $tz): array
    {
        return $patient->consultations()
            ->where('id', '!=', $currentConsultationId)
            ->with([
                'diagnoses:id,consultation_id,code,description,is_primary',
                'prescriptions:id,consultation_id,medication,dosage,frequency,duration',
            ])
            ->orderByDesc('consulted_at')
            ->limit(10)
            ->get()
            ->map(fn ($c) => [
                'fecha' => $c->consulted_at?->timezone($tz)->format('d/m/Y') ?? '',
                'motivo' => $c->reason ?? '',
                'analisis' => mb_substr($c->assessment ?? '', 0, 300),
                'plan' => mb_substr($c->plan ?? '', 0, 300),
                'diagnostico_principal' => optional($c->diagnoses->firstWhere('is_primary', true))->description
                    ?? optional($c->diagnoses->first())->description
                    ?? '',
                'diagnosticos' => $c->diagnoses->map(fn ($d) => trim(($d->code ?? '').' '.($d->description ?? '')))->filter()->values()->toArray(),
                'medicamentos' => $c->prescriptions->map(fn ($p) => trim(($p->medication ?? '').' '.($p->dosage ?? '').' '.($p->frequency ?? '')))->filter()->values()->toArray(),
            ])
            ->toArray();
    }

    private function buildHistoricalDiagnoses(Patient $patient): array
    {
        return $patient->allDiagnoses()->take(30)->map(fn ($d) => [
            'codigo' => $d->code ?? '',
            'descripcion' => $d->name ?? '',
            'sistema' => $d->code_system ?? '',
            'fecha' => $d->date ? Carbon::parse($d->date)->format('d/m/Y') : '',
        ])->values()->toArray();
    }

    private function buildLabResults(Patient $patient, string $tz): array
    {
        return $patient->clinicalResults()
            ->orderByDesc('observed_at')
            ->limit(20)
            ->get()
            ->map(fn ($r) => [
                'fecha' => $r->observed_at?->timezone($tz)->format('d/m/Y') ?? '',
                'titulo' => $r->title ?? '',
                'valor' => $r->numeric_value !== null ? (string) $r->numeric_value : '',
                'unidad' => $r->unit ?? '',
                'rango_referencia' => $r->reference_range ?? '',
                'resumen' => mb_substr($r->ai_summary_text ?? $r->result_text ?? '', 0, 300),
            ])
            ->toArray();
    }

    private function buildVitalsTrend(Patient $patient, string $tz): array
    {
        return $patient->consultations()
            ->whereNotNull('consulted_at')
            ->where(function ($q) {
                $q->whereNotNull('weight_kg')
                    ->orWhereNotNull('bp_systolic')
                    ->orWhereNotNull('bmi');
            })
            ->orderByDesc('consulted_at')
            ->limit(5)
            ->get(['id', 'consulted_at', 'weight_kg', 'height_m', 'bmi', 'bp_systolic', 'bp_diastolic', 'pulse', 'temperature_c', 'oxygen_saturation', 'glucose_mg_dl'])
            ->map(fn ($c) => [
                'fecha' => $c->consulted_at?->timezone($tz)->format('d/m/Y') ?? '',
                'peso_kg' => $c->weight_kg ?? '',
                'imc' => $c->bmi ?? '',
                'tension_arterial' => ($c->bp_systolic && $c->bp_diastolic) ? "{$c->bp_systolic}/{$c->bp_diastolic}" : '',
                'pulso' => $c->pulse ?? '',
                'temperatura' => $c->temperature_c ?? '',
                'saturacion_o2' => $c->oxygen_saturation ?? '',
                'glucosa' => $c->glucose_mg_dl ?? '',
            ])
            ->toArray();
    }

    // ================================================================
    // INFORME MULTI-CONSULTA (2026-10-02)
    // El médico elige hasta 10 consultas: una PRINCIPAL (fechas, Dx actual, signos,
    // exploración, plan) y las demás como EVOLUCIÓN del padecimiento. Opus 5.5 vía
    // Vertex llena el formato; los códigos CIE-10/CIE-11 se verifican contra el catálogo.
    // ================================================================

    public const MAX_CONSULTATIONS = 10;

    public const OPUS_MODEL = 'claude-opus-5-5';

    public const CODE_PREFERENCES = ['auto', 'cie10', 'cie11', 'both'];

    private const SYSTEM_LABELS = ['icd10' => 'CIE-10', 'icd11' => 'CIE-11', 'custom' => 'Sin código'];

    /**
     * Qué tan completa está una consulta para servir de base del informe.
     * Requiere diagnoses cargados y prescriptions_count.
     *
     * El diagnóstico escrito en "Análisis" cuenta (2026-10-02: solo 33 % de las consultas de PROD
     * tiene Dx codificado; las importadas de FileMaker casi ninguno). Opus propone el código.
     *
     * @return array{diagnostico: bool, dx_texto: bool, codigo: bool, exploracion: bool, signos: bool, plan: bool, receta: bool, apta_principal: bool}
     */
    public static function completeness(Consultation $c): array
    {
        $dx = $c->relationLoaded('diagnoses') ? $c->diagnoses : $c->diagnoses()->get();
        $hasCoded = $dx->isNotEmpty();
        $hasText = ! $hasCoded && filled($c->assessment);
        $hasDx = $hasCoded || $hasText;
        $hasCode = $dx->contains(fn ($d) => in_array($d->code_system, ['icd10', 'icd11'], true) && filled($d->code));
        $hasExam = filled($c->physical_exam) || filled($c->objective);
        $hasVitals = filled($c->bp_systolic) || filled($c->weight_kg) || filled($c->pulse) || filled($c->temperature_c);
        $hasRx = (int) ($c->prescriptions_count ?? 0) > 0;
        $hasPlan = filled($c->plan) || $hasRx;

        return [
            'diagnostico' => $hasDx,
            'dx_texto' => $hasText,
            'codigo' => $hasCode,
            'exploracion' => $hasExam,
            'signos' => $hasVitals,
            'plan' => $hasPlan,
            'receta' => $hasRx,
            'apta_principal' => $hasDx && $hasPlan,
        ];
    }

    /**
     * Expediente resumido con procedencia: la consulta principal manda en fechas y estado
     * actual; las de evolución cuentan la historia del padecimiento (orden cronológico).
     *
     * @param  iterable<Consultation>  $evolution
     */
    public function buildDossier(Consultation $principal, iterable $evolution, ?string $onsetDate = null, string $codePreference = 'auto'): array
    {
        $tz = config('app.timezone');
        $principal->loadMissing(['addendums', 'studyOrders']);

        $context = $this->buildConsultationContext($principal);
        unset($context['consultas_previas']);

        $context['consulta']['tipo_de_dato'] = 'CONSULTA PRINCIPAL: fuente de fechas, padecimiento actual, signos vitales, exploración y plan del informe';
        $context['consulta'] += $this->consultationExtras($principal, $tz);
        $context['diagnosticos'] = $principal->diagnoses->map(fn ($d) => $this->formatDiagnosis($d))->values()->toArray();

        $evolution = collect($evolution)
            ->reject(fn ($c) => $c->id === $principal->id)
            ->sortBy('consulted_at')
            ->values();
        $evolution->each->loadMissing(['diagnoses', 'prescriptions', 'addendums', 'studyOrders']);

        $context['evolucion'] = $evolution->map(fn (Consultation $c) => [
            'fecha' => $c->consulted_at?->timezone($tz)->format('d/m/Y') ?? '',
            'tipo_visita' => $c->visit_kind ?? '',
            'motivo' => $c->reason ?? '',
            'subjetivo' => $this->cut($c->subjective, 1500),
            'objetivo' => $this->cut($c->objective, 800),
            'exploracion_fisica' => $this->cut($c->physical_exam, 800),
            'analisis' => $this->cut($c->assessment, 1500),
            'plan' => $this->cut($c->plan, 800),
            'diagnosticos' => $c->diagnoses->map(fn ($d) => $this->formatDiagnosis($d))->values()->toArray(),
            'medicamentos' => $c->prescriptions->map(fn ($p) => trim(implode(' ', array_filter([$p->medication, $p->dosage, $p->frequency, $p->duration]))))->filter()->values()->toArray(),
        ] + $this->consultationExtras($c, $tz))->toArray();

        $dates = $evolution->pluck('consulted_at')->push($principal->consulted_at)->filter()->sort();
        $policyStart = collect($context['seguro_paciente'] ?? [])->pluck('vigencia_desde')->filter()->first();

        $context['seleccion_del_medico'] = [
            'consulta_principal' => $context['consulta']['fecha'] ?? '',
            'consultas_de_evolucion' => $evolution->count(),
            'primera_consulta_seleccionada' => $dates->first()?->timezone($tz)->format('d/m/Y') ?? '',
            'fecha_inicio_padecimiento' => $onsetDate
                ? Carbon::parse($onsetDate)->format('d/m/Y').' (CONFIRMADA por el médico)'
                : 'NO CAPTURADA: propónla a partir de la evolución y repórtala en fecha_inicio_padecimiento',
            'inicio_vigencia_poliza' => $policyStart ?: 'sin dato',
            'codificacion_solicitada' => match ($codePreference) {
                'cie10' => 'Solo CIE-10',
                'cie11' => 'Solo CIE-11',
                'both' => 'CIE-10 y CIE-11 juntos donde el formato lo permita',
                default => 'Según lo que pida cada campo del formato',
            },
        ];

        return $context;
    }

    private function consultationExtras(Consultation $c, string $tz): array
    {
        return array_filter([
            'datos_de_especialidad' => $this->compactSpecialtyData($c->specialty_data),
            'estudios_solicitados' => $c->studyOrders->map(fn ($o) => trim(($o->study_name ?? '').($o->instructions ? " ({$o->instructions})" : '')))->filter()->values()->toArray(),
            'addendums' => $c->addendums->map(fn ($a) => $a->created_at?->timezone($tz)->format('d/m/Y').': '.$this->cut($a->content, 600))->values()->toArray(),
        ]);
    }

    private function formatDiagnosis($d): array
    {
        $system = $d->code_system ?? 'icd10';

        return [
            'sistema' => self::SYSTEM_LABELS[$system] ?? $system,
            'codigo' => $system === 'custom' ? '' : $this->displayCode($system, $d->code),
            'descripcion' => $d->description ?? '',
            'es_principal' => (bool) $d->is_primary,
        ];
    }

    /** CIE-10 se guarda sin punto en el catálogo (D259); en el informe va como D25.9. */
    private function displayCode(string $system, ?string $code): string
    {
        return DiagnosisCodingService::displayCode($system, $code);
    }

    private function compactSpecialtyData(mixed $data): array
    {
        if (! is_array($data)) {
            return [];
        }
        $clean = array_filter($data, fn ($v) => $v !== null && $v !== '' && $v !== [] && $v !== false);

        // Evita que un JSON de especialidad enorme se coma el contexto.
        $json = json_encode($clean, JSON_UNESCAPED_UNICODE);

        return strlen((string) $json) > 4000 ? ['resumen' => mb_substr($json, 0, 4000)] : $clean;
    }

    private function cut(?string $text, int $max): string
    {
        $text = trim((string) $text);

        return mb_strlen($text) > $max ? mb_substr($text, 0, $max).'…' : $text;
    }

    /**
     * Llena el formato con Claude Opus 5.5 (Vertex). Si Vertex no está disponible,
     * cae al llenado clásico con Gemini para no dejar al médico sin informe.
     *
     * @return array{campos: array<string,string>, diagnosticos: array, fecha_inicio_padecimiento: string, faltantes: array, advertencias: array}
     */
    public function fillWithOpus(array $dossier, string $aseguradoraKey): array
    {
        $config = self::AVAILABLE[$aseguradoraKey]
            ?? throw new RuntimeException("Aseguradora no soportada: {$aseguradoraKey}");

        if (! VertexAnthropic::available(self::OPUS_MODEL)) {
            Log::warning('InformesAseguradora: Opus no disponible, uso Gemini', ['aseguradora' => $aseguradoraKey]);

            return $this->fillWithGeminiFallback($dossier, $aseguradoraKey);
        }

        [$pages, $specs] = $this->fieldSpecs($config);
        $pdfPath = self::rutaFormato($config['file']);

        $started = microtime(true);
        try {
            $response = $this->callOpus($config, $pdfPath, $dossier, $pages, $specs);
        } catch (ConnectionException $e) {
            Log::error('InformesAseguradora: Opus sin respuesta', ['error' => $e->getMessage()]);
            throw new RuntimeException('La IA tardó demasiado. Intente de nuevo o elija menos consultas.');
        }

        if (! $response->successful()) {
            if (microtime(true) - $started > 120) {
                throw new RuntimeException('La IA tardó demasiado. Intente de nuevo o elija menos consultas.');
            }
            // Sin el cuerpo, ni recortado: puede repetir el expediente enviado (seguimiento 2 de la revisión de
            // seguridad, 2026-11-25).
            Log::error('InformesAseguradora: Opus falló, uso Gemini', \App\Support\ProviderErrorSummary::fromResponse($response));

            return $this->fillWithGeminiFallback($dossier, $aseguradoraKey);
        }

        $data = $response->json();
        $text = collect($data['content'] ?? [])->where('type', 'text')->pluck('text')->implode('');
        $start = strpos($text, '{');
        $parsed = $start === false ? null : json_decode(substr($text, $start, strrpos($text, '}') - $start + 1), true);

        if (! is_array($parsed) || ! is_array($parsed['campos'] ?? null)) {
            Log::error('InformesAseguradora: Opus devolvió formato inválido', ['sample' => mb_substr($text, 0, 300)]);

            return $this->fillWithGeminiFallback($dossier, $aseguradoraKey);
        }

        $this->lastModel = self::OPUS_MODEL;
        $this->lastUsage = [
            'promptTokenCount' => (int) ($data['usage']['input_tokens'] ?? 0),
            'candidatesTokenCount' => (int) ($data['usage']['output_tokens'] ?? 0),
            'responseMs' => (int) round((microtime(true) - $started) * 1000),
        ];

        $campos = [];
        foreach ($parsed['campos'] as $name => $value) {
            if (isset($specs[$name]) && (is_string($value) || is_numeric($value))) {
                $campos[$name] = (string) $value;
            }
        }

        $result = [
            'campos' => $campos,
            'diagnosticos' => is_array($parsed['diagnosticos'] ?? null) ? $parsed['diagnosticos'] : [],
            'fecha_inicio_padecimiento' => (string) ($parsed['fecha_inicio_padecimiento'] ?? ''),
            'faltantes' => array_values(array_filter((array) ($parsed['faltantes'] ?? []), 'is_string')),
            'advertencias' => array_values(array_filter((array) ($parsed['advertencias'] ?? []), 'is_string')),
        ];

        $result = $this->verifyDiagnosisCodes($result);
        $result['pdf_values'] = $this->toPdfValues($result['campos'], $specs);

        return $result;
    }

    private function callOpus(array $config, string $pdfPath, array $dossier, array $pages, array $specs): Response
    {
        return Http::withToken(VertexAnthropic::accessToken())
            ->timeout(240)
            ->connectTimeout(15)
            ->post(VertexAnthropic::baseUrl().'/'.self::OPUS_MODEL.':rawPredict', [
                'anthropic_version' => 'vertex-2023-10-16',
                // Opus 5.5 piensa por default; max_tokens cubre pensamiento + respuesta.
                'max_tokens' => 32000,
                'system' => $this->buildOpusSystemPrompt($config['name']),
                'messages' => [[
                    'role' => 'user',
                    'content' => [
                        ['type' => 'document', 'source' => ['type' => 'base64', 'media_type' => 'application/pdf', 'data' => base64_encode(file_get_contents($pdfPath))]],
                        ['type' => 'text', 'text' => "EXPEDIENTE RESUMIDO (preparado por Exclie con las consultas que eligió el médico):\n"
                            .json_encode($dossier, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT)
                            ."\n\nArriba está el formato oficial de {$config['name']}."
                            ."\n\n".$this->describeFields($pages, $specs)],
                    ],
                ]],
            ]);
    }

    /**
     * Campos del formato con lo necesario para llenarlos sin adivinar: página, posición,
     * etiqueta impresa cercana y, en casillas, su valor real de "marcado".
     * Los AcroForm usan {X}_layout.json (extraído de la plantilla con pypdf, 2026-10-02);
     * los formatos planos usan las coordenadas overlay de {X}_fields.json.
     *
     * @return array{0: array<int, array{0:int,1:int}>, 1: array<string, array>}
     */
    public function fieldSpecs(array $config): array
    {
        $layoutPath = self::rutaFormato(str_replace('_fields.json', '_layout.json', $config['fields_file']));
        if (file_exists($layoutPath)) {
            $layout = json_decode(file_get_contents($layoutPath), true) ?: [];

            return [$layout['_paginas'] ?? [], $layout['campos'] ?? []];
        }

        $raw = json_decode(file_get_contents(self::rutaFormato($config['fields_file'])), true) ?: [];
        $specs = [];
        foreach ($this->normalizeFieldsData($raw) as $f) {
            $meta = array_is_list($raw) ? [] : ($raw[$f['name']] ?? []);
            $specs[$f['name']] = array_filter([
                'type' => in_array(strtolower($f['type'] ?? 'text'), ['checkbox', '/btn'], true) ? 'checkbox' : 'text',
                'page' => isset($meta['page']) ? (int) $meta['page'] + 1 : null,
                'label' => $meta['label_detected'] ?? null,
                'overlay' => isset($meta['x']),
            ], fn ($v) => $v !== null && $v !== false);
        }

        return [[], $specs];
    }

    private function describeFields(array $pages, array $specs): string
    {
        $lines = [];
        foreach ($specs as $name => $f) {
            $where = isset($f['page']) ? ' p'.$f['page'] : '';
            if (isset($f['rect'])) {
                [$x0, $y0, $x1, $y1] = $f['rect'];
                $where .= " [x{$x0} y{$y0} ".($x1 - $x0).'×'.($y1 - $y0).']';
            }
            $label = trim(($f['label'] ?? '').(isset($f['texto_dentro']) ? ' | dentro: '.$f['texto_dentro'] : ''));
            $label = $label !== '' ? ' cerca de: "'.$label.'"' : '';

            if (($f['type'] ?? 'text') === 'checkbox' && count($f['opciones'] ?? []) > 1) {
                $opts = collect($f['opciones'])->map(fn ($o) => '"'.$o['valor'].'" [x'.$o['rect'][0].' y'.$o['rect'][1].'] '.($o['label'] ?? ''))->implode('; ');
                $lines[] = "- \"{$name}\" GRUPO{$where} → valor de UNA opción o \"Off\". Opciones: {$opts}";
            } elseif (($f['type'] ?? 'text') === 'checkbox') {
                $lines[] = "- \"{$name}\" CASILLA{$where}{$label} → \"Yes\" u \"Off\"";
            } else {
                $small = isset($f['rect']) && ($f['rect'][2] - $f['rect'][0]) <= 14 && ($f['rect'][3] - $f['rect'][1]) <= 14;
                $lines[] = "- \"{$name}\" ".($small ? 'CUADRO (una X o un dígito)' : 'texto')."{$where}{$label}";
            }
        }

        $pageInfo = $pages
            ? 'Páginas en puntos PDF (origen abajo-izquierda, y crece hacia arriba): '.collect($pages)->map(fn ($p, $i) => 'p'.($i + 1).' '.$p[0].'×'.$p[1])->implode(', ').".\n"
            : '';

        return 'CAMPOS DEL FORMATO ('.count($specs).'). Usa estos nombres EXACTOS como keys de "campos"; la posición y la etiqueta cercana te dicen qué es cada uno en el PDF.'
            ."\n".$pageInfo.implode("\n", $lines);
    }

    /**
     * Traduce la respuesta de la IA a valores que pypdf sí pinta: las casillas se marcan con
     * su estado real (/On, /Sí, /0…). Con "Yes" pypdf no marcaba nada en ningún formato.
     */
    public function toPdfValues(array $campos, array $specs): array
    {
        $truthy = ['yes', 'sí', 'si', 'x', 'true', 'on', '1'];
        $out = [];
        foreach ($campos as $name => $value) {
            $spec = $specs[$name] ?? null;
            $value = trim((string) $value);
            if (! $spec || ($spec['type'] ?? 'text') !== 'checkbox') {
                $out[$name] = $value;

                continue;
            }
            if (! empty($spec['overlay']) || (empty($spec['on']) && empty($spec['opciones']))) {
                if (in_array(mb_strtolower($value), $truthy, true)) {
                    $out[$name] = 'X';
                }

                continue;
            }
            $states = array_values(array_unique(array_merge(array_column($spec['opciones'] ?? [], 'valor'), $spec['on'] ?? [])));
            if (in_array($value, $states, true)) {
                $out[$name] = '/'.$value;
            } elseif (in_array(mb_strtolower($value), $truthy, true) && $states !== []) {
                $out[$name] = '/'.$states[0];
            }
        }

        return $out;
    }

    private function fillWithGeminiFallback(array $dossier, string $aseguradoraKey): array
    {
        $dossier['consultas_previas'] = $dossier['evolucion'] ?? [];
        $campos = array_map(fn ($v) => is_scalar($v) ? (string) $v : '', $this->mapFieldsWithAI($dossier, $aseguradoraKey));

        return [
            'campos' => $campos,
            'pdf_values' => $this->toPdfValues($campos, $this->fieldSpecs(self::AVAILABLE[$aseguradoraKey])[1]),
            'diagnosticos' => [],
            'fecha_inicio_padecimiento' => '',
            'faltantes' => [],
            'advertencias' => ['Se usó el modelo de respaldo (Gemini): revise el informe con más cuidado.'],
        ];
    }

    /**
     * Los códigos que no existen en medical_catalogs (CIE-10 14,498 / CIE-11 34,680) se
     * quitan del PDF: un código inventado es peor que un campo vacío ante la aseguradora.
     */
    public function verifyDiagnosisCodes(array $result): array
    {
        $invalid = [];
        foreach ($result['diagnosticos'] as $i => $dx) {
            if (! is_array($dx)) {
                unset($result['diagnosticos'][$i]);

                continue;
            }
            foreach (['cie10' => 'CIE10', 'cie11' => 'CIE11'] as $key => $type) {
                $code = strtoupper(trim((string) ($dx[$key] ?? '')));
                if ($code === '') {
                    $result['diagnosticos'][$i][$key] = '';

                    continue;
                }
                // Verificación compartida con la codificación en consulta (DiagnosisCodingService).
                $check = $this->coding()->verifyCode($type, $code);
                if ($check['status'] === 'unverifiable') {
                    continue; // sin catálogo (p.ej. entorno local) no se puede verificar: no se descarta
                }
                if ($check['status'] !== 'valid') {
                    $invalid[] = $code;
                    $result['diagnosticos'][$i][$key] = '';
                    $result['diagnosticos'][$i][$key.'_descartado'] = $code;
                } else {
                    $result['diagnosticos'][$i][$key] = $check['code'];
                    $result['diagnosticos'][$i][$key.'_descripcion_oficial'] = $check['description'];
                }
            }
        }
        $result['diagnosticos'] = array_values($result['diagnosticos']);

        if ($invalid !== []) {
            foreach ($result['campos'] as $name => $value) {
                $value = str_replace($invalid, '', $value);
                // Sin el código quedan restos como "(CIE-10 )" o "()": se quitan.
                $value = preg_replace('/\(\s*(?:(?:CIE|ICD)-?1[01]\s*)?\)/iu', '', $value);
                $result['campos'][$name] = trim(preg_replace('/[ \t]{2,}/', ' ', $value));
            }
            $result['advertencias'][] = 'Se quitaron códigos que no existen en el catálogo oficial: '.implode(', ', array_unique($invalid)).'. Captúrelos a mano si aplican.';
        }

        return $result;
    }

    private function coding(): DiagnosisCodingService
    {
        return app(DiagnosisCodingService::class);
    }

    private function buildOpusSystemPrompt(string $aseguradoraName): string
    {
        return <<<PROMPT
Eres un médico mexicano experto en informes médicos para aseguradoras (gastos médicos mayores). Llenas el formato oficial de {$aseguradoraName} que ves en el PDF adjunto, usando SOLO el expediente resumido que te da Exclie.

CÓMO LEER EL EXPEDIENTE
- "consulta" = CONSULTA PRINCIPAL elegida por el médico. De ella salen la fecha de atención, el padecimiento actual, los signos vitales, la exploración física, el diagnóstico actual y el tratamiento/plan.
- "evolucion" = otras consultas elegidas por el médico, en orden cronológico. Úsalas para la historia del padecimiento: fecha de inicio, primera atención, evolución, tratamientos previos, estudios y respuesta.
- "seleccion_del_medico" dice la fecha de inicio del padecimiento (si el médico la confirmó, úsala tal cual) y la codificación solicitada.
- "diagnosticos_historicos", "antecedentes", "alergias", "resultados_laboratorio", "tendencia_vitales" = contexto general del paciente. En antecedentes patológicos pon solo lo pertinente o lo que el formato pida.
- "paciente", "medico", "seguro_paciente" = datos de identificación.

CODIFICACIÓN CIE-10 / CIE-11
- Cada diagnóstico tiene "sistema" y "codigo". Si un campo pide "CIE-10", pon el código CIE-10; si pide "CIE-11", el CIE-11; si pide "CIE" o "ICD" sin versión, sigue "codificacion_solicitada" (por defecto CIE-10, y si cabe "CIE-10 X / CIE-11 Y").
- Si el diagnóstico solo trae un sistema, propón el equivalente del otro sistema solo si estás seguro; Exclie lo verifica contra el catálogo oficial y descarta códigos inexistentes. Nunca inventes códigos.
- Diagnósticos "Sin código" (texto libre), o consultas sin lista de diagnósticos cuyo diagnóstico está escrito en "analisis": propón el código más preciso que corresponda y márcalo con origen "sugerido". Repórtalos todos en "diagnosticos".

REGLAS DEL FORMATO
1. CASILLA: "Yes" para marcar, "Off" para dejar sin marcar. GRUPO: el valor exacto de la opción elegida (ubícala por su posición y etiqueta) o "Off". CUADRO (campo de texto diminuto que en el PDF es una casilla): "X" para marcarlo, o un dígito si es parte de una fecha. Sexo, tipo de padecimiento (agudo/crónico, congénito/adquirido) y motivo (enfermedad/accidente/maternidad) se deducen del expediente.
2. Fechas con casillas separadas: día "15", mes "03", año "2026"; si cada dígito tiene su cuadro, un dígito por cuadro en orden de izquierda a derecha. Nunca la fecha completa en una casilla de un solo componente.
3. Nunca mezclar datos del médico con los del paciente. Nunca cirugías en antecedentes perinatales.
4. Redacta en español clínico, conciso, en mayúsculas/minúsculas normales. Sin abreviaturas ambiguas.
5. No inventes nada: si un dato no está en el expediente, deja "" y anótalo en "faltantes" con el nombre que usa el formato.
6. Si ves riesgo para el reclamo (padecimiento que inicia antes de la vigencia de la póliza, fechas inconsistentes, diagnóstico sin sustento en la exploración), anótalo en "advertencias".

RESPUESTA: SOLO un objeto JSON, sin texto adicional:
{
  "campos": { "<nombre exacto del campo>": "<valor>" , ... todos los campos ... },
  "diagnosticos": [ { "descripcion": "...", "cie10": "D25.9", "cie11": "2E86.0", "principal": true, "origen": "capturado|sugerido" } ],
  "fecha_inicio_padecimiento": "dd/mm/aaaa o vacío",
  "faltantes": [ "dato que el formato pide y el expediente no tiene" ],
  "advertencias": [ "..." ]
}
PROMPT;
    }

    public function mapFieldsWithAI(array $context, string $aseguradoraKey): array
    {
        $config = self::AVAILABLE[$aseguradoraKey]
            ?? throw new RuntimeException("Aseguradora no soportada: {$aseguradoraKey}");

        // 1. Read field names with types (formato: AcroForm list o overlay dict)
        $fieldsPath = self::rutaFormato($config['fields_file']);
        $rawFields = json_decode(file_get_contents($fieldsPath), true) ?: [];
        $fieldsData = $this->normalizeFieldsData($rawFields);
        $fieldLines = array_map(fn ($f) => "- \"{$f['name']}\" ({$f['type']})", $fieldsData);

        // 2. Decisión por tamaño:
        //   - <=100 fields: schema estricto (Gemini I/O 2026 JSON Schema, garantiza
        //                   nombres + objeto + orden). PDF visual incluido.
        //   - > 100 fields: SIN schema (Gemini API rechaza >130 properties con HTTP 400).
        //                   PDF visual incluido (es lo que hacía funcionar el flow antes).
        //                   El contrato de naming se enforza solo desde el prompt + lista.
        $useStrictSchema = count($fieldsData) <= 100;

        // 3. Build prompts
        $systemPrompt = $this->buildSystemPrompt($config['name'], count($fieldsData), true);

        $userPrompt = "EXPEDIENTE MÉDICO COMPLETO DEL PACIENTE (incluye historial, consultas previas, diagnósticos históricos, labs y tendencia de vitales):\n"
            .json_encode($context, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT)
            ."\n\nVES ARRIBA el formulario PDF oficial de {$config['name']}."
            .' Analiza su estructura visual y mapea los datos del expediente.'
            ."\n\nNOMBRES EXACTOS de los ".count($fieldsData).' campos del PDF'
            ." (usa estos nombres como keys del JSON):\n"
            .implode("\n", $fieldLines)
            ."\n\nIMPORTANTE: Devuelve UN SOLO objeto JSON plano con los ".count($fieldsData).' campos como keys (no array, no anidado).'
            .' Mapea TODOS los datos disponibles. Para antecedentes patológicos usa diagnosticos_historicos y consultas_previas. No dejes campos vacíos si hay datos que aplican.';

        // 4. Resolve model
        $model = config('services.gemini.informes_model', 'gemini-3.8-flash');

        // 5. Build API call — datos del expediente: solo por Vertex AI (config/ai_phi.php)
        [$url, $headers] = VertexGemini::curlRequest($model);

        $pdfPath = self::rutaFormato($config['file']);
        if (! file_exists($pdfPath)) {
            throw new RuntimeException("PDF template no encontrado: {$config['file']}");
        }

        $generationConfig = [
            'responseMimeType' => 'application/json',
            'maxOutputTokens' => 16384,
            'temperature' => 0.1,
        ];
        if ($useStrictSchema) {
            $generationConfig['responseSchema'] = $this->buildResponseSchema($fieldsData);
        }

        $payload = [
            'systemInstruction' => [
                'parts' => [['text' => $systemPrompt]],
            ],
            'contents' => [[
                'role' => 'user',
                'parts' => [
                    ['inlineData' => ['mimeType' => 'application/pdf', 'data' => base64_encode(file_get_contents($pdfPath))]],
                    ['text' => $userPrompt],
                ],
            ]],
            'generationConfig' => $generationConfig,
        ];

        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true,
            // PHP-FPM en prod mata procesos a 180s; 170s deja margen.
            CURLOPT_TIMEOUT => 170,
            CURLOPT_CONNECTTIMEOUT => 15,
        ]);

        $responseBody = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $curlError = curl_error($ch);
        curl_close($ch);

        if ($httpCode !== 200) {
            Log::error('InformesAseguradora: Gemini API error', [
                'http_code' => $httpCode,
                'model' => $model,
                'curl_error' => $curlError,
                'response' => substr($responseBody ?? '', 0, 500),
            ]);
            throw new RuntimeException("Error de Gemini API (HTTP {$httpCode})");
        }

        $result = json_decode($responseBody, true);

        $this->lastUsage = $result['usageMetadata'] ?? null;
        $this->lastModel = $model;

        $text = $result['candidates'][0]['content']['parts'][0]['text'] ?? '';
        $clean = preg_replace('/```(?:json)?\s*/i', '', trim($text));
        $mapped = json_decode(trim($clean), true);

        // Cuando el schema es mínimo (>100 fields), Gemini a veces devuelve
        // array de objetos en vez de objeto plano. Aplastar como defensa.
        if (is_array($mapped) && isset($mapped[0]) && is_array($mapped[0])) {
            $flattened = [];
            foreach ($mapped as $item) {
                if (is_array($item)) {
                    $flattened = array_merge($flattened, $item);
                }
            }
            $mapped = $flattened;
        }

        if (! is_array($mapped) || array_is_list($mapped)) {
            Log::error('InformesAseguradora: AI returned non-dict JSON', [
                'model' => $model,
                'type' => gettype($mapped),
                'sample' => substr(json_encode($mapped), 0, 500),
            ]);
            throw new RuntimeException('La IA devolvió formato incorrecto. Intente de nuevo.');
        }

        $filledCount = count(array_filter($mapped, fn ($v) => $v !== '' && $v !== 'Off'));
        Log::info('InformesAseguradora: mapping complete', [
            'model' => $model,
            'aseguradora' => $aseguradoraKey,
            'fields_mapped' => $filledCount,
            'fields_total' => count($mapped),
        ]);

        return $mapped;
    }

    /**
     * Normaliza ambos formatos de _fields.json a una lista [{name, type}, ...].
     *   - AcroForm: [{name, type}, ...] (AXA, MetLife, Chubb, BBVA, GNP, Mapfre, Monterrey, Qualitas, Zurich)
     *   - Overlay : {name: {type, page, x, y, ...}} (Allianz, Atlas, Banorte, HDI, Inbursa, SURA)
     */
    private function normalizeFieldsData(array $raw): array
    {
        if ($raw === []) {
            return [];
        }
        // Formato AcroForm: lista de objetos con 'name'
        if (array_is_list($raw) && isset($raw[0]['name'])) {
            return $raw;
        }
        // Formato overlay: dict {name: {type, ...}}
        $normalized = [];
        foreach ($raw as $name => $meta) {
            if (! is_string($name) || $name === '') {
                continue;
            }
            $normalized[] = [
                'name' => $name,
                'type' => is_array($meta) ? ($meta['type'] ?? 'text') : 'text',
            ];
        }

        return $normalized;
    }

    /**
     * Construye un JSON Schema (Gemini responseSchema) desde el _fields.json.
     *
     * Adaptativo:
     *   - <= 100 fields: schema estricto con properties + required + propertyOrdering.
     *     Garantiza nombres exactos, tipos correctos y orden (Gemini I/O 2026).
     *   - >  100 fields: schema mínimo {type:object} — Gemini rechaza schemas con
     *     >130 properties ("Request contains an invalid argument"). En este caso
     *     el contrato de nombres se enforza vía system prompt + lista de campos
     *     en el user prompt (igual que hacíamos antes).
     *
     * Tipos del _fields.json:
     *   - text, /Tx, /Sig → string
     *   - checkbox, /Btn  → enum ["Yes","Off"]
     */
    private function buildResponseSchema(array $fieldsData): array
    {
        if (count($fieldsData) > 100) {
            return ['type' => 'object'];
        }

        $properties = [];
        $required = [];
        $ordering = [];

        foreach ($fieldsData as $f) {
            $name = $f['name'] ?? null;
            if (! $name) {
                continue;
            }
            $type = strtolower($f['type'] ?? 'text');

            if (in_array($type, ['checkbox', '/btn'], true)) {
                $properties[$name] = [
                    'type' => 'string',
                    'enum' => ['Yes', 'Off'],
                    'description' => 'Checkbox: "Yes" para marcar, "Off" sin marcar.',
                ];
            } else {
                $properties[$name] = [
                    'type' => 'string',
                    'description' => "Campo PDF: {$name}",
                ];
            }
            $required[] = $name;
            $ordering[] = $name;
        }

        return [
            'type' => 'object',
            'properties' => $properties,
            'required' => $required,
            'propertyOrdering' => $ordering,
        ];
    }

    public function generatePDF(array $mappedFields, string $aseguradora, int $consultationId): string
    {
        $config = self::AVAILABLE[$aseguradora] ?? null;
        abort_unless($config, 422);

        $inputPath = self::rutaFormato($config['file']);
        abort_unless(file_exists($inputPath), 500, 'PDF base no encontrado.');

        $timestamp = now()->format('Ymd_His');
        $outputDir = storage_path('app/informes/generados');
        if (! is_dir($outputDir)) {
            mkdir($outputDir, 0775, true);
        }
        $outputPath = "{$outputDir}/{$aseguradora}_{$consultationId}_{$timestamp}.pdf";

        $tempJson = tempnam(sys_get_temp_dir(), 'informe_fields_');
        file_put_contents($tempJson, json_encode($mappedFields, JSON_UNESCAPED_UNICODE));

        // Ruta a los _fields.json para detectar si el PDF es plano (overlay mode)
        $fieldsSchemaPath = self::rutaFormato($config['fields_file']);

        $scriptPath = tempnam(sys_get_temp_dir(), 'informe_fill_').'.py';
        file_put_contents($scriptPath, <<<'PYTHON'
"""
Llena un PDF con datos mapeados por IA.
Soporta dos modos:
 1. AcroForm: usa pypdf para rellenar campos nativos (PDFs con form fields)
 2. Overlay: usa reportlab para dibujar texto sobre PDF plano usando coordenadas del schema
"""
import pypdf, json, sys, io

input_path, output_path, fields_path, schema_path = sys.argv[1], sys.argv[2], sys.argv[3], sys.argv[4]

with open(fields_path, 'r', encoding='utf-8') as f:
    fields = json.load(f)

# Leer schema (_fields.json) para detectar si es layout con coordenadas
schema = {}
try:
    with open(schema_path, 'r', encoding='utf-8') as f:
        schema = json.load(f)
except Exception:
    pass

# Detectar modo: overlay solo si schema es dict con 'x'/'y' en primer valor
is_overlay_mode = False
if isinstance(schema, dict) and schema:
    first_schema = next(iter(schema.values()), {})
    if isinstance(first_schema, dict) and 'x' in first_schema and 'y' in first_schema:
        is_overlay_mode = True

reader = pypdf.PdfReader(input_path)

if is_overlay_mode:
    # Modo overlay: dibujar texto con reportlab sobre el PDF
    from reportlab.pdfgen import canvas
    from reportlab.lib.utils import ImageReader

    # Crear overlay PDF con el texto de los campos
    overlay_buffers = {}
    for page_idx in range(len(reader.pages)):
        page = reader.pages[page_idx]
        media = page.mediabox
        page_w = float(media.width)
        page_h = float(media.height)

        buf = io.BytesIO()
        c = canvas.Canvas(buf, pagesize=(page_w, page_h))
        c.setFont('Helvetica', 9)

        for field_name, value in fields.items():
            if not value or field_name not in schema:
                continue
            coords = schema[field_name]
            if coords.get('page') != page_idx:
                continue
            x = float(coords.get('x', 0))
            # pdfplumber usa coords desde arriba; reportlab desde abajo
            y_from_top = float(coords.get('y', 0))
            y = page_h - y_from_top - 10  # ajuste de baseline
            width = float(coords.get('width', 200))

            # Truncar texto si es muy largo
            text = str(value)
            if c.stringWidth(text, 'Helvetica', 9) > width:
                while c.stringWidth(text + '...', 'Helvetica', 9) > width and len(text) > 5:
                    text = text[:-1]
                text += '...'
            c.drawString(x, y, text)

        c.save()
        buf.seek(0)
        overlay_buffers[page_idx] = buf

    writer = pypdf.PdfWriter()
    for page_idx, page in enumerate(reader.pages):
        if page_idx in overlay_buffers:
            overlay_reader = pypdf.PdfReader(overlay_buffers[page_idx])
            page.merge_page(overlay_reader.pages[0])
        writer.add_page(page)

    with open(output_path, 'wb') as f:
        writer.write(f)
else:
    # Modo AcroForm: rellenar campos nativos
    import textwrap
    from pypdf.generic import NameObject, NumberObject, TextStringObject
    writer = pypdf.PdfWriter()
    writer.append(reader)

    def qualified(annot):
        node, parts = annot, []
        while node is not None:
            if '/T' in node:
                parts.append(str(node['/T']))
            node = node['/Parent'].get_object() if '/Parent' in node else None
        return '.'.join(reversed(parts))

    def owner(annot, key):
        node = annot
        while node is not None:
            if key in node:
                return node
            node = node['/Parent'].get_object() if '/Parent' in node else None
        return annot

    # Recuadros altos: texto en varias líneas con letra que quepa (sin esto se corta en una línea).
    for page in writer.pages:
        for a in page.get('/Annots') or []:
            a = a.get_object()
            name = qualified(a)
            value = fields.get(name)
            if not isinstance(value, str) or not value or value.startswith('/'):
                continue
            if owner(a, '/FT').get('/FT') != '/Tx':
                continue
            x0, y0, x1, y1 = [float(v) for v in a['/Rect']]
            w, h = abs(x1 - x0), abs(y1 - y0)
            if h < 22 or ('\n' not in value and len(value) * 4.5 < w):
                continue
            for size in (9, 8, 7, 6):
                per_line = max(8, int(w / (size * 0.52)))
                lines = []
                for para in value.split('\n'):
                    lines += textwrap.wrap(para, per_line) or ['']
                if len(lines) * size * 1.2 <= h - 2:
                    break
            fields[name] = '\n'.join(lines)
            ft_node = owner(a, '/FT')
            ft_node[NameObject('/Ff')] = NumberObject(int(ft_node.get('/Ff', 0)) | 4096)
            a[NameObject('/DA')] = TextStringObject('/Helv %d Tf 0 g' % size)

    for page in writer.pages:
        writer.update_page_form_field_values(page, fields)

    # Acentos (2026-11-02): pypdf escribe el texto de la apariencia en 2 bytes con una Helvetica
    # sin /Encoding y Chrome muestra "61 aæos", "LosartÆn" (AXA: 23 campos). Se pasa a 1 byte
    # WinAnsi (cp1252) solo si la fuente es estándar y no incrustada.
    import re
    std_fonts = ('/Helvetica', '/Helv', '/Courier', '/Times-Roman', '/Arial', '/ArialMT')

    def one_byte(m):
        h = m.group(1)
        if len(h) % 4:
            return m.group(0)
        txt = ''.join(chr(int(h[i:i + 4], 16)) for i in range(0, len(h), 4))
        return b'<' + txt.encode('cp1252', 'replace').hex().encode() + b'>'

    for page in writer.pages:
        for a in page.get('/Annots') or []:
            a = a.get_object()
            ap = (a.get('/AP') or {}).get('/N')
            if ap is None or owner(a, '/FT').get('/FT') != '/Tx':
                continue
            ap = ap.get_object()
            fonts = [f.get_object() for f in ((ap.get('/Resources') or {}).get('/Font') or {}).values()]
            if not fonts or any(f.get('/BaseFont') not in std_fonts or '/FontFile' in str(list((f.get('/FontDescriptor') or {}).keys())) for f in fonts):
                continue
            data = ap.get_data()
            new = re.sub(rb'<([0-9a-fA-F]+)>(?=\s*Tj)', one_byte, data)
            if new != data:
                ap.set_data(new)
                for f in fonts:
                    f[NameObject('/Encoding')] = NameObject('/WinAnsiEncoding')

    writer.set_need_appearances_writer(True)
    with open(output_path, 'wb') as f:
        writer.write(f)

print('OK')
PYTHON);

        $result = Process::run(sprintf(
            'python3 %s %s %s %s %s',
            escapeshellarg($scriptPath),
            escapeshellarg($inputPath),
            escapeshellarg($outputPath),
            escapeshellarg($tempJson),
            escapeshellarg($fieldsSchemaPath),
        ));

        @unlink($tempJson);
        @unlink($scriptPath);

        if (! $result->successful() || ! str_contains($result->output(), 'OK')) {
            Log::error('InformesAseguradora: PDF generation failed', [
                'error' => $result->errorOutput(),
                'output' => $result->output(),
            ]);
            throw new RuntimeException('Error al generar el PDF: '.$result->errorOutput());
        }

        return $outputPath;
    }

    public function getLastUsage(): ?array
    {
        return $this->lastUsage;
    }

    public function getLastModel(): ?string
    {
        return $this->lastModel;
    }

    private function buildSystemPrompt(string $aseguradoraName, int $totalFields, bool $hasVisualPdf = true): string
    {
        $intro = $hasVisualPdf
            ? "ESTÁS VIENDO el formulario PDF oficial de {$aseguradoraName}. Analiza su estructura visual: identifica secciones, campos de texto, checkboxes, y campos de fecha con casillas individuales por dígito."
            : "Vas a llenar el formulario oficial de {$aseguradoraName} ({$totalFields} campos). No tienes el PDF visual — guíate por los NOMBRES de los campos que recibirás en el user prompt. Los nombres son auto-descriptivos (ej. 'DiagnósticoRow1' = primera fila de la tabla de diagnósticos previos; 'Apellido paterno' = apellido paterno del paciente; campos con 'Médico' o 'Tratante' = datos del MÉDICO).";

        return <<<PROMPT
Eres un asistente médico especializado en llenar formularios de informes médicos para aseguradoras en México.

{$intro}

Se te proporciona el EXPEDIENTE CLÍNICO COMPLETO del paciente, que incluye no solo la consulta actual sino TAMBIÉN su historial:
  - "consultas_previas": últimas 10 consultas previas con su SOAP, diagnósticos y medicamentos
  - "diagnosticos_historicos": todos los diagnósticos del paciente a lo largo del tiempo
  - "resultados_laboratorio": últimos 20 resultados de lab/estudios
  - "tendencia_vitales": últimos 5 registros de signos vitales

USA TODO ESTE HISTORIAL para llenar el formulario. La calidad del informe depende de aprovechar el contexto completo.

TOTAL DE CAMPOS A LLENAR: {$totalFields}

FORMATO DE RESPUESTA: El esquema JSON ya está fijado vía responseSchema. Devuelve un objeto plano cuyas keys son los nombres EXACTOS de los campos del PDF.

REGLAS OBLIGATORIAS:

1. CHECKBOXES: "Yes" para marcar, "Off" para dejar sin marcar.
   - Sexo: marca solo "Masculino" O "Femenino"
   - Tipo padecimiento: marca "Congénito", "Adquirido", "Agudo" o "Crónico"
   - Motivo: marca "Enfermedad", "Accidente", "Maternidad" o "Segunda opinión médica"

2. FECHAS CON CASILLAS SEPARADAS:
   - "Dia" o "D1" = solo 2 dígitos del día: "15"
   - "Mes" o "M1" = solo 2 dígitos del mes: "03"
   - "Año" o "A1" = 4 dígitos del año: "2026"
   - NUNCA poner fecha completa en campo de un solo componente
   - Usa nacimiento_dia, nacimiento_mes, nacimiento_anio del expediente

3. MAPEO POR SECCIÓN (mira el PDF para identificar cada sección):
   - DATOS DEL PACIENTE: nombre, apellidos, edad, sexo, nacimiento, talla, peso, TA, domicilio, teléfono, CURP, RFC, ocupación, estado civil, contacto de emergencia (todo del bloque "paciente")
   - DATOS DEL SEGURO: póliza, certificado del array seguro_paciente
   - ANTECEDENTES PATOLÓGICOS (tabla de "diagnósticos previos con fecha y tratamiento"):
       * Fuente principal: "diagnosticos_historicos" (lista plana con código, descripción, fecha)
       * Para el tratamiento de cada uno, cruza con "consultas_previas" usando la fecha
       * Llena las filas "DiagnósticoRow1..N" / "Fecha de diagnósticoRow1..N" / "TratamientoRow1..N" según existan
   - ANTECEDENTES NO PATOLÓGICOS: fuma, alcohol, drogas (de "antecedentes" con tipo no patológico, sí/no + detalle)
   - ANTECEDENTES GINECOBSTÉTRICOS: gestaciones, partos, abortos, cesáreas (de "antecedentes" tipo ginecobstétrico)
   - ANTECEDENTES PERINATALES: SOLO evolución del nacimiento/parto del paciente, NO cirugías
   - DIAGNÓSTICOS ACTUALES: padecimiento actual del bloque "consulta" (subjetivo+objetivo SOAP), código ICD del array "diagnosticos", exploración física
   - TRATAMIENTO ACTUAL: plan SOAP, medicamentos del array "prescripciones" en tabla numerada
   - LABORATORIOS / ESTUDIOS: si el PDF tiene tabla de estudios, usa "resultados_laboratorio"
   - DATOS DEL MÉDICO: nombre del MÉDICO, especialidad, cédula, RFC, teléfono (del bloque "medico")

4. ERRORES CRÍTICOS A EVITAR:
   - NUNCA nombre del médico en campos de paciente ni viceversa
   - NUNCA cirugías en "Antecedentes perinatales"
   - NUNCA confundir consulta actual con consultas previas: el padecimiento actual va del bloque "consulta", los antecedentes patológicos van de "diagnosticos_historicos"
   - NUNCA dejar campo vacío si el dato existe en el expediente o historial
   - Tensión arterial: usar el campo tension_arterial ya formateado como "sistólica/diastólica"
   - "Lugar y fecha": usar lugar_fecha del expediente
   - Si el antecedente dice "Niega X", en el campo correspondiente poner "Niega" o checkbox sin marcar

5. Si un dato genuinamente no está disponible en NINGUNA sección del expediente, usar string vacío "".
PROMPT;
    }
}
