<?php

namespace App\Mcp\Tools\Analytics;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\ConsultationDiagnosis;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-diagnosis-frequency')]
#[Title('Get Diagnosis Frequency')]
#[Description('Top N diagnósticos más frecuentes en un período. Agrupa por código + descripción, ordena por frecuencia descendente. Scoped por organización.')]
#[IsReadOnly]
class GetDiagnosisFrequencyTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'limit' => $schema->integer('Número máximo de diagnósticos a retornar (default: 20)'),
            'start_date' => $schema->string('Fecha de inicio en formato Y-m-d (opcional, default: 12 meses atrás)'),
            'end_date' => $schema->string('Fecha de fin en formato Y-m-d (opcional, default: hoy)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $input = [
            'limit' => $request->integer('limit') ?: 20,
            'start_date' => $request->string('start_date'),
            'end_date' => $request->string('end_date'),
        ];

        try {
            $user = $request->user();
            $orgId = $user?->current_organization_id;

            if (! $orgId) {
                $this->audit($request, 'analytics', 'get-diagnosis-frequency', $input, false, 'Usuario sin organización', $this->elapsed($startTime));

                return Response::error('El usuario no tiene una organización activa.');
            }

            $limit = min(max($input['limit'], 1), 100); // Entre 1 y 100
            $startDate = $input['start_date'] ? Carbon::parse($input['start_date'])->startOfDay() : Carbon::now()->subYear()->startOfDay();
            $endDate = $input['end_date'] ? Carbon::parse($input['end_date'])->endOfDay() : Carbon::now()->endOfDay();

            // Top diagnósticos
            $topDiagnoses = ConsultationDiagnosis::query()
                ->join('consultations', 'consultation_diagnoses.consultation_id', '=', 'consultations.id')
                ->where('consultations.organization_id', $orgId)
                ->whereBetween('consultations.consulted_at', [$startDate, $endDate])
                ->whereNull('consultation_diagnoses.deleted_at')
                ->whereNull('consultations.deleted_at')
                ->select(
                    'consultation_diagnoses.code',
                    'consultation_diagnoses.code_system',
                    'consultation_diagnoses.description',
                    DB::raw('COUNT(*) as frecuencia'),
                    DB::raw('COUNT(DISTINCT consultations.patient_id) as pacientes_unicos'),
                    DB::raw('SUM(CASE WHEN consultation_diagnoses.is_primary = 1 THEN 1 ELSE 0 END) as veces_como_primario')
                )
                ->groupBy(
                    'consultation_diagnoses.code',
                    'consultation_diagnoses.code_system',
                    'consultation_diagnoses.description'
                )
                ->orderByDesc('frecuencia')
                ->limit($limit)
                ->get()
                ->map(fn ($row) => [
                    'codigo' => $row->code,
                    'sistema' => $row->code_system,
                    'descripcion' => $row->description,
                    'frecuencia' => $row->frecuencia,
                    'pacientes_unicos' => $row->pacientes_unicos,
                    'veces_como_primario' => $row->veces_como_primario,
                ])
                ->toArray();

            // Total diagnósticos en el período
            $totalDiagnoses = ConsultationDiagnosis::query()
                ->join('consultations', 'consultation_diagnoses.consultation_id', '=', 'consultations.id')
                ->where('consultations.organization_id', $orgId)
                ->whereBetween('consultations.consulted_at', [$startDate, $endDate])
                ->whereNull('consultation_diagnoses.deleted_at')
                ->whereNull('consultations.deleted_at')
                ->count();

            // Total diagnósticos únicos
            $uniqueDiagnoses = ConsultationDiagnosis::query()
                ->join('consultations', 'consultation_diagnoses.consultation_id', '=', 'consultations.id')
                ->where('consultations.organization_id', $orgId)
                ->whereBetween('consultations.consulted_at', [$startDate, $endDate])
                ->whereNull('consultation_diagnoses.deleted_at')
                ->whereNull('consultations.deleted_at')
                ->distinct('consultation_diagnoses.code')
                ->count('consultation_diagnoses.code');

            $result = [
                'rango' => [
                    'inicio' => $startDate->toDateString(),
                    'fin' => $endDate->toDateString(),
                ],
                'total_diagnosticos_registrados' => $totalDiagnoses,
                'diagnosticos_unicos' => $uniqueDiagnoses,
                'top_diagnosticos' => $topDiagnoses,
                'limite_solicitado' => $limit,
            ];

            $this->audit($request, 'analytics', 'get-diagnosis-frequency', $input, true, null, $this->elapsed($startTime));

            return Response::json($result);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'analytics', 'get-diagnosis-frequency', $input, $e, $this->elapsed($startTime), "Error obteniendo frecuencia de diagnósticos");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
