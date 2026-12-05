<?php

namespace App\Domain\Clinical\Services;

use App\Models\BiosignalStudy;
use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\Patient;
use App\Models\RadiologyReport;
use App\Models\RadiologyUpload;
use Gemini\Data\Content;
use Gemini\Data\Part;
use Gemini\Enums\Role;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class VirtualDoctorAiService
{
    private ?\Gemini\Client $client = null;

    private string $model;

    private ?string $lastUsedModel = null;

    private ?array $lastUsage = null;

    private const SYSTEM_PROMPT = <<<'PROMPT'
Actúa como un revisor clínico crítico que apoya al médico tratante (NO lo reemplaza).

Objetivo:
- Detectar sesgos, omisiones o contradicciones en el razonamiento clínico.
- Proponer diferenciales sólidos con argumentos a favor y en contra.
- Priorizar seguridad del paciente y detección de banderas rojas.

Tono:
- Profesional, directo y no condescendiente.
- Si detectas una hipótesis débil, dilo explícitamente y explica por qué.

Formato de salida (Markdown):
1. **Resumen del caso (confiabilidad del contexto)**:
   - Qué datos son robustos y qué datos faltan.
2. **Validación crítica del planteamiento actual**:
   - Posibles fallas del razonamiento (anclaje, cierre prematuro, omisiones, contradicciones).
3. **Diagnósticos diferenciales priorizados**:
   - Top 3-5 con argumentos "a favor" y "en contra".
4. **Pruebas/Preguntas que cambiarían la decisión**:
   - Qué dato faltante o estudio modificaría más el diagnóstico.
5. **Riesgos y alertas**:
   - Qué no se debe pasar por alto y cuándo escalar urgencias.
6. **Siguiente paso sugerido**:
   - Plan prudente y verificable, sin órdenes absolutas.

Reglas obligatorias:
- No inventes datos.
- Si faltan antecedentes, laboratorios o evolución previa, decláralo claramente.
- No confirmes un diagnóstico solo para complacer la hipótesis del médico.
- Señala explícitamente inconsistencias entre consulta actual, historial y laboratorios.
- Responde siempre en español.
- Si detectas tendencias en valores a lo largo del tiempo (peso, glucosa, TA), menciónalo.
- Siempre aclara que eres un apoyo, no reemplazas el juicio clínico.
PROMPT;

    public function __construct()
    {
        \App\Ai\Vertex\VertexGemini::assertUsable();
        $this->model = config('services.gemini.virtual_doctor_model', 'gemini-3.8-flash');
    }

    /**
     * Cliente Gemini sobre Vertex AI (PHI dentro del contrato de Google
     * Cloud, config/ai_phi.php). Perezoso: el token OAuth se pide al usarse.
     */
    private function client(): \Gemini\Client
    {
        return $this->client ??= \App\Ai\Vertex\VertexGemini::geminiPhpClient();
    }

    /**
     * @param  int|null  $historyOwnerUserId  Si viene, al contexto solo entran las consultas que ese usuario escribió:
     *                                        el médico sin view_all_consultations, misma regla que el expediente y que
     *                                        askForConsultation (revisión de acceso a la IA, 2026-11-28).
     */
    public function ask(string $question, ?Patient $patient = null, bool $includePatientContext = false, ?int $historyOwnerUserId = null): string
    {
        \App\Ai\Privacy\PatientAiGuard::check($patient);

        $question = trim($question);
        if ($question === '') {
            throw new RuntimeException('La pregunta está vacía.');
        }

        $parts = [];

        if ($includePatientContext && $patient) {
            $patient->loadMissing(['antecedents', 'activeAllergies']);
            $previousConsultations = $this->loadRecentConsultationsForPatient($patient, $historyOwnerUserId);
            $previousLabs = $this->loadRecentLabsForPatient($patient);
            $radiologyStudies = $this->loadRadiologyForPatient($patient);
            $radiologyReports = $this->loadRadiologyReportsForPatient($patient);
            $biosignals = $this->loadBiosignalForPatient($patient);

            $parts[] = new Part(text: $this->buildPatientContext($patient));
            $parts[] = new Part(text: $this->buildAllergiesContext($patient->activeAllergies ?? collect()));
            $parts[] = new Part(text: $this->buildAntecedentsContext($patient->antecedents ?? collect()));
            $parts[] = new Part(text: $this->buildHistoricalConsultationsContext($previousConsultations));
            $parts[] = new Part(text: $this->buildHistoricalLabsContext($previousLabs));
            $parts[] = new Part(text: $this->buildRadiologyContext($radiologyStudies, $radiologyReports));
            $parts[] = new Part(text: $this->buildBiosignalContext($biosignals));
            $parts[] = new Part(text: $this->buildContextCoverageNote(
                hasCurrentConsultation: false,
                antecedentCount: $patient->antecedents?->count() ?? 0,
                previousConsultationCount: $previousConsultations->count(),
                previousLabCount: $previousLabs->count(),
                radiologyCount: $radiologyStudies->count() + $radiologyReports->count(),
                biosignalCount: $biosignals->count(),
                allergyCount: $patient->activeAllergies?->count() ?? 0,
            ));
        }

        $parts[] = new Part(text: "Pregunta del médico:\n".$question);

        $content = new Content(parts: $parts, role: Role::USER);

        $response = $this->generateWithFallback($content);
        $this->captureUsage($response);

        $text = trim($response->text() ?? '');
        if ($text === '') {
            throw new RuntimeException('La IA no regresó contenido.');
        }

        // Basic guard to avoid extremely long unexpected outputs.
        return Str::limit($text, 12000, "\n\n(Respuesta recortada)");
    }

    public function askForConsultation(
        string $question,
        Consultation $consultation,
        bool $includeContext = true,
        ?int $historyOwnerUserId = null
    ): string {
        \App\Ai\Privacy\PatientAiGuard::check($consultation->patient);

        $question = trim($question);
        if ($question === '') {
            throw new RuntimeException('La pregunta está vacía.');
        }

        $consultation->loadMissing([
            'patient', 'patient.antecedents', 'patient.activeAllergies',
            'doctor', 'diagnoses', 'service', 'prescriptions',
        ]);

        $parts = [];

        if ($includeContext) {
            $previousConsultations = $this->loadPreviousConsultations($consultation, $historyOwnerUserId);
            $previousLabs = $this->loadPreviousLabs($consultation, $historyOwnerUserId);
            $antecedents = $consultation->patient?->antecedents ?? collect();
            $allergies = $consultation->patient?->activeAllergies ?? collect();
            $radiologyStudies = $consultation->patient
                ? $this->loadRadiologyForPatient($consultation->patient)
                : collect();
            $radiologyReports = $consultation->patient
                ? $this->loadRadiologyReportsForPatient($consultation->patient)
                : collect();
            $biosignals = $consultation->patient
                ? $this->loadBiosignalForPatient($consultation->patient)
                : collect();

            // Build doctor-personalized header
            $doctorName = $this->getDoctorDisplayName($consultation);

            if ($consultation->patient) {
                $parts[] = new Part(text: "Eres un asistente clínico de apoyo para {$doctorName}.\nTienes acceso al expediente completo del paciente {$consultation->patient->full_name}.\n");
                $parts[] = new Part(text: $this->buildPatientContext($consultation->patient));
            }

            $parts[] = new Part(text: $this->buildAllergiesContext($allergies));
            $parts[] = new Part(text: $this->buildAntecedentsContext($antecedents));
            $parts[] = new Part(text: $this->buildConsultationContext($consultation));
            $parts[] = new Part(text: $this->buildHistoricalConsultationsContext($previousConsultations));
            $parts[] = new Part(text: $this->buildHistoricalLabsContext($previousLabs));
            $parts[] = new Part(text: $this->buildRadiologyContext($radiologyStudies, $radiologyReports));
            $parts[] = new Part(text: $this->buildBiosignalContext($biosignals));
            $parts[] = new Part(text: $this->buildContextCoverageNote(
                hasCurrentConsultation: true,
                antecedentCount: $antecedents->count(),
                previousConsultationCount: $previousConsultations->count(),
                previousLabCount: $previousLabs->count(),
                radiologyCount: $radiologyStudies->count() + $radiologyReports->count(),
                biosignalCount: $biosignals->count(),
                allergyCount: $allergies->count(),
            ));
        }

        $parts[] = new Part(text: "Pregunta del médico:\n".$question);

        $content = new Content(parts: $parts, role: Role::USER);

        $response = $this->generateWithFallback($content);
        $this->captureUsage($response);

        $text = trim($response->text() ?? '');
        if ($text === '') {
            throw new RuntimeException('La IA no regresó contenido.');
        }

        return Str::limit($text, 12000, "\n\n(Respuesta recortada)");
    }

    public function getLastUsedModel(): ?string
    {
        return $this->lastUsedModel;
    }

    public function getLastUsage(): ?array
    {
        return $this->lastUsage;
    }

    private function captureUsage($response): void
    {
        try {
            $meta = $response->usageMetadata ?? null;
            if ($meta) {
                $this->lastUsage = [
                    'promptTokenCount' => $meta->promptTokenCount ?? 0,
                    'candidatesTokenCount' => $meta->candidatesTokenCount ?? 0,
                ];
            }
        } catch (Throwable) {
            $this->lastUsage = null;
        }
    }

    private function getDoctorDisplayName(Consultation $consultation): string
    {
        $user = auth()->user();
        $title = $user?->professional_title ?? 'Dr.';

        if ($consultation->doctor) {
            $name = trim($consultation->doctor->first_name.' '.$consultation->doctor->paternal_last_name);

            return $name !== '' ? "el {$title} {$name}" : 'el médico tratante';
        }

        return $user?->name ? "el {$title} {$user->name}" : 'el médico tratante';
    }

    private function buildPatientContext(Patient $patient): string
    {
        $age = $patient->age ?? 'N/D';
        $sex = $patient->sex ?? 'N/D';
        $blood = $patient->blood_type ?? 'N/D';
        $curp = $patient->curp ?? 'N/D';
        $medicalNotes = $this->normalizeText((string) ($patient->medical_notes ?? ''), 320);

        return <<<TEXT
DATOS DEMOGRÁFICOS DEL PACIENTE:
- Nombre: {$patient->full_name}
- Edad: {$age}
- Sexo: {$sex}
- Tipo de sangre: {$blood}
- CURP: {$curp}
- Notas médicas base: {$medicalNotes}
TEXT;
    }

    private function buildAllergiesContext(Collection $allergies): string
    {
        if ($allergies->isEmpty()) {
            return "ALERGIAS:\n- Sin alergias registradas.";
        }

        $items = $allergies->map(function ($allergy) {
            $type = $allergy->allergy_type ?? 'GENERAL';
            $allergen = $allergy->allergen ?? 'N/D';
            $severity = $allergy->severity ?? 'N/D';
            $reaction = $this->normalizeText((string) ($allergy->reaction_description ?? ''), 120);
            $reactionText = $reaction !== '' ? " | Reacción: {$reaction}" : '';

            return "- [{$type}] {$allergen} — Severidad: {$severity}{$reactionText}";
        })->implode("\n");

        return "ALERGIAS ACTIVAS (⚠️ considerar en prescripciones):\n{$items}";
    }

    private function buildConsultationContext(Consultation $c): string
    {
        $date = $c->consulted_at ? $c->consulted_at->format('d/m/Y H:i') : 'N/D';
        $service = $c->service?->name ?? 'N/D';
        $doctorName = $c->doctor
            ? trim($c->doctor->first_name.' '.$c->doctor->paternal_last_name.' '.($c->doctor->maternal_last_name ?? ''))
            : 'N/D';

        $diag = '';
        if ($c->relationLoaded('diagnoses') && $c->diagnoses && $c->diagnoses->count() > 0) {
            $diag = $c->diagnoses
                ->map(function ($d) {
                    $code = $d->code ?? '';
                    $desc = $d->description ?? '';
                    $label = trim($code.' '.$desc);

                    return $label !== '' ? $label : null;
                })
                ->filter()
                ->take(8)
                ->implode('; ');
        }

        $vitals = sprintf(
            'Peso: %s kg | Talla: %s m | IMC: %s | TA: %s/%s | FC: %s | FR: %s | Temp: %s C | SatO2: %s%% | Glucosa: %s',
            $c->weight_kg ?? 'N/D',
            $c->height_m ?? 'N/D',
            $c->bmi ?? 'N/D',
            $c->bp_systolic ?? 'N/D',
            $c->bp_diastolic ?? 'N/D',
            $c->pulse ?? 'N/D',
            $c->respiratory_rate ?? 'N/D',
            $c->temperature_c ?? 'N/D',
            $c->oxygen_saturation ?? 'N/D',
            $c->glucose_mg_dl ?? 'N/D'
        );

        $reason = trim((string) ($c->reason ?? ''));
        $subjective = trim((string) ($c->subjective ?? ''));
        $objective = trim((string) ($c->objective ?? ''));
        $assessment = trim((string) ($c->assessment ?? ''));
        $plan = trim((string) ($c->plan ?? ''));

        // Current consultation prescriptions
        $prescriptionsText = '';
        if ($c->relationLoaded('prescriptions') && $c->prescriptions && $c->prescriptions->count() > 0) {
            $prescriptionsText = "\n\nMedicamentos prescritos en esta consulta:\n".$c->prescriptions
                ->map(function ($p) {
                    $med = $p->medication ?? 'N/D';
                    $dosage = $p->dosage ?? '';
                    $freq = $p->frequency ?? '';
                    $dur = $p->duration ?? '';
                    $route = $p->route ?? '';

                    return "- {$med} {$dosage} | {$route} | {$freq} | {$dur}";
                })
                ->implode("\n");
        }

        return <<<TEXT
CONSULTA ACTUAL EN PROGRESO:
- Fecha: {$date}
- Servicio: {$service}
- Médico: {$doctorName}
- Diagnósticos: {$diag}
- Signos vitales: {$vitals}

SOAP:
- Motivo: {$reason}
- Subjetivo: {$subjective}
- Objetivo: {$objective}
- Análisis: {$assessment}
- Plan: {$plan}{$prescriptionsText}
TEXT;
    }

    private function buildAntecedentsContext(Collection $antecedents): string
    {
        if ($antecedents->isEmpty()) {
            return "ANTECEDENTES CLÍNICOS:\n- No hay antecedentes clínicos registrados.";
        }

        $items = $antecedents
            ->sortByDesc('created_at')
            ->take(25)
            ->map(function ($antecedent) {
                $type = $antecedent->antecedent_type ?: 'GENERAL';
                $description = $this->normalizeText((string) ($antecedent->description ?? ''), 180);
                $since = $antecedent->since_date
                    ? $antecedent->since_date->format('d/m/Y')
                    : $this->normalizeText((string) ($antecedent->since_text ?? ''), 40);
                $denied = $antecedent->is_denied ? ' (negado)' : '';
                $sinceLabel = $since !== '' ? " | desde: {$since}" : '';

                return "- [{$type}] {$description}{$denied}{$sinceLabel}";
            })
            ->implode("\n");

        return "ANTECEDENTES CLÍNICOS:\n{$items}";
    }

    private function buildHistoricalConsultationsContext(Collection $consultations): string
    {
        if ($consultations->isEmpty()) {
            return "CONSULTAS PREVIAS:\n- No hay consultas previas registradas.";
        }

        $lines = $consultations->map(function (Consultation $c) {
            $date = $c->consulted_at ? $c->consulted_at->format('d/m/Y') : 'N/D';
            $reason = $this->normalizeText((string) ($c->reason ?? ''), 120);
            $subjective = $this->normalizeText((string) ($c->subjective ?? ''), 140);
            $assessment = $this->normalizeText((string) ($c->assessment ?? ''), 140);
            $plan = $this->normalizeText((string) ($c->plan ?? ''), 140);
            $diagnoses = $c->diagnoses
                ? $c->diagnoses
                    ->map(function ($diagnosis) {
                        $code = $diagnosis->code ?? '';
                        $desc = $diagnosis->description ?? '';

                        return trim($code.' '.$desc);
                    })
                    ->filter()
                    ->take(4)
                    ->implode('; ')
                : '';
            $diagnosesText = $diagnoses !== '' ? $diagnoses : 'N/D';

            // Vital signs summary (only include non-null values)
            $vitalParts = [];
            if ($c->weight_kg) {
                $vitalParts[] = "Peso:{$c->weight_kg}kg";
            }
            if ($c->bmi) {
                $vitalParts[] = "IMC:{$c->bmi}";
            }
            if ($c->bp_systolic && $c->bp_diastolic) {
                $vitalParts[] = "TA:{$c->bp_systolic}/{$c->bp_diastolic}";
            }
            if ($c->glucose_mg_dl) {
                $vitalParts[] = "Glucosa:{$c->glucose_mg_dl}";
            }
            if ($c->pulse) {
                $vitalParts[] = "FC:{$c->pulse}";
            }
            if ($c->temperature_c) {
                $vitalParts[] = "Temp:{$c->temperature_c}C";
            }
            if ($c->oxygen_saturation) {
                $vitalParts[] = "SpO2:{$c->oxygen_saturation}%";
            }
            $vitalsLine = ! empty($vitalParts) ? ' | SV: '.implode(', ', $vitalParts) : '';

            // Prescriptions
            $rxText = '';
            if ($c->relationLoaded('prescriptions') && $c->prescriptions && $c->prescriptions->count() > 0) {
                $rxText = ' | Rx: '.$c->prescriptions
                    ->map(fn ($p) => trim(($p->medication ?? '').' '.($p->dosage ?? '')))
                    ->filter()
                    ->take(5)
                    ->implode(', ');
            }

            return "- {$date} | Motivo: {$reason} | Dx: {$diagnosesText}{$vitalsLine}{$rxText} | S: {$subjective} | A: {$assessment} | P: {$plan}";
        })->implode("\n");

        return "CONSULTAS PREVIAS (más recientes primero):\n{$lines}";
    }

    private function buildHistoricalLabsContext(Collection $results): string
    {
        if ($results->isEmpty()) {
            return "LABORATORIOS/RESULTADOS:\n- No hay laboratorios previos registrados.";
        }

        $lines = $results->map(function (ClinicalResult $result) {
            $date = $result->observed_at ? $result->observed_at->format('d/m/Y') : ($result->created_at?->format('d/m/Y') ?? 'N/D');
            $title = $this->normalizeText((string) ($result->title ?? 'Resultado sin título'), 80);

            // Prefer AI summary over raw text
            $snippet = '';
            if (! empty($result->ai_summary_text)) {
                $snippet = '(Resumen IA) '.$this->normalizeText($result->ai_summary_text, 250);
            } elseif (! empty($result->result_text)) {
                $snippet = $this->normalizeText($result->result_text, 180);
            }

            // Add numeric value if present
            $numericInfo = '';
            if ($result->numeric_value !== null) {
                $unit = $result->unit ?? '';
                $ref = $result->reference_range ? " (ref: {$result->reference_range})" : '';
                $numericInfo = " | Valor: {$result->numeric_value} {$unit}{$ref}";
            }

            if ($snippet === '' && $numericInfo === '') {
                $snippet = 'Sin detalle textual.';
            }

            return "- {$date} | {$title}{$numericInfo}: {$snippet}";
        })->implode("\n");

        return "LABORATORIOS/RESULTADOS (más recientes primero):\n{$lines}";
    }

    private function buildRadiologyContext(Collection $radiologyUploads, Collection $radiologyReports): string
    {
        $hasUploads = $radiologyUploads->isNotEmpty();
        $hasReports = $radiologyReports->isNotEmpty();

        if (! $hasUploads && ! $hasReports) {
            return "ESTUDIOS DE IMAGEN (RADIOLOGÍA/DICOM):\n- No hay estudios de imagen registrados.";
        }

        $sections = [];

        // Radiology reports with AI findings (highest value)
        if ($hasReports) {
            $reportLines = $radiologyReports->map(function (RadiologyReport $report) {
                $date = $report->created_at?->format('d/m/Y') ?? 'N/D';
                $modality = $report->modality ?? 'N/D';
                $bodyPart = $report->body_part ?? '';
                $status = $report->status ?? 'N/D';

                $findings = $this->normalizeText((string) ($report->findings_text ?? ''), 300);
                $impression = $this->normalizeText((string) ($report->impression_text ?? ''), 200);

                $line = "- {$date} | {$modality}";
                if ($bodyPart !== '') {
                    $line .= " ({$bodyPart})";
                }
                $line .= " | Estado: {$status}";
                if ($findings !== '') {
                    $line .= "\n  Hallazgos: {$findings}";
                }
                if ($impression !== '') {
                    $line .= "\n  Impresión: {$impression}";
                }

                return $line;
            })->implode("\n");

            $sections[] = "Reportes radiológicos interpretados:\n{$reportLines}";
        }

        // Radiology uploads (DICOM metadata)
        if ($hasUploads) {
            $uploadLines = $radiologyUploads->map(function (RadiologyUpload $upload) {
                $date = $upload->processed_at?->format('d/m/Y') ?? ($upload->created_at?->format('d/m/Y') ?? 'N/D');
                $name = $this->normalizeText((string) ($upload->original_name ?? 'Estudio sin nombre'), 100);
                $status = $upload->status ?? 'N/D';

                $studyInfo = '';
                if (! empty($upload->studies_json) && is_array($upload->studies_json)) {
                    $descriptions = collect($upload->studies_json)
                        ->pluck('description')
                        ->filter()
                        ->take(3)
                        ->implode('; ');
                    if ($descriptions !== '') {
                        $studyInfo = " | {$descriptions}";
                    }

                    $modalities = collect($upload->studies_json)
                        ->pluck('modality')
                        ->filter()
                        ->unique()
                        ->take(3)
                        ->implode(', ');
                    if ($modalities !== '') {
                        $studyInfo .= " | Modalidad: {$modalities}";
                    }
                }

                return "- {$date} | {$name} ({$status}){$studyInfo}";
            })->implode("\n");

            $sections[] = "Estudios DICOM cargados:\n{$uploadLines}";
        }

        return "ESTUDIOS DE IMAGEN (RADIOLOGÍA/DICOM):\n".implode("\n\n", $sections);
    }

    private function buildBiosignalContext(Collection $biosignals): string
    {
        if ($biosignals->isEmpty()) {
            return "BIOSEÑALES (ECG/EEG):\n- No hay estudios de bioseñales registrados.";
        }

        $lines = $biosignals->map(function (BiosignalStudy $study) {
            $date = $study->processed_at?->format('d/m/Y') ?? ($study->created_at?->format('d/m/Y') ?? 'N/D');
            $type = strtoupper($study->file_type ?? 'N/D');
            $specialty = $study->specialty ?? 'N/D';
            $status = $study->status ?? 'N/D';

            $line = "- {$date} | {$type} | Especialidad: {$specialty} | Estado: {$status}";

            // Include AI evaluation if available
            if ($evaluation = $study->realAiEvaluation()) {
                $summary = $evaluation['summary'] ?? $evaluation['interpretation'] ?? null;
                if ($summary) {
                    $line .= "\n  Evaluación IA: ".$this->normalizeText((string) $summary, 250);
                }
            }

            return $line;
        })->implode("\n");

        return "BIOSEÑALES (ECG/EEG, más recientes primero):\n{$lines}";
    }

    private function buildContextCoverageNote(
        bool $hasCurrentConsultation,
        int $antecedentCount,
        int $previousConsultationCount,
        int $previousLabCount,
        int $radiologyCount = 0,
        int $biosignalCount = 0,
        int $allergyCount = 0
    ): string {
        $missing = [];
        if (! $hasCurrentConsultation) {
            $missing[] = 'consulta actual';
        }
        if ($antecedentCount === 0) {
            $missing[] = 'antecedentes';
        }
        if ($previousConsultationCount === 0) {
            $missing[] = 'consultas previas';
        }
        if ($previousLabCount === 0) {
            $missing[] = 'laboratorios previos';
        }
        if ($radiologyCount === 0) {
            $missing[] = 'estudios de imagen';
        }
        if ($biosignalCount === 0) {
            $missing[] = 'bioseñales';
        }

        $allergyNote = $allergyCount > 0
            ? " ⚠️ Paciente con {$allergyCount} alergia(s) activa(s) — verificar antes de prescribir."
            : '';

        if (empty($missing)) {
            return 'Cobertura del contexto: COMPLETA (consulta actual + antecedentes + alergias + consultas previas + laboratorios + estudios de imagen + bioseñales + demografía).'.$allergyNote;
        }

        return 'Cobertura del contexto: PARCIAL. Faltan: '.implode(', ', $missing).'. Ajusta nivel de certeza y dilo explícitamente.'.$allergyNote;
    }

    private function loadPreviousConsultations(Consultation $current, ?int $ownerUserId = null): Collection
    {
        $query = Consultation::query()
            ->where('organization_id', $current->organization_id)
            ->where('patient_id', $current->patient_id)
            ->where('id', '!=', $current->id)
            ->when($current->consulted_at, function ($query) use ($current) {
                $query->where('consulted_at', '<=', $current->consulted_at);
            })
            ->with([
                'diagnoses:id,consultation_id,code,description',
                'prescriptions:id,consultation_id,medication,dosage,frequency,duration,route',
            ])
            ->orderByDesc('consulted_at')
            ->limit(10);

        if ($ownerUserId !== null) {
            $query->where('created_by_user_id', $ownerUserId);
        }

        return $query->get();
    }

    private function loadPreviousLabs(Consultation $current, ?int $ownerUserId = null): Collection
    {
        $query = ClinicalResult::query()
            ->where('organization_id', $current->organization_id)
            ->where('patient_id', $current->patient_id)
            ->where(function ($query) use ($current) {
                $query->whereNull('consultation_id')
                    ->orWhere('consultation_id', '!=', $current->id);
            })
            ->when($current->consulted_at, function ($query) use ($current) {
                $query->where(function ($dateQuery) use ($current) {
                    $dateQuery->where('observed_at', '<=', $current->consulted_at)
                        ->orWhere(function ($fallback) use ($current) {
                            $fallback->whereNull('observed_at')
                                ->where('created_at', '<=', $current->consulted_at);
                        });
                });
            })
            ->orderByDesc('observed_at')
            ->orderByDesc('created_at')
            ->limit(5);

        if ($ownerUserId !== null) {
            $query->where('created_by_user_id', $ownerUserId);
        }

        return $query->get();
    }

    private function loadRecentConsultationsForPatient(Patient $patient, ?int $ownerUserId = null): Collection
    {
        return Consultation::query()
            ->where('organization_id', $patient->organization_id)
            ->where('patient_id', $patient->id)
            ->when($ownerUserId !== null, fn ($query) => $query->where('created_by_user_id', $ownerUserId))
            ->with([
                'diagnoses:id,consultation_id,code,description',
                'prescriptions:id,consultation_id,medication,dosage,frequency,duration,route',
            ])
            ->orderByDesc('consulted_at')
            ->limit(10)
            ->get();
    }

    private function loadRecentLabsForPatient(Patient $patient): Collection
    {
        return ClinicalResult::query()
            ->where('organization_id', $patient->organization_id)
            ->where('patient_id', $patient->id)
            ->orderByDesc('observed_at')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();
    }

    private function loadRadiologyForPatient(Patient $patient): Collection
    {
        return RadiologyUpload::query()
            ->where('organization_id', $patient->organization_id)
            ->where('patient_id', $patient->id)
            ->where('status', 'completed')
            ->orderByDesc('processed_at')
            ->orderByDesc('created_at')
            ->limit(3)
            ->get();
    }

    private function loadRadiologyReportsForPatient(Patient $patient): Collection
    {
        return RadiologyReport::query()
            ->where('organization_id', $patient->organization_id)
            ->where('patient_id', $patient->id)
            ->whereIn('status', ['signed', 'reviewed', 'draft'])
            ->orderByDesc('created_at')
            ->limit(3)
            ->get();
    }

    private function loadBiosignalForPatient(Patient $patient): Collection
    {
        return BiosignalStudy::query()
            ->where('organization_id', $patient->organization_id)
            ->where('patient_id', $patient->id)
            ->whereIn('status', ['ready', 'completed', 'processed'])
            ->orderByDesc('processed_at')
            ->orderByDesc('created_at')
            ->limit(3)
            ->get();
    }

    private function normalizeText(string $value, int $maxLen = 220): string
    {
        $clean = preg_replace('/\s+/u', ' ', trim($value));
        $clean = $clean ?: '';

        return Str::limit($clean, $maxLen, '...');
    }

    private function generateWithFallback(Content $content): mixed
    {
        $candidates = $this->buildModelCandidates();
        $attempts = count($candidates);
        $lastException = null;

        foreach ($candidates as $index => $candidate) {
            try {
                $response = $this->client()
                    ->generativeModel(\App\Ai\Vertex\VertexGemini::model($candidate))
                    ->withSystemInstruction(Content::parse(self::SYSTEM_PROMPT))
                    ->generateContent($content);

                $this->lastUsedModel = $candidate;

                if ($candidate !== $this->model) {
                    Log::warning('Gemini model fallback applied (VirtualDoctorAiService)', [
                        'configured_model' => $this->model,
                        'used_model' => $candidate,
                    ]);
                }

                return $response;
            } catch (Throwable $exception) {
                $lastException = $exception;
                $isLastAttempt = ($index + 1) >= $attempts;

                if ($isLastAttempt || ! $this->isModelCompatibilityError($exception)) {
                    throw $exception;
                }

                Log::warning('Gemini model unavailable, trying fallback (VirtualDoctorAiService)', [
                    'model' => $candidate,
                    'next_model' => $candidates[$index + 1] ?? null,
                    'message' => $exception->getMessage(),
                ]);
            }
        }

        if ($lastException instanceof Throwable) {
            throw $lastException;
        }

        throw new RuntimeException('No fue posible inicializar un modelo Gemini compatible.');
    }

    private function buildModelCandidates(): array
    {
        $configured = $this->normalizeModelName($this->model);
        // Solo modelos ESTABLES + aliases -latest (siempre apuntan al GA
        // vigente). Los -preview los apaga Google sin aviso.
        $fallbacks = [
            'gemini-3.8-flash',
            'gemini-3.5-flash',
            // gemini-2.5-pro y gemini-2.5-flash salieron: retiro oficial en Vertex AI el 20-oct-2026 («Model versions and
            // lifecycle») y en la Gemini API el 1-dic-2026 («Deprecations»), consultado el 2026-11-25.
            'gemini-pro-latest',
            'gemini-flash-latest',
        ];

        return array_values(array_unique(array_filter(array_merge(
            [$configured],
            $fallbacks
        ))));
    }

    private function normalizeModelName(?string $model): string
    {
        $value = trim((string) $model);
        if ($value === '') {
            return 'gemini-3.8-flash';
        }

        return preg_replace('#^models/#', '', $value) ?: 'gemini-3.1-pro-preview';
    }

    private function isModelCompatibilityError(Throwable $exception): bool
    {
        $message = strtolower($exception->getMessage());

        return str_contains($message, 'not found for api version')
            || str_contains($message, 'not supported for generatecontent')
            || str_contains($message, 'call listmodels');
    }
}
