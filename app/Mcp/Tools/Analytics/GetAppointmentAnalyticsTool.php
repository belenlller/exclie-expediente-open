<?php

namespace App\Mcp\Tools\Analytics;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Appointment;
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

#[Name('get-appointment-analytics')]
#[Title('Get Appointment Analytics')]
#[Description('Analíticas de citas: total en período, tasa de no-show, tasa de cancelación, promedio diario, día más ocupado y hora más ocupada. Filtrado por usuario autenticado.')]
#[IsReadOnly]
class GetAppointmentAnalyticsTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'start_date' => $schema->string('Fecha de inicio en formato Y-m-d (opcional, default: 3 meses atrás)'),
            'end_date' => $schema->string('Fecha de fin en formato Y-m-d (opcional, default: hoy)'),
        ];
    }

    public function handle(Request $request): Response
    {
        $startTime = microtime(true);
        $input = [
            'start_date' => $request->string('start_date'),
            'end_date' => $request->string('end_date'),
        ];

        try {
            $user = $request->user();

            if (! $user) {
                $this->audit($request, 'analytics', 'get-appointment-analytics', $input, false, 'Usuario no autenticado', $this->elapsed($startTime));

                return Response::error('Usuario no autenticado.');
            }

            $startDate = $input['start_date'] ? Carbon::parse($input['start_date'])->startOfDay() : Carbon::now()->subMonths(3)->startOfDay();
            $endDate = $input['end_date'] ? Carbon::parse($input['end_date'])->endOfDay() : Carbon::now()->endOfDay();

            $baseQuery = Appointment::query()
                ->where('user_id', $user->id)
                ->whereBetween('start', [$startDate, $endDate]);

            // Total de citas
            $totalAppointments = (clone $baseQuery)->count();

            // Conteo por status
            $byStatus = (clone $baseQuery)
                ->select('status', DB::raw('COUNT(*) as total'))
                ->groupBy('status')
                ->get()
                ->mapWithKeys(fn ($row) => [$row->status => $row->total])
                ->toArray();

            // Tasas
            $noShowCount = $byStatus[Appointment::STATUS_NO_SHOW] ?? 0;
            $canceledCount = $byStatus[Appointment::STATUS_CANCELED] ?? 0;
            $noShowRate = $totalAppointments > 0 ? round(($noShowCount / $totalAppointments) * 100, 2) : 0;
            $cancellationRate = $totalAppointments > 0 ? round(($canceledCount / $totalAppointments) * 100, 2) : 0;

            // Promedio diario
            $daysDiff = max($startDate->diffInDays($endDate), 1);
            $avgPerDay = round($totalAppointments / $daysDiff, 2);

            // Día más ocupado de la semana (0=Domingo ... 6=Sábado)
            $busiestDay = (clone $baseQuery)
                ->select(
                    DB::raw('DAYOFWEEK(start) as dia_semana'),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy('dia_semana')
                ->orderByDesc('total')
                ->first();

            $dayNames = [1 => 'Domingo', 2 => 'Lunes', 3 => 'Martes', 4 => 'Miércoles', 5 => 'Jueves', 6 => 'Viernes', 7 => 'Sábado'];
            $busiestDayName = $busiestDay ? ($dayNames[$busiestDay->dia_semana] ?? 'Desconocido') : 'N/A';

            // Hora más ocupada
            $busiestHour = (clone $baseQuery)
                ->select(
                    DB::raw('HOUR(start) as hora'),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy('hora')
                ->orderByDesc('total')
                ->first();

            $busiestHourFormatted = $busiestHour
                ? sprintf('%02d:00 - %02d:59', $busiestHour->hora, $busiestHour->hora)
                : 'N/A';

            // Distribución por día de la semana
            $byDayOfWeek = (clone $baseQuery)
                ->select(
                    DB::raw('DAYOFWEEK(start) as dia_semana'),
                    DB::raw('COUNT(*) as total')
                )
                ->groupBy('dia_semana')
                ->orderBy('dia_semana')
                ->get()
                ->map(fn ($row) => [
                    'dia' => $dayNames[$row->dia_semana] ?? 'Desconocido',
                    'total' => $row->total,
                ])
                ->toArray();

            $result = [
                'rango' => [
                    'inicio' => $startDate->toDateString(),
                    'fin' => $endDate->toDateString(),
                ],
                'total_citas' => $totalAppointments,
                'por_status' => $byStatus,
                'tasa_no_show_porcentaje' => $noShowRate,
                'tasa_cancelacion_porcentaje' => $cancellationRate,
                'promedio_diario' => $avgPerDay,
                'dia_mas_ocupado' => $busiestDayName,
                'hora_mas_ocupada' => $busiestHourFormatted,
                'distribucion_por_dia' => $byDayOfWeek,
            ];

            $this->audit($request, 'analytics', 'get-appointment-analytics', $input, true, null, $this->elapsed($startTime));

            return Response::json($result);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'analytics', 'get-appointment-analytics', $input, $e, $this->elapsed($startTime), "Error obteniendo analíticas de citas");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
