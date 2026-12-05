<?php

namespace App\Mcp\Tools\Emr;

use App\Domain\Clinical\Services\ClinicalAiAccess;
use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Patient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('generate-ai-summary')]
#[Title('Resumen IA del Paciente')]
#[Description('Genera un resumen textual del historial clínico reciente del paciente. Compila consultas, diagnósticos, recetas y resultados. Placeholder para integración futura con Gemini.')]
#[IsReadOnly]
class GenerateAiSummaryTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'patient_id' => $schema->integer('ID del paciente'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $patientId = $request->integer('patient_id');

        try {
            if (! $patientId) {
                return Response::error('El parámetro "patient_id" es obligatorio.');
            }

            $user = $request->user();

            if (! $user) {
                return Response::error('Usuario no autenticado.');
            }

            $patient = Patient::with(['allergies', 'antecedents'])->find($patientId);

            if (! $patient) {
                $this->audit($request, 'emr', 'generate-ai-summary', compact('patientId'), false, 'Paciente no encontrado', $this->elapsed($startTime));

                return Response::error('Paciente no encontrado.');
            }

            if (! $patient->isAccessibleBy($user)) {
                $this->audit($request, 'emr', 'generate-ai-summary', compact('patientId'), false, 'Acceso denegado', $this->elapsed($startTime));

                return Response::error('No tienes acceso a este paciente.');
            }

            // Load recent consultations with relationships. Misma visibilidad que el expediente: sin
            // view_all_consultations, solo las que el usuario escribió, con sus vacunas (M1, 2026-11-29).
            $ownerId = app(ClinicalAiAccess::class)->consultationOwnerFilter($patient, $user);
            $consultations = $patient->consultations()
                ->when($ownerId !== null, fn ($q) => $q->where('created_by_user_id', $ownerId))
                ->with(['diagnoses', 'prescriptions', 'vaccines'])
                ->orderByDesc('consulted_at')
                ->limit(10)
                ->get();

            // Load recent clinical results
            $results = $patient->clinicalResults()
                ->orderByDesc('observed_at')
                ->limit(10)
                ->get();

            // Build the summary text
            $summary = $this->buildSummary($patient, $consultations, $results);

            PatientAccessLogger::logAs($request->user(), $patient, 'ai_read', request(), PatientAccessLogger::VIA_MCP, 'generate-ai-summary');

            $this->audit($request, 'emr', 'generate-ai-summary', compact('patientId'), true, null, $this->elapsed($startTime));

            return Response::json([
                'patient_id' => $patientId,
                'patient_name' => $patient->full_name,
                'generated_at' => now()->format('Y-m-d H:i:s'),
                'source' => 'compiled_data',
                'note' => 'Resumen compilado de datos clínicos. La integración con Gemini AI se agregará en una fase futura.',
                'summary' => $summary,
                'data_points' => [
                    'consultations_analyzed' => $consultations->count(),
                    'results_analyzed' => $results->count(),
                    'allergies_count' => $patient->allergies->count(),
                    'antecedents_count' => $patient->antecedents->count(),
                ],
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'generate-ai-summary', compact('patientId'), $e, $this->elapsed($startTime), "Error generando resumen");
        }
    }

    private function buildSummary(Patient $patient, $consultations, $results): string
    {
        $lines = [];

        // Patient header
        $lines[] = "=== RESUMEN CLÍNICO ===";
        $lines[] = "Paciente: {$patient->full_name}";
        $lines[] = "Edad: {$patient->age} años | Sexo: {$patient->sex} | Tipo de sangre: " . ($patient->blood_type ?? 'No registrado');
        $lines[] = "";

        // Allergies
        if ($patient->allergies->isNotEmpty()) {
            $lines[] = "--- ALERGIAS ---";
            foreach ($patient->allergies as $allergy) {
                $severity = $allergy->severity ? " (Severidad: {$allergy->severity})" : '';
                $lines[] = "- {$allergy->allergen}: {$allergy->reaction}{$severity}";
            }
            $lines[] = "";
        }

        // Antecedents
        if ($patient->antecedents->isNotEmpty()) {
            $lines[] = "--- ANTECEDENTES ---";
            $grouped = $patient->antecedents->groupBy('type');
            foreach ($grouped as $type => $items) {
                $lines[] = "{$type}:";
                foreach ($items as $item) {
                    $lines[] = "  - {$item->description}" . ($item->notes ? " ({$item->notes})" : '');
                }
            }
            $lines[] = "";
        }

        // Recent consultations
        if ($consultations->isNotEmpty()) {
            $lines[] = "--- ÚLTIMAS CONSULTAS ({$consultations->count()}) ---";
            foreach ($consultations as $c) {
                $date = $c->consulted_at?->format('d/m/Y');
                $lines[] = "[{$date}] {$c->visit_kind} — Motivo: " . ($c->reason ?? 'No especificado');

                if ($c->assessment) {
                    $lines[] = "  Evaluación: {$c->assessment}";
                }
                if ($c->plan) {
                    $lines[] = "  Plan: {$c->plan}";
                }

                // Diagnoses
                if ($c->diagnoses->isNotEmpty()) {
                    $diagList = $c->diagnoses->map(fn ($d) => "{$d->code} - {$d->description}" . ($d->is_primary ? ' [PRINCIPAL]' : ''))->implode('; ');
                    $lines[] = "  Dx: {$diagList}";
                }

                // Prescriptions
                if ($c->prescriptions->isNotEmpty()) {
                    $rxList = $c->prescriptions->map(fn ($p) => "{$p->medication} {$p->dosage} {$p->frequency} x {$p->duration}")->implode('; ');
                    $lines[] = "  Rx: {$rxList}";
                }

                // Vital signs summary
                $vitals = collect([
                    $c->pulse ? "FC:{$c->pulse}" : null,
                    ($c->bp_systolic && $c->bp_diastolic) ? "TA:{$c->bp_systolic}/{$c->bp_diastolic}" : null,
                    $c->temperature_c ? "T:{$c->temperature_c}C" : null,
                    $c->oxygen_saturation ? "SpO2:{$c->oxygen_saturation}%" : null,
                    $c->weight_kg ? "Peso:{$c->weight_kg}kg" : null,
                ])->filter()->implode(' | ');

                if ($vitals) {
                    $lines[] = "  SV: {$vitals}";
                }

                $lines[] = "";
            }
        } else {
            $lines[] = "--- Sin consultas registradas ---";
            $lines[] = "";
        }

        // Recent clinical results
        if ($results->isNotEmpty()) {
            $lines[] = "--- RESULTADOS CLÍNICOS RECIENTES ({$results->count()}) ---";
            foreach ($results as $r) {
                $date = $r->observed_at?->format('d/m/Y') ?? $r->created_at?->format('d/m/Y');
                $value = $r->numeric_value ? "{$r->numeric_value} {$r->unit}" : ($r->result_text ? mb_substr($r->result_text, 0, 100) : 'Sin valor');
                $ref = $r->reference_range ? " (Ref: {$r->reference_range})" : '';
                $lines[] = "[{$date}] {$r->title}: {$value}{$ref}";
            }
            $lines[] = "";
        }

        $lines[] = "=== FIN DEL RESUMEN ===";

        return implode("\n", $lines);
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
