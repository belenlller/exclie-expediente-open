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

#[Name('get-patient-timeline')]
#[Title('Línea de Tiempo del Paciente')]
#[Description('Construye una línea de tiempo unificada con consultas, resultados clínicos y vacunas del paciente, ordenada cronológicamente.')]
#[IsReadOnly]
class GetPatientTimelineTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'patient_id' => $schema->integer('ID del paciente'),
            'limit' => $schema->integer('Cantidad máxima de eventos en la línea de tiempo (default: 20)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $patientId = $request->integer('patient_id');
        $limit = $request->integer('limit') ?: 20;

        try {
            if (! $patientId) {
                return Response::error('El parámetro "patient_id" es obligatorio.');
            }

            $user = $request->user();

            if (! $user) {
                return Response::error('Usuario no autenticado.');
            }

            $patient = Patient::find($patientId);

            if (! $patient) {
                $this->audit($request, 'emr', 'get-patient-timeline', compact('patientId', 'limit'), false, 'Paciente no encontrado', $this->elapsed($startTime));

                return Response::error('Paciente no encontrado.');
            }

            if (! $patient->isAccessibleBy($user)) {
                $this->audit($request, 'emr', 'get-patient-timeline', compact('patientId', 'limit'), false, 'Acceso denegado', $this->elapsed($startTime));

                return Response::error('No tienes acceso a este paciente.');
            }

            $timeline = collect();

            // Consultations. Misma visibilidad que el expediente: sin view_all_consultations, solo las que escribió
            // (revisión de acceso a la IA, 2026-11-28).
            $ownerId = app(ClinicalAiAccess::class)->consultationOwnerFilter($patient, $user);
            $consultations = $patient->consultations()
                ->when($ownerId !== null, fn ($q) => $q->where('created_by_user_id', $ownerId))
                ->with(['diagnoses', 'doctor'])
                ->orderByDesc('consulted_at')
                ->limit($limit)
                ->get();

            foreach ($consultations as $c) {
                $diagnosesSummary = $c->diagnoses->map(fn ($d) => $d->description)->implode(', ');

                $timeline->push([
                    'type' => 'consultation',
                    'date' => $c->consulted_at?->format('Y-m-d H:i'),
                    'timestamp' => $c->consulted_at?->timestamp ?? 0,
                    'title' => 'Consulta médica',
                    'subtitle' => $c->reason ?? 'Sin motivo especificado',
                    'details' => [
                        'id' => $c->id,
                        'visit_kind' => $c->visit_kind,
                        'doctor' => $c->doctor?->name ?? null,
                        'diagnoses' => $diagnosesSummary ?: null,
                        'assessment' => $c->assessment,
                        'is_approved' => (bool) $c->is_approved,
                    ],
                ]);
            }

            // Clinical results
            $results = $patient->clinicalResults()
                ->orderByDesc('observed_at')
                ->limit($limit)
                ->get();

            foreach ($results as $r) {
                $value = $r->numeric_value
                    ? "{$r->numeric_value} {$r->unit}"
                    : ($r->result_text ? mb_substr($r->result_text, 0, 80) . '...' : null);

                $timeline->push([
                    'type' => 'clinical_result',
                    'date' => ($r->observed_at ?? $r->created_at)?->format('Y-m-d H:i'),
                    'timestamp' => ($r->observed_at ?? $r->created_at)?->timestamp ?? 0,
                    'title' => 'Resultado clínico',
                    'subtitle' => $r->title,
                    'details' => [
                        'id' => $r->id,
                        'value' => $value,
                        'reference_range' => $r->reference_range,
                        'ai_summary' => $r->ai_summary_text,
                        'consultation_id' => $r->consultation_id,
                    ],
                ]);
            }

            // Vaccines (through consultations): solo de las consultas que el usuario ve (B1, 2026-11-29).
            $vaccines = $patient->consultations()
                ->when($ownerId !== null, fn ($q) => $q->where('created_by_user_id', $ownerId))
                ->with('vaccines')
                ->get()
                ->pluck('vaccines')
                ->flatten()
                ->sortByDesc('application_date')
                ->take($limit);

            foreach ($vaccines as $v) {
                $timeline->push([
                    'type' => 'vaccine',
                    'date' => $v->application_date?->format('Y-m-d'),
                    'timestamp' => $v->application_date?->timestamp ?? 0,
                    'title' => 'Vacuna aplicada',
                    'subtitle' => $v->vaccine_name,
                    'details' => [
                        'id' => $v->id,
                        'dose_type' => $v->dose_type,
                        'lot_number' => $v->lot_number,
                        'manufacturer' => $v->manufacturer,
                        'consultation_id' => $v->consultation_id,
                    ],
                ]);
            }

            // Sort by timestamp descending and take the limit
            $sorted = $timeline
                ->sortByDesc('timestamp')
                ->take($limit)
                ->values()
                ->map(function ($item) {
                    unset($item['timestamp']);

                    return $item;
                })
                ->all();

            PatientAccessLogger::logAs($request->user(), $patient, 'ai_read', request(), PatientAccessLogger::VIA_MCP, 'get-patient-timeline');

            $this->audit($request, 'emr', 'get-patient-timeline', compact('patientId', 'limit'), true, null, $this->elapsed($startTime));

            return Response::json([
                'patient_id' => $patientId,
                'patient_name' => $patient->full_name,
                'total_events' => count($sorted),
                'timeline' => $sorted,
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'get-patient-timeline', compact('patientId', 'limit'), $e, $this->elapsed($startTime), "Error generando línea de tiempo");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
