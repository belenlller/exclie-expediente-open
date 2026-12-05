<?php

namespace App\Mcp\Tools\Analytics;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Consultation;
use App\Models\Patient;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Illuminate\Support\Carbon;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Tool;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Attributes\Title;
use Laravel\Mcp\Server\Tools\Annotations\IsReadOnly;

#[Name('get-dashboard-kpis')]
#[Title('Get Dashboard KPIs')]
#[Description('Retorna KPIs principales del dashboard: consultas hoy, este mes, este año, pacientes nuevos este mes y total de pacientes activos. Scoped por organización del usuario.')]
#[IsReadOnly]
class GetDashboardKpisTool extends Tool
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
                $this->audit($request, 'analytics', 'get-dashboard-kpis', [], false, 'Usuario sin organización', $this->elapsed($startTime));

                return Response::error('El usuario no tiene una organización activa.');
            }

            $today = Carbon::today();
            $startOfMonth = Carbon::now()->startOfMonth();
            $startOfYear = Carbon::now()->startOfYear();

            $consultationsToday = Consultation::query()
                ->where('organization_id', $orgId)
                ->whereDate('consulted_at', $today)
                ->count();

            $consultationsThisMonth = Consultation::query()
                ->where('organization_id', $orgId)
                ->whereBetween('consulted_at', [$startOfMonth, Carbon::now()])
                ->count();

            $consultationsThisYear = Consultation::query()
                ->where('organization_id', $orgId)
                ->whereBetween('consulted_at', [$startOfYear, Carbon::now()])
                ->count();

            $newPatientsThisMonth = Patient::query()
                ->where('organization_id', $orgId)
                ->whereBetween('created_at', [$startOfMonth, Carbon::now()])
                ->count();

            $totalActivePatients = Patient::query()
                ->where('organization_id', $orgId)
                ->count();

            $pendingApprovals = Consultation::query()
                ->where('organization_id', $orgId)
                ->where('is_approved', false)
                ->whereNotNull('created_by')
                ->whereColumn('created_by', '!=', 'doctor_id')
                ->count();

            $kpis = [
                'consultas_hoy' => $consultationsToday,
                'consultas_este_mes' => $consultationsThisMonth,
                'consultas_este_anio' => $consultationsThisYear,
                'pacientes_nuevos_este_mes' => $newPatientsThisMonth,
                'total_pacientes_activos' => $totalActivePatients,
                'consultas_pendientes_aprobacion' => $pendingApprovals,
                'fecha_consulta' => $today->toDateString(),
                'organizacion_id' => $orgId,
            ];

            $this->audit($request, 'analytics', 'get-dashboard-kpis', [], true, null, $this->elapsed($startTime));

            return Response::json($kpis);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'analytics', 'get-dashboard-kpis', [], $e, $this->elapsed($startTime), "Error obteniendo KPIs");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
