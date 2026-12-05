<?php

namespace App\Mcp\Tools\Analytics;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Patient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Facades\DB;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-patient-demographics')]
#[Title('Get Patient Demographics')]
#[Description('Distribución demográfica de pacientes: por sexo (M/F), grupos de edad (0-17, 18-30, 31-45, 46-60, 61+) y top 10 estados de residencia. Scoped por organización.')]
#[IsReadOnly]
class GetPatientDemographicsTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);

        try {
            $user = $request->user();
            $orgId = $user?->current_organization_id;

            if (! $orgId) {
                $this->audit($request, 'analytics', 'get-patient-demographics', [], false, 'Usuario sin organización', $this->elapsed($startTime));

                return Response::error('El usuario no tiene una organización activa.');
            }

            // Distribución por sexo
            $bySex = Patient::query()
                ->where('organization_id', $orgId)
                ->whereNull('deleted_at')
                ->select('sex', DB::raw('COUNT(*) as total'))
                ->groupBy('sex')
                ->get()
                ->mapWithKeys(fn ($row) => [($row->sex ?? 'sin_dato') => $row->total])
                ->toArray();

            // Distribución por grupos de edad
            $ageGroups = Patient::query()
                ->where('organization_id', $orgId)
                ->whereNull('deleted_at')
                ->whereNotNull('birth_date')
                ->select(DB::raw("
                    CASE
                        WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 0 AND 17 THEN '0-17'
                        WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 18 AND 30 THEN '18-30'
                        WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 31 AND 45 THEN '31-45'
                        WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) BETWEEN 46 AND 60 THEN '46-60'
                        WHEN TIMESTAMPDIFF(YEAR, birth_date, CURDATE()) > 60 THEN '61+'
                        ELSE 'sin_dato'
                    END as grupo_edad
                "), DB::raw('COUNT(*) as total'))
                ->groupBy('grupo_edad')
                ->orderByRaw("FIELD(grupo_edad, '0-17', '18-30', '31-45', '46-60', '61+', 'sin_dato')")
                ->get()
                ->mapWithKeys(fn ($row) => [$row->grupo_edad => $row->total])
                ->toArray();

            // Pacientes sin fecha de nacimiento
            $sinFechaNacimiento = Patient::query()
                ->where('organization_id', $orgId)
                ->whereNull('deleted_at')
                ->whereNull('birth_date')
                ->count();

            if ($sinFechaNacimiento > 0) {
                $ageGroups['sin_fecha_nacimiento'] = $sinFechaNacimiento;
            }

            // Top 10 estados (por dirección)
            $topStates = Patient::query()
                ->where('patients.organization_id', $orgId)
                ->whereNull('patients.deleted_at')
                ->whereNotNull('patients.address_state_id')
                ->join('mx_states', 'patients.address_state_id', '=', 'mx_states.id')
                ->select('mx_states.name as estado', DB::raw('COUNT(*) as total'))
                ->groupBy('mx_states.name')
                ->orderByDesc('total')
                ->limit(10)
                ->get()
                ->toArray();

            // Total general
            $totalPatients = Patient::query()
                ->where('organization_id', $orgId)
                ->whereNull('deleted_at')
                ->count();

            $result = [
                'total_pacientes' => $totalPatients,
                'por_sexo' => $bySex,
                'por_grupo_edad' => $ageGroups,
                'top_10_estados' => $topStates,
                'organizacion_id' => $orgId,
            ];

            $this->audit($request, 'analytics', 'get-patient-demographics', [], true, null, $this->elapsed($startTime));

            return Response::json($result);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'analytics', 'get-patient-demographics', [], $e, $this->elapsed($startTime), "Error obteniendo demografía de pacientes");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
