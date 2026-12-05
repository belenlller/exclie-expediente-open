<?php

namespace App\Mcp\Tools\Analytics;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Consultation;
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

#[Name('get-consultation-stats')]
#[Title('Get Consultation Stats')]
#[Description('Estadísticas de consultas agrupadas por doctor y por período (día/semana/mes/año). Permite filtrar por rango de fechas y doctor específico. Scoped por organización.')]
#[IsReadOnly]
class GetConsultationStatsTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'period' => $schema->string('Período de agrupación: day, week, month, year (default: month)'),
            'start_date' => $schema->string('Fecha de inicio en formato Y-m-d (opcional, default: 6 meses atrás)'),
            'end_date' => $schema->string('Fecha de fin en formato Y-m-d (opcional, default: hoy)'),
            'doctor_id' => $schema->integer('ID del doctor para filtrar (opcional, sin filtro muestra todos)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $input = [
            'period' => $request->string('period') ?: 'month',
            'start_date' => $request->string('start_date'),
            'end_date' => $request->string('end_date'),
            'doctor_id' => $request->integer('doctor_id'),
        ];

        try {
            $user = $request->user();
            $orgId = $user?->current_organization_id;

            if (! $orgId) {
                $this->audit($request, 'analytics', 'get-consultation-stats', $input, false, 'Usuario sin organización', $this->elapsed($startTime));

                return Response::error('El usuario no tiene una organización activa.');
            }

            $period = in_array($input['period'], ['day', 'week', 'month', 'year']) ? $input['period'] : 'month';
            $startDate = $input['start_date'] ? Carbon::parse($input['start_date'])->startOfDay() : Carbon::now()->subMonths(6)->startOfDay();
            $endDate = $input['end_date'] ? Carbon::parse($input['end_date'])->endOfDay() : Carbon::now()->endOfDay();

            // Selección del formato de agrupación según el motor de BD
            $groupFormat = match ($period) {
                'day' => "DATE_FORMAT(consulted_at, '%Y-%m-%d')",
                'week' => "DATE_FORMAT(consulted_at, '%x-W%v')",
                'month' => "DATE_FORMAT(consulted_at, '%Y-%m')",
                'year' => "DATE_FORMAT(consulted_at, '%Y')",
            };

            // Consultas agrupadas por período
            $byPeriodQuery = Consultation::query()
                ->where('organization_id', $orgId)
                ->whereBetween('consulted_at', [$startDate, $endDate])
                ->whereNull('deleted_at')
                ->select(
                    DB::raw("{$groupFormat} as periodo"),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy('periodo')
                ->orderBy('periodo');

            if ($input['doctor_id']) {
                $byPeriodQuery->where('doctor_id', $input['doctor_id']);
            }

            $byPeriod = $byPeriodQuery->get();

            // Consultas agrupadas por doctor
            $byDoctorQuery = Consultation::query()
                ->where('consultations.organization_id', $orgId)
                ->whereBetween('consultations.consulted_at', [$startDate, $endDate])
                ->whereNull('consultations.deleted_at')
                ->join('doctors', 'consultations.doctor_id', '=', 'doctors.id')
                ->join('users', 'doctors.user_id', '=', 'users.id')
                ->select(
                    'consultations.doctor_id',
                    DB::raw("CONCAT(users.first_name, ' ', COALESCE(users.last_name_paternal, '')) as doctor_nombre"),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy('consultations.doctor_id', 'users.first_name', 'users.last_name_paternal')
                ->orderByDesc('total');

            if ($input['doctor_id']) {
                $byDoctorQuery->where('consultations.doctor_id', $input['doctor_id']);
            }

            $byDoctor = $byDoctorQuery->get();

            // Total general
            $totalQuery = Consultation::query()
                ->where('organization_id', $orgId)
                ->whereBetween('consulted_at', [$startDate, $endDate])
                ->whereNull('deleted_at');

            if ($input['doctor_id']) {
                $totalQuery->where('doctor_id', $input['doctor_id']);
            }

            $total = $totalQuery->count();

            // Promedio diario
            $daysDiff = max($startDate->diffInDays($endDate), 1);
            $avgPerDay = round($total / $daysDiff, 2);

            $result = [
                'periodo' => $period,
                'rango' => [
                    'inicio' => $startDate->toDateString(),
                    'fin' => $endDate->toDateString(),
                ],
                'total_consultas' => $total,
                'promedio_diario' => $avgPerDay,
                'por_periodo' => $byPeriod->toArray(),
                'por_doctor' => $byDoctor->toArray(),
            ];

            $this->audit($request, 'analytics', 'get-consultation-stats', $input, true, null, $this->elapsed($startTime));

            return Response::json($result);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'analytics', 'get-consultation-stats', $input, $e, $this->elapsed($startTime), "Error obteniendo estadísticas de consultas");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
