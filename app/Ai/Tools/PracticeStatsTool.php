<?php

declare(strict_types=1);

namespace App\Ai\Tools;

use App\Models\Consultation;
use App\Models\Receipt;
use App\Models\User;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Contracts\Tool;
use Laravel\Ai\Tools\Request;

/**
 * Números del consultorio del médico autenticado (solo lectura):
 * ingresos, recibos por forma de pago y consultas, por rango de fechas.
 */
class PracticeStatsTool implements Tool
{
    public function __construct(private readonly User $user) {}

    public function description(): string
    {
        return 'Consulta los números del consultorio del médico: ingresos cobrados, '
            .'recibos por forma de pago, consultas realizadas y consultas sin cobrar, '
            .'en un rango de fechas. Úsala para preguntas de finanzas o corte de caja.';
    }

    public function schema(JsonSchema $schema): array
    {
        return [
            'date_from' => $schema->string()->description('Fecha inicial Y-m-d (default: hoy)')->required(),
            'date_to' => $schema->string()->description('Fecha final Y-m-d inclusive (default: igual a date_from)'),
        ];
    }

    public function handle(Request $request): string
    {
        $tz = orgTimezone();
        try {
            $from = \Carbon\Carbon::createFromFormat('Y-m-d', (string) $request['date_from'], $tz)->startOfDay();
        } catch (\Throwable) {
            $from = orgToday();
        }
        try {
            $to = $request['date_to']
                ? \Carbon\Carbon::createFromFormat('Y-m-d', (string) $request['date_to'], $tz)->startOfDay()
                : $from->copy();
        } catch (\Throwable) {
            $to = $from->copy();
        }
        $toExclusive = $to->copy()->addDay();

        $receipts = Receipt::where('user_id', $this->user->id)
            ->where('issued_at', '>=', $from->format('Y-m-d').' 00:00:00')
            ->where('issued_at', '<', $toExclusive->format('Y-m-d').' 00:00:00')
            ->get(['payment_method', 'total_amount', 'folio']);

        $consultations = Consultation::where('created_by_user_id', $this->user->id)
            ->whereBetween('created_at', [$from->copy()->utc(), $toExclusive->copy()->utc()])
            ->with('receipt:id,consultation_id')
            ->get(['id', 'consult_charge']);

        $sinCobrar = $consultations->filter(fn ($c) => $c->receipt === null && (float) $c->consult_charge > 0);

        return json_encode([
            'rango' => [$from->format('Y-m-d'), $to->format('Y-m-d')],
            'total_cobrado' => (float) $receipts->sum('total_amount'),
            'recibos' => $receipts->count(),
            'por_forma_de_pago' => $receipts->groupBy('payment_method')
                ->map(fn ($g, $m) => ['forma' => $m, 'recibos' => $g->count(), 'total' => (float) $g->sum('total_amount')])
                ->values(),
            'consultas' => $consultations->count(),
            'consultas_sin_cobrar' => $sinCobrar->count(),
            'monto_por_cobrar' => (float) $sinCobrar->sum('consult_charge'),
        ], JSON_UNESCAPED_UNICODE);
    }
}
