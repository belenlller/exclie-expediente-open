<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Domain\Clinical\Services\ClinicalMap\ClinicalMapBuilder;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Domain\Clinical\Services\PatientPanelService;
use App\Domain\Clinical\Services\PatientTimelineService;
use App\Domain\Clinical\Services\Specialty\ObstetricContextService;
use App\Models\Patient;
use App\Models\PatientAntecedent;
use App\Models\PatientMedication;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Contexto clínico del paciente para el Residente. SIEMPRE acotado al
 * paciente del scope (inyectado por el controller tras validar visibleTo) —
 * la IA no puede pedir datos de otro paciente.
 */
class PatientContextTool implements Tool
{
    public function __construct(
        private readonly Patient $patient,
        private readonly User $user,
        // Vista del PACIENTE (MIP en el portal): sin notas del médico (SOAP, datos de especialidad).
        // El paciente se queda con diagnósticos, recetas y vitales, nunca con la praxis (fuga 2026-10-19).
        private readonly bool $forPatient = false,
    ) {}

    public function description(): string
    {
        if ($this->forPatient) {
            return 'Consulta el expediente del paciente actual: perfil, alergias, antecedentes, medicamentos que '
                .'reporta tomar, sus consultas (fecha, motivo, signos vitales, diagnósticos y recetas), embarazo en '
                .'curso, resultados de laboratorio y vacunas. Úsala antes de responder.';
        }

        return 'Consulta el expediente del paciente actual: perfil, alergias, antecedentes (con su procedencia: '
            .'registrado por personal clínico o reportado por el paciente en su cuestionario de entrada), '
            .'medicamentos que el paciente reporta tomar, '
            .'historial de consultas (SOAP, diagnósticos, recetas, tipo de consulta ginecológica/obstétrica y '
            .'campos de especialidad como FUM, FPP y semanas de gestación), embarazo en curso, resultados de '
            .'laboratorio, vacunas y tendencias (lo mismo que el Panel del paciente: evolución de peso, IMC y cintura '
            .'de consultas y mediciones antropométricas, última T/A, laboratorios numéricos con su valor anterior y '
            .'si están fuera de rango, estudios recientes y la receta más reciente) y mapa clínico (lo mismo que el '
            .'Mapa clínico del expediente: cada diagnóstico con su primera y última anotación, cada medicamento con '
            .'sus tramos de receta y las relaciones deducidas entre diagnósticos, tratamientos y estudios). Úsala '
            .'antes de responder preguntas clínicas.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'section' => $schema->string()
                ->enum($this->forPatient ? ['perfil', 'consultas', 'resultados', 'vacunas'] : ['perfil', 'consultas', 'resultados', 'vacunas', 'tendencias', 'mapa_clinico'])
                ->description('Sección del expediente a consultar')
                ->required(),
            'limit' => $schema->integer()->description('Máximo de registros (default 5, máx 15)'),
        ];
    }

    public function handle(Request $request): string
    {
        $limit = min(max((int) ($request['limit'] ?? 5), 1), 15);
        $section = (string) ($request['section'] ?? 'perfil');

        // Bitácora (NOM-024 6.6.1): la IA leyó esta sección del expediente a nombre del usuario. Sin el contenido.
        PatientAccessLogger::logAs($this->user, $this->patient, 'ai_read', request(),
            $this->forPatient ? 'mip' : PatientAccessLogger::VIA_RESIDENTE, 'patient_context:'.$section);

        return match ($section) {
            'consultas' => $this->consultations($limit),
            'resultados' => $this->results($limit),
            'vacunas' => $this->vaccines($limit),
            // Tendencias del panel clínico: solo para el médico (el portal del paciente tiene su propia vista).
            'tendencias' => $this->forPatient ? $this->profile() : $this->trends(),
            // Mapa clínico: también solo para el médico (son relaciones deducidas, no registro clínico).
            'mapa_clinico' => $this->forPatient ? $this->profile() : $this->clinicalMap(),
            default => $this->profile(),
        };
    }

    private function profile(): string
    {
        $p = $this->patient;
        // Procedencia (regla 12, 2026-10-02): lo capturado por el propio
        // paciente en su cuestionario de entrada viene marcado para que el
        // Residente lo trate como dato reportado, no verificado por el médico.
        $procedencia = fn (?string $source) => $source === PatientAntecedent::SOURCE_PATIENT_INTAKE
            ? 'reportado por el paciente'
            : 'registrado por personal clínico';

        $antecedents = $p->antecedents()
            ->get(['antecedent_type', 'description', 'is_denied', 'since_text', 'source'])
            ->map(fn ($a) => [
                'tipo' => $a->antecedent_type,
                'descripcion' => $a->description,
                'negado' => (bool) $a->is_denied,
                'desde' => $a->since_text,
                'procedencia' => $procedencia($a->source),
            ]);

        // Alergias con procedencia (auditoría calidad 2026-10-02)
        $allergyState = app(\App\Domain\Clinical\Services\PatientAllergyStatusService::class)->resolve($p);
        $alergias = [
            'estado' => match ($allergyState['status']) {
                'present' => 'tiene alergias',
                'denied' => 'niega alergias',
                default => 'no interrogado (sin registro)',
            },
            'lista' => array_map(fn ($a) => array_filter([
                'alergeno' => $a['allergen'],
                'tipo' => $a['type'],
                'severidad' => $a['severity'],
                'origen' => match ($a['source']) { 'registro' => 'registro estructurado', 'paciente' => 'reportado por el paciente (no verificado)', default => 'texto de antecedentes' },
            ]), $allergyState['allergies']),
            'procedencia' => $allergyState['provenance'] ? array_filter([
                'fuente' => $allergyState['provenance']['source'],
                'registrado_por' => $allergyState['provenance']['recorded_by'],
                'consulta_id' => $allergyState['provenance']['consultation_id'],
                'fecha' => $allergyState['provenance']['recorded_at'] ? substr($allergyState['provenance']['recorded_at'], 0, 10) : null,
            ]) : null,
        ];

        $reportedMeds = PatientMedication::query()
            ->where('patient_id', $p->id)
            ->where('active', true)
            ->limit(20)
            ->get(['name', 'strength', 'frequency'])
            ->map(fn ($m) => trim("{$m->name} {$m->strength} {$m->frequency}"));

        return json_encode([
            'nombre' => trim("{$p->first_name} {$p->paternal_last_name} {$p->maternal_last_name}"),
            'edad' => $p->birth_date?->age,
            'sexo' => $p->sex,
            'tipo_sangre' => $p->blood_type,
            'ocupacion' => $p->occupation,
            'recomendado_por' => $p->referred_by,
            'alergias' => $alergias,
            'antecedentes' => $antecedents,
            'medicamentos_reportados_por_paciente' => $reportedMeds,
            // Embarazo en curso según la última consulta obstétrica (FUM → FPP por Naegele y SDG a hoy).
            'embarazo_en_curso' => app(ObstetricContextService::class)->currentPregnancy($p, (int) $p->organization_id),
            'cuestionario_de_entrada' => [
                'completado' => $p->intake_completed_at?->format('Y-m-d'),
                'ultima_actualizacion' => $p->intake_updated_at?->format('Y-m-d'),
            ],
        ], JSON_UNESCAPED_UNICODE);
    }

    private function consultations(int $limit): string
    {
        $query = $this->patient->consultations();

        // Misma visibilidad que el expediente, el Panel y el Mapa clínico (revisión de acceso a la IA, 2026-11-28): sin
        // view_all_consultations el médico solo ve las consultas que escribió, y el Residente tampoco le entrega otras.
        // La vista del paciente (MIP) es su propio expediente y no se filtra.
        if (! $this->forPatient) {
            $ownerId = app(\App\Domain\Clinical\Services\ClinicalAiAccess::class)->consultationOwnerFilter($this->patient, $this->user);
            if ($ownerId !== null) {
                $query->where('created_by_user_id', $ownerId);
            }
        }

        $rows = $query
            ->with(['diagnoses:id,consultation_id,code_system,code,description,is_primary,medical_catalog_id', 'diagnoses.medicalCatalog:id,mapped_cie10_code,mapped_cie11_code', 'prescriptions:id,consultation_id,medication,dosage,frequency,duration', 'service:id,name'])
            ->latest('consulted_at')
            ->limit($limit)
            ->get()
            ->map(fn ($c) => $this->forPatient ? $this->consultationForPatient($c) : [
                'id' => $c->id,
                'fecha' => $c->consulted_at?->format('Y-m-d'),
                'servicio' => $c->service?->name,
                'tipo_consulta' => match (true) {
                    in_array($c->specialty_code, ObstetricContextService::OBSTETRIC_CODES, true) => 'obstétrica',
                    in_array($c->specialty_code, ObstetricContextService::GYNECOLOGIC_CODES, true) => 'ginecológica',
                    default => $c->specialty_code,
                },
                // Campos del formulario de especialidad (FUM, FPP, SDG, sonografía, exploración...).
                'datos_especialidad' => $c->specialty_data ? mb_substr(json_encode($c->specialty_data, JSON_UNESCAPED_UNICODE), 0, 800) : null,
                'firmada' => (bool) $c->is_approved,
                // Menos de 24 h: el Residente aún puede ligarle recetas/órdenes sin pedir motivo.
                'ligable' => ! $c->requiresEditReason(),
                'motivo' => $c->reason,
                'subjetivo' => mb_substr((string) $c->subjective, 0, 400),
                'analisis' => mb_substr((string) $c->assessment, 0, 400),
                'plan' => mb_substr((string) $c->plan, 0, 400),
                'vitales' => array_filter([
                    'ta' => $c->bp_systolic ? "{$c->bp_systolic}/{$c->bp_diastolic}" : null,
                    'fc' => $c->pulse,
                    'temp' => $c->temperature_c,
                    'peso_kg' => $c->weight_kg,
                    'imc' => $c->bmi,
                    'glucosa' => $c->glucose_mg_dl,
                ]),
                'alergias_declaradas' => match ($c->allergy_status) {
                    'denied' => 'niega alergias', 'present' => 'tiene alergias', default => null,
                },
                // Dx personal (sin código oficial): se indica y, si el médico la capturó, su equivalencia CIE
                'diagnosticos' => $c->diagnoses->map(function ($d) {
                    if ($d->code_system === 'custom') {
                        $eq = array_filter([$d->medicalCatalog?->mapped_cie10_code ? 'CIE-10 '.$d->medicalCatalog->mapped_cie10_code : null, $d->medicalCatalog?->mapped_cie11_code ? 'CIE-11 '.$d->medicalCatalog->mapped_cie11_code : null]);
                        $label = "{$d->description} (Dx personal".($eq ? ', equivale a '.implode(' / ', $eq) : ', sin código CIE').')';
                    } else {
                        $label = trim("{$d->code} {$d->description}");
                    }

                    return $label.($d->is_primary ? ' (principal)' : '');
                })->values(),
                'recetas' => $c->prescriptions->map(fn ($rx) => "{$rx->medication} {$rx->dosage} {$rx->frequency} x {$rx->duration}")->values(),
            ]);

        return json_encode(['consultas' => $rows], JSON_UNESCAPED_UNICODE);
    }

    /** Lo que el paciente puede ver de una consulta: sin SOAP, sin datos de especialidad, sin banderas internas. */
    private function consultationForPatient($c): array
    {
        return [
            'fecha' => $c->consulted_at?->format('Y-m-d'),
            'servicio' => $c->service?->name,
            'tipo_consulta' => match (true) {
                in_array($c->specialty_code, ObstetricContextService::OBSTETRIC_CODES, true) => 'obstétrica',
                in_array($c->specialty_code, ObstetricContextService::GYNECOLOGIC_CODES, true) => 'ginecológica',
                default => $c->specialty_code,
            },
            'motivo' => $c->reason,
            'vitales' => array_filter([
                'ta' => $c->bp_systolic ? "{$c->bp_systolic}/{$c->bp_diastolic}" : null,
                'fc' => $c->pulse,
                'temp' => $c->temperature_c,
                'peso_kg' => $c->weight_kg,
                'imc' => $c->bmi,
                'glucosa' => $c->glucose_mg_dl,
            ]),
            'diagnosticos' => $c->diagnoses->map(fn ($d) => trim(($d->code_system === 'custom' ? '' : "{$d->code} ").$d->description).($d->is_primary ? ' (principal)' : ''))->values(),
            'recetas' => $c->prescriptions->map(fn ($rx) => "{$rx->medication} {$rx->dosage} {$rx->frequency} x {$rx->duration}")->values(),
        ];
    }

    private function results(int $limit): string
    {
        $rows = $this->patient->clinicalResults()
            ->latest('observed_at')
            ->limit($limit)
            ->get(['title', 'result_text', 'numeric_value', 'unit', 'reference_range', 'observed_at', 'ai_summary_text'])
            ->map(fn ($r) => array_filter([
                'titulo' => $r->title,
                'fecha' => $r->observed_at?->format('Y-m-d'),
                'valor' => $r->numeric_value !== null ? "{$r->numeric_value} {$r->unit}" : null,
                'referencia' => $r->reference_range,
                'texto' => mb_substr((string) $r->result_text, 0, 300),
                'resumen_ia' => mb_substr((string) $r->ai_summary_text, 0, 500),
            ]));

        return json_encode(['resultados' => $rows], JSON_UNESCAPED_UNICODE);
    }

    /** Mismo origen que /v2/patients/{id}/panel (PatientPanelService), con la misma visibilidad de consultas. */
    private function trends(): string
    {
        $service = app(PatientPanelService::class);
        $summary = $service->summaryForAssistant(
            $this->patient,
            $service->canViewAllConsultations($this->patient, $this->user),
            (int) $this->user->id,
        );

        return json_encode(['tendencias' => $summary], JSON_UNESCAPED_UNICODE);
    }

    /**
     * Mismo cálculo que el Mapa clínico del expediente (`graph-data`, clave `mapa`) y con su misma visibilidad: sin
     * `view_all_consultations`, solo las consultas que el usuario creó (PatientPanelService::canViewAllConsultations
     * es la misma regla que la ruta graph-data).
     */
    private function clinicalMap(): string
    {
        $canViewAll = app(PatientPanelService::class)->canViewAllConsultations($this->patient, $this->user);
        $map = app(PatientTimelineService::class)->getClinicalMap($this->patient, $canViewAll, (int) $this->user->id);

        return json_encode(['mapa_clinico' => (new ClinicalMapBuilder)->summarize($map)], JSON_UNESCAPED_UNICODE);
    }

    private function vaccines(int $limit): string
    {
        // Las vacunas cuelgan de una consulta: solo las de consultas que el usuario ve (B1, 2026-11-29). El MIP del
        // paciente ve las suyas sin filtro.
        $ownerId = $this->forPatient ? null
            : app(\App\Domain\Clinical\Services\ClinicalAiAccess::class)->consultationOwnerFilter($this->patient, $this->user);

        $rows = \App\Models\ConsultationVaccine::query()
            ->whereHas('consultation', fn ($q) => $q->where('patient_id', $this->patient->id)
                ->when($ownerId !== null, fn ($q) => $q->where('created_by_user_id', $ownerId)))
            ->latest('application_date')
            ->limit($limit)
            ->get(['vaccine_name', 'dose_type', 'application_date', 'lot_number', 'manufacturer'])
            ->map(fn ($v) => array_filter([
                'vacuna' => $v->vaccine_name,
                'dosis' => $v->dose_type,
                'fecha' => $v->application_date?->format('Y-m-d'),
                'lote' => $v->lot_number,
                'fabricante' => $v->manufacturer,
            ]));

        return json_encode(['vacunas' => $rows], JSON_UNESCAPED_UNICODE);
    }
}
