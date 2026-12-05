<?php

declare(strict_types=1);

namespace App\Http\Controllers\V2;

use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Models\AiUsageLog;
use App\Models\AiWallet;
use App\Models\AiWalletTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

final class AiCreditsPageController extends Controller
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $wallet = AiWallet::firstOrCreate(
            ['user_id' => $user->id],
            ['balance' => config('services.ai_credits.default_balance', 1000), 'grace_limit' => config('services.ai_credits.default_grace_limit', -500)]
        );

        // --- Saldo y estado ---
        $balanceData = [
            'balance' => round((float) $wallet->balance, 2),
            'grace_limit' => round((float) $wallet->grace_limit, 2),
            'is_low' => $wallet->balance < 500,
            'is_critical' => $wallet->balance < 100,
            'is_negative' => $wallet->balance < 0,
        ];

        // --- Consumo de los últimos 30 días, agrupado por día ---
        $dailyUsage = AiUsageLog::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->where('is_error', false)
            ->select(
                DB::raw('DATE(created_at) as fecha'),
                DB::raw('SUM(credits_total) as creditos'),
                DB::raw('SUM(total_tokens) as tokens'),
                DB::raw('COUNT(*) as peticiones'),
            )
            ->groupBy('fecha')
            ->orderBy('fecha', 'asc')
            ->get()
            ->map(fn ($row) => [
                'fecha' => $row->fecha,
                'creditos' => round((float) $row->creditos, 2),
                'tokens' => (int) $row->tokens,
                'peticiones' => (int) $row->peticiones,
            ]);

        // --- Consumo por feature (últimos 30 días) ---
        $usageByFeature = AiUsageLog::where('user_id', $user->id)
            ->where('created_at', '>=', now()->subDays(30))
            ->where('is_error', false)
            ->select(
                'feature',
                DB::raw('SUM(credits_total) as creditos'),
                DB::raw('COUNT(*) as peticiones'),
            )
            ->groupBy('feature')
            ->orderByDesc('creditos')
            ->get()
            ->map(fn ($row) => [
                'feature' => $row->feature,
                'label' => self::featureLabel($row->feature),
                'creditos' => round((float) $row->creditos, 2),
                'peticiones' => (int) $row->peticiones,
            ]);

        // --- Consumo por modelo (últimos 30 días) ---
        $usageByModel = AiUsageLog::where('ai_usage_logs.user_id', $user->id)
            ->where('ai_usage_logs.created_at', '>=', now()->subDays(30))
            ->where('ai_usage_logs.is_error', false)
            ->join('ai_models', 'ai_models.id', '=', 'ai_usage_logs.ai_model_id')
            ->select(
                'ai_models.display_name as modelo',
                DB::raw('SUM(ai_usage_logs.credits_total) as creditos'),
                DB::raw('SUM(ai_usage_logs.total_tokens) as tokens'),
                DB::raw('COUNT(*) as peticiones'),
            )
            ->groupBy('ai_models.id', 'ai_models.display_name')
            ->orderByDesc('creditos')
            ->get()
            ->map(fn ($row) => [
                'modelo' => $row->modelo,
                'creditos' => round((float) $row->creditos, 2),
                'tokens' => (int) $row->tokens,
                'peticiones' => (int) $row->peticiones,
            ]);

        // --- Historial de movimientos (últimas 50 transacciones) ---
        $transactions = AiWalletTransaction::where('ai_wallet_id', $wallet->id)
            ->latest()
            ->limit(50)
            ->get()
            ->map(fn ($t) => [
                'id' => $t->id,
                'type' => $t->type,
                'type_label' => self::transactionTypeLabel($t->type),
                'amount' => round((float) $t->amount, 2),
                'balance_after' => round((float) $t->balance_after, 2),
                'description' => $t->description,
                'created_at' => $t->created_at->format('Y-m-d H:i'),
                'created_at_human' => $t->created_at->diffForHumans(),
            ]);

        // --- Historial de uso detallado (últimas 100 peticiones) ---
        $recentUsage = AiUsageLog::where('user_id', $user->id)
            ->with('aiModel:id,display_name')
            ->latest()
            ->limit(100)
            ->get()
            ->map(fn ($log) => [
                'id' => $log->id,
                'feature' => $log->feature,
                'feature_label' => self::featureLabel($log->feature),
                'modelo' => $log->aiModel?->display_name ?? 'Desconocido',
                'input_tokens' => $log->input_tokens,
                'output_tokens' => $log->output_tokens,
                'total_tokens' => $log->total_tokens,
                'credits_total' => round((float) $log->credits_total, 2),
                'response_ms' => $log->response_ms,
                'is_error' => $log->is_error,
                'created_at' => $log->created_at->format('Y-m-d H:i'),
                'created_at_human' => $log->created_at->diffForHumans(),
            ]);

        // --- Resumen del período ---
        $periodSummary = [
            'total_creditos' => $dailyUsage->sum('creditos'),
            'total_tokens' => $dailyUsage->sum('tokens'),
            'total_peticiones' => $dailyUsage->sum('peticiones'),
            'promedio_diario' => $dailyUsage->count() > 0
                ? round($dailyUsage->sum('creditos') / $dailyUsage->count(), 2)
                : 0,
            'dias_restantes_estimados' => $dailyUsage->count() > 0 && $dailyUsage->avg('creditos') > 0
                ? (int) floor(max(0, $wallet->balance) / $dailyUsage->avg('creditos'))
                : null,
        ];

        // --- Modelos disponibles con precios ---
        $availableModels = AiModel::where('is_active', true)
            ->with('provider:id,name')
            ->get()
            ->map(fn ($m) => [
                'slug' => $m->slug,
                'name' => $m->display_name,
                'provider' => $m->provider?->name,
                'credits_per_1k_input' => round((float) $m->credits_per_1k_input, 4),
                'credits_per_1k_output' => round((float) $m->credits_per_1k_output, 4),
            ]);

        return Inertia::render('V2/AiCredits/Index', [
            'isDemo' => isDemoUser($user),
            'balance' => $balanceData,
            'dailyUsage' => $dailyUsage,
            'usageByFeature' => $usageByFeature,
            'usageByModel' => $usageByModel,
            'transactions' => $transactions,
            'recentUsage' => $recentUsage,
            'periodSummary' => $periodSummary,
            'availableModels' => $availableModels,
        ]);
    }

    /**
     * API endpoint para el saldo del menú del usuario y su marca en el avatar.
     *
     * `has_wallet` dice si el usuario tiene monedero de IA (28-nov-2026): sin monedero la respuesta sigue marcando
     * is_critical como antes, pero la marca del avatar solo sale con monedero; si no, la verían siempre quienes nunca
     * han usado créditos (la gran mayoría).
     */
    public function balanceQuick(Request $request): JsonResponse
    {
        $wallet = AiWallet::where('user_id', $request->user()->id)->first();

        if (! $wallet) {
            return response()->json([
                'balance' => 0,
                'is_low' => true,
                'is_critical' => true,
                'is_negative' => false,
                'has_wallet' => false,
            ]);
        }

        return response()->json([
            'balance' => round((float) $wallet->balance, 2),
            'is_low' => $wallet->balance < 500,
            'is_critical' => $wallet->balance < 100,
            'is_negative' => $wallet->balance < 0,
            'has_wallet' => true,
        ]);
    }

    private static function featureLabel(string $feature): string
    {
        return match ($feature) {
            'chat_medico' => 'Asistente Virtual',
            'diagnostico_ia', 'diagnostico' => 'Diagnóstico IA',
            'drug_interaction' => 'Interacciones',
            'resumen_clinico' => 'Resumen Clínico',
            'lab_summary' => 'Resumen de Laboratorio',
            'transcripcion' => 'Transcripción',
            'dictado_voz' => 'Dictado por Voz',
            'interpretacion_imagen' => 'Imagen Médica',
            'soap_generator' => 'Generador SOAP',
            'traduccion' => 'Traducción',
            'nutricion_ia' => 'Nutrición IA',
            'imagen_generacion' => 'Generación de Imagen',
            'explicacion_paciente' => 'Explicación Paciente',
            'reporte_generador' => 'Reportes',
            default => ucfirst(str_replace('_', ' ', $feature)),
        };
    }

    private static function transactionTypeLabel(string $type): string
    {
        return match ($type) {
            'recharge' => 'Recarga',
            'usage' => 'Consumo',
            'refund' => 'Reembolso',
            'adjustment' => 'Ajuste',
            'bonus' => 'Bonificación',
            default => ucfirst($type),
        };
    }
}
