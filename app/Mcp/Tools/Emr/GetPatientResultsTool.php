<?php

namespace App\Mcp\Tools\Emr;

use App\Domain\Clinical\Services\PatientAccessLogger;
use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\ClinicalResult;
use App\Models\Patient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-patient-results')]
#[Title('Resultados Clínicos del Paciente')]
#[Description('Obtiene los resultados clínicos (laboratorio, gabinete, etc.) de un paciente. Verifica acceso del doctor.')]
#[IsReadOnly]
class GetPatientResultsTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'patient_id' => $schema->integer('ID del paciente'),
            'limit' => $schema->integer('Cantidad máxima de resultados (default: 10)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $patientId = $request->integer('patient_id');
        $limit = $request->integer('limit') ?: 10;

        try {
            if (! $patientId) {
                return Response::error('El parámetro "patient_id" es obligatorio.');
            }

            $patient = Patient::find($patientId);

            if (! $patient) {
                $this->audit($request, 'emr', 'get-patient-results', compact('patientId', 'limit'), false, 'Paciente no encontrado', $this->elapsed($startTime));

                return Response::error('Paciente no encontrado.');
            }

            if (! $patient->isAccessibleBy($request->user())) {
                $this->audit($request, 'emr', 'get-patient-results', compact('patientId', 'limit'), false, 'Acceso denegado', $this->elapsed($startTime));

                return Response::error('No tienes acceso a este paciente.');
            }

            $results = ClinicalResult::where('patient_id', $patientId)
                ->orderByDesc('observed_at')
                ->orderByDesc('created_at')
                ->limit($limit)
                ->get()
                ->map(fn (ClinicalResult $r) => [
                    'id' => $r->id,
                    'title' => $r->title,
                    'result_text' => $r->result_text,
                    'numeric_value' => $r->numeric_value,
                    'unit' => $r->unit,
                    'reference_range' => $r->reference_range,
                    'observed_at' => $r->observed_at?->format('Y-m-d H:i'),
                    'ai_summary_text' => $r->ai_summary_text,
                    'consultation_id' => $r->consultation_id,
                    'created_at' => $r->created_at?->format('Y-m-d H:i'),
                ]);

            PatientAccessLogger::logAs($request->user(), $patient, 'ai_read', request(), PatientAccessLogger::VIA_MCP, 'get-patient-results');

            $this->audit($request, 'emr', 'get-patient-results', compact('patientId', 'limit'), true, null, $this->elapsed($startTime));

            return Response::json([
                'patient_id' => $patientId,
                'total' => $results->count(),
                'results' => $results->values()->all(),
            ]);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'emr', 'get-patient-results', compact('patientId', 'limit'), $e, $this->elapsed($startTime), "Error obteniendo resultados");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
