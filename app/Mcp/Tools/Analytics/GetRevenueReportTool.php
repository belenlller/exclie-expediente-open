<?php

namespace App\Mcp\Tools\Analytics;

use App\Mcp\Concerns\AuditsToolUsage;
use App\Models\Receipt;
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

#[Name('get-revenue-report')]
#[Title('Get Revenue Report')]
#[Description('Reporte de ingresos basado en recibos. Agrupa por mes y muestra totales, promedios y método de pago. Filtrado por rango de fechas del usuario autenticado.')]
#[IsReadOnly]
class GetRevenueReportTool extends Tool
{
    use AuditsToolUsage;

    public function schema(JsonSchema $schema): array
    {
        return [
            'start_date' => $schema->string('Fecha de inicio en formato Y-m-d (opcional, default: 12 meses atrás)'),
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
                $this->audit($request, 'analytics', 'get-revenue-report', $input, false, 'Usuario no autenticado', $this->elapsed($startTime));

                return Response::error('Usuario no autenticado.');
            }

            $startDate = $input['start_date'] ? Carbon::parse($input['start_date'])->startOfDay() : Carbon::now()->subYear()->startOfDay();
            $endDate = $input['end_date'] ? Carbon::parse($input['end_date'])->endOfDay() : Carbon::now()->endOfDay();

            // Ingresos agrupados por mes
            $byMonth = Receipt::query()
                ->where('user_id', $user->id)
                ->whereBetween('issued_at', [$startDate, $endDate])
                ->select(
                    DB::raw("DATE_FORMAT(issued_at, '%Y-%m') as mes"),
                    DB::raw('COUNT(*) as total_recibos'),
                    DB::raw('SUM(total_amount) as ingreso_total'),
                    DB::raw('AVG(total_amount) as ingreso_promedio'),
                    DB::raw('MIN(total_amount) as ingreso_minimo'),
                    DB::raw('MAX(total_amount) as ingreso_maximo')
                )
                ->groupBy('mes')
                ->orderBy('mes')
                ->get()
                ->map(fn ($row) => [
                    'mes' => $row->mes,
                    'total_recibos' => $row->total_recibos,
                    'ingreso_total' => round((float) $row->ingreso_total, 2),
                    'ingreso_promedio' => round((float) $row->ingreso_promedio, 2),
                    'ingreso_minimo' => round((float) $row->ingreso_minimo, 2),
                    'ingreso_maximo' => round((float) $row->ingreso_maximo, 2),
                ])
                ->toArray();

            // Ingresos por método de pago
            $byPaymentMethod = Receipt::query()
                ->where('user_id', $user->id)
                ->whereBetween('issued_at', [$startDate, $endDate])
                ->select(
                    DB::raw("COALESCE(payment_method, 'sin_especificar') as metodo_pago"),
                    DB::raw('COUNT(*) as total_recibos'),
                    DB::raw('SUM(total_amount) as ingreso_total')
                )
                ->groupBy('metodo_pago')
                ->orderByDesc('ingreso_total')
                ->get()
                ->map(fn ($row) => [
                    'metodo_pago' => $row->metodo_pago,
                    'total_recibos' => $row->total_recibos,
                    'ingreso_total' => round((float) $row->ingreso_total, 2),
                ])
                ->toArray();

            // Totales generales
            $totals = Receipt::query()
                ->where('user_id', $user->id)
                ->whereBetween('issued_at', [$startDate, $endDate])
                ->select(
                    DB::raw('COUNT(*) as total_recibos'),
                    DB::raw('COALESCE(SUM(total_amount), 0) as ingreso_total'),
                    DB::raw('COALESCE(AVG(total_amount), 0) as ingreso_promedio')
                )
                ->first();

            $result = [
                'rango' => [
                    'inicio' => $startDate->toDateString(),
                    'fin' => $endDate->toDateString(),
                ],
                'resumen' => [
                    'total_recibos' => $totals->total_recibos,
                    'ingreso_total' => round((float) $totals->ingreso_total, 2),
                    'ingreso_promedio_por_recibo' => round((float) $totals->ingreso_promedio, 2),
                ],
                'por_mes' => $byMonth,
                'por_metodo_pago' => $byPaymentMethod,
            ];

            $this->audit($request, 'analytics', 'get-revenue-report', $input, true, null, $this->elapsed($startTime));

            return Response::json($result);
        } catch (\Throwable $e) {
            return $this->toolFailure($request, 'analytics', 'get-revenue-report', $input, $e, $this->elapsed($startTime), "Error obteniendo reporte de ingresos");
        }
    }

    private function elapsed(float $startTime): int
    {
        return (int) ((microtime(true) - $startTime) * 1000);
    }
}
