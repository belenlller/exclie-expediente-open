<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Receipt;
use App\Models\ReceiptItem;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class ReportsController extends Controller
{
    /**
     * Mostrar dashboard de reportes financieros
     */
    public function index(Request $request)
    {
        $userId = auth()->id();
        $now = orgNow();

        // KPI 1: Ingresos Totales (histórico)
        $incomeTotal = Receipt::where('user_id', $userId)
            ->sum('total_amount');

        // KPI 2: Ingresos del Mes Actual (timezone-aware)
        $incomeMonth = Receipt::where('user_id', $userId)
            ->whereBetween('issued_at', [
                $now->copy()->startOfMonth()->utc(),
                $now->copy()->endOfMonth()->utc(),
            ])
            ->sum('total_amount');

        // KPI 3: Recibos Generados este Mes (timezone-aware)
        $receiptsCount = Receipt::where('user_id', $userId)
            ->whereBetween('issued_at', [
                $now->copy()->startOfMonth()->utc(),
                $now->copy()->endOfMonth()->utc(),
            ])
            ->count();

        // Gráfica: Ingresos por Mes (últimos 6 meses, timezone-aware)
        $tzOffset = $now->format('P');
        $monthlyIncome = Receipt::where('user_id', $userId)
            ->where('issued_at', '>=', $now->copy()->subMonths(6)->startOfMonth()->utc())
            ->select(
                DB::raw("DATE_FORMAT(CONVERT_TZ(issued_at, '+00:00', '{$tzOffset}'), '%Y-%m') as month"),
                DB::raw('SUM(total_amount) as total')
            )
            ->groupBy('month')
            ->orderBy('month')
            ->get();

        // Formatear datos para la gráfica
        $monthlyChart = [
            'labels' => [],
            'data' => [],
        ];

        foreach ($monthlyIncome as $item) {
            $date = \Carbon\Carbon::createFromFormat('Y-m', $item->month);
            // isoFormat y no format(): format('M') nunca se traduce, da "Aug 2026".
            $monthlyChart['labels'][] = $date->locale('es')->isoFormat('MMM YYYY');
            $monthlyChart['data'][] = (float) $item->total;
        }

        // Top 5 Servicios Más Vendidos
        $topServices = ReceiptItem::query()
            ->join('receipts', 'receipt_items.receipt_id', '=', 'receipts.id')
            ->where('receipts.user_id', $userId)
            ->select(
                'receipt_items.description',
                DB::raw('SUM(receipt_items.quantity) as total_quantity'),
                DB::raw('SUM(receipt_items.subtotal) as total_revenue')
            )
            ->groupBy('receipt_items.description')
            ->orderByDesc('total_quantity')
            ->limit(5)
            ->get()
            ->map(function ($item) {
                return [
                    'description' => $item->description,
                    'quantity' => $item->total_quantity,
                    'revenue' => $item->total_revenue,
                ];
            });

        // Recibos Recientes (últimos 10)
        $recentReceipts = Receipt::where('user_id', $userId)
            ->with('patient:id,first_name,paternal_last_name,maternal_last_name')
            ->orderBy('issued_at', 'desc')
            ->limit(10)
            ->get()
            ->map(function ($receipt) {
                return [
                    'id' => $receipt->id,
                    'folio' => $receipt->folio,
                    'patient_name' => $receipt->patient->first_name.' '.
                                     $receipt->patient->paternal_last_name,
                    'issued_at' => $receipt->issued_at->timezone(orgTimezone())->format('d/m/Y'),
                    'total_amount' => $receipt->total_amount,
                ];
            });

        return Inertia::render('Admin/Reports/Index', [
            'stats' => [
                'income_total' => $incomeTotal,
                'income_month' => $incomeMonth,
                'receipts_count' => $receiptsCount,
            ],
            'monthly_chart' => $monthlyChart,
            'top_services' => $topServices,
            'recent_receipts' => $recentReceipts,
        ]);
    }

    /**
     * Corte de caja del día: recibos emitidos (por forma de pago) vs
     * consultas realizadas, para detectar consultas sin cobrar.
     */
    public function cashCut(Request $request)
    {
        $userId = auth()->id();
        $tz = orgTimezone();

        try {
            $day = \Carbon\Carbon::createFromFormat('Y-m-d', (string) $request->input('date'), $tz)->startOfDay();
        } catch (\Throwable) {
            $day = orgToday();
        }
        $date = $day->format('Y-m-d');
        $nextDate = $day->copy()->addDay()->format('Y-m-d');

        // Recibos del día. issued_at es fecha de calendario (00:00 UTC desde el
        // formulario), por eso se compara plano, sin conversión de timezone.
        $receipts = Receipt::where('user_id', $userId)
            ->where('issued_at', '>=', $date.' 00:00:00')
            ->where('issued_at', '<', $nextDate.' 00:00:00')
            ->with('patient:id,first_name,paternal_last_name,maternal_last_name')
            ->orderBy('folio')
            ->get();

        $byMethod = $receipts->groupBy('payment_method')
            ->map(fn ($group, $method) => [
                'method' => $method,
                'count' => $group->count(),
                'total' => (float) $group->sum('total_amount'),
            ])
            ->values();

        // Consultas del día en horario de la organización (created_at sí es timestamp real UTC).
        $consultations = \App\Models\Consultation::query()
            ->where('created_by_user_id', $userId)
            ->whereBetween('created_at', [$day->copy()->utc(), $day->copy()->addDay()->utc()])
            ->with([
                'patient:id,first_name,paternal_last_name,maternal_last_name',
                'service:id,name',
                'receipt:id,consultation_id,folio,total_amount',
            ])
            ->orderBy('created_at')
            ->get()
            ->map(fn ($c) => [
                'id' => $c->id,
                'time' => $c->created_at->timezone($tz)->format('H:i'),
                'patient_name' => trim(($c->patient->first_name ?? '').' '.($c->patient->paternal_last_name ?? '')),
                'service' => $c->service?->name,
                'charge' => (float) ($c->consult_charge ?? 0),
                'receipt_folio' => $c->receipt?->folio,
                'receipt_id' => $c->receipt?->id,
            ]);

        $uncollected = $consultations->filter(fn ($c) => $c['receipt_folio'] === null && $c['charge'] > 0)->values();

        return Inertia::render('Admin/Reports/CashCut', [
            'date' => $date,
            'summary' => [
                'total_collected' => (float) $receipts->sum('total_amount'),
                'receipts_count' => $receipts->count(),
                'consultations_count' => $consultations->count(),
                'uncollected_total' => (float) $uncollected->sum('charge'),
                'uncollected_count' => $uncollected->count(),
            ],
            'by_method' => $byMethod,
            'receipts' => $receipts->map(fn ($r) => [
                'id' => $r->id,
                'folio' => $r->folio,
                'patient_name' => trim(($r->patient->first_name ?? '').' '.($r->patient->paternal_last_name ?? '')),
                'payment_method' => $r->payment_method,
                'total_amount' => (float) $r->total_amount,
            ])->values(),
            'consultations' => $consultations,
        ]);
    }
}
