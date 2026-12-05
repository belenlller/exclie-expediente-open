<?php

declare(strict_types=1);

namespace App\Http\Controllers\V2;

use App\Domain\Billing\Services\AiCreditService;
use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Models\AiRecharge;
use App\Models\AiUsageLog;
use App\Models\AiWallet;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

final class AiCreditsAdminController extends Controller
{
    /**
     * Dashboard global de créditos IA (últimos 30 días).
     */
    public function dashboard(): Response
    {
        $since = now()->subDays(30);

        // Total costo USD de uso exitoso
        $totalCostUsd = AiUsageLog::where('is_error', false)
            ->where('created_at', '>=', $since)
            ->sum('cost_usd');

        // Total créditos consumidos
        $totalCredits = AiUsageLog::where('is_error', false)
            ->where('created_at', '>=', $since)
            ->sum('credits_total');

        // Total peticiones y errores
        $totalRequests = AiUsageLog::where('created_at', '>=', $since)->count();
        $errorRequests = AiUsageLog::where('created_at', '>=', $since)
            ->where('is_error', true)
            ->count();

        // Usuarios activos (con uso en últimos 30 días)
        $activeUsers = AiUsageLog::where('created_at', '>=', $since)
            ->distinct('user_id')
            ->count('user_id');

        // Saldo total en todos los wallets
        $totalWalletBalance = AiWallet::sum('balance');

        // Uso diario para gráfica (últimos 30 días)
        $dailyUsage = AiUsageLog::where('created_at', '>=', $since)
            ->selectRaw("DATE(created_at) as fecha, SUM(credits_total) as creditos, COUNT(*) as peticiones, SUM(total_tokens) as tokens, SUM(cost_usd) as costo_usd")
            ->groupBy('fecha')
            ->orderBy('fecha')
            ->get();

        // Uso por feature
        $usageByFeature = AiUsageLog::where('created_at', '>=', $since)
            ->where('is_error', false)
            ->selectRaw("feature, COUNT(*) as peticiones, SUM(credits_total) as creditos, SUM(cost_usd) as costo_usd")
            ->groupBy('feature')
            ->orderByDesc('creditos')
            ->get()
            ->map(fn ($row) => [
                'feature' => $row->feature,
                'label' => self::featureLabel($row->feature),
                'peticiones' => $row->peticiones,
                'creditos' => $row->creditos,
                'costo_usd' => $row->costo_usd,
            ]);

        // Uso por modelo
        $usageByModel = AiUsageLog::where('created_at', '>=', $since)
            ->where('is_error', false)
            ->selectRaw("ai_model_id, COUNT(*) as peticiones, SUM(credits_total) as creditos, SUM(cost_usd) as costo_usd, SUM(total_tokens) as tokens")
            ->groupBy('ai_model_id')
            ->orderByDesc('creditos')
            ->get()
            ->map(function ($row) {
                $model = AiModel::find($row->ai_model_id);

                return [
                    'model_name' => $model?->display_name ?? 'Desconocido',
                    'provider' => $model?->provider?->name ?? "\u{2014}",
                    'peticiones' => $row->peticiones,
                    'creditos' => $row->creditos,
                    'costo_usd' => $row->costo_usd,
                    'tokens' => $row->tokens,
                ];
            });

        // Top 10 usuarios por consumo
        $topUsers = AiUsageLog::where('created_at', '>=', $since)
            ->where('is_error', false)
            ->selectRaw("user_id, COUNT(*) as peticiones, SUM(credits_total) as creditos, SUM(cost_usd) as costo_usd")
            ->groupBy('user_id')
            ->orderByDesc('creditos')
            ->limit(10)
            ->get()
            ->map(function ($row) {
                $user = User::find($row->user_id);
                $wallet = AiWallet::where('user_id', $row->user_id)->first();

                return [
                    'user_id' => $row->user_id,
                    'name' => $user?->name ?? 'Desconocido',
                    'email' => $user?->email ?? "\u{2014}",
                    'peticiones' => $row->peticiones,
                    'creditos' => $row->creditos,
                    'costo_usd' => $row->costo_usd,
                    'balance' => $wallet?->balance ?? 0,
                ];
            });

        // Recargas recientes
        $recentRecharges = AiRecharge::with('user')
            ->latest()
            ->limit(10)
            ->get()
            ->map(fn ($r) => [
                'id' => $r->id,
                'user_name' => $r->user?->name ?? "\u{2014}",
                'credits' => $r->credits,
                'amount_usd' => $r->amount_usd,
                'payment_method' => $r->payment_method,
                'status' => $r->status,
                'created_at' => $r->created_at->toDateTimeString(),
                'created_at_human' => $r->created_at->diffForHumans(),
            ]);

        return Inertia::render('V2/Admin/AiCredits/Dashboard', [
            'stats' => [
                'total_cost_usd' => round((float) $totalCostUsd, 4),
                'total_credits' => round((float) $totalCredits, 2),
                'total_requests' => $totalRequests,
                'error_requests' => $errorRequests,
                'error_rate' => $totalRequests > 0 ? round(($errorRequests / $totalRequests) * 100, 1) : 0,
                'active_users' => $activeUsers,
                'total_wallet_balance' => round((float) $totalWalletBalance, 2),
            ],
            'dailyUsage' => $dailyUsage,
            'usageByFeature' => $usageByFeature,
            'usageByModel' => $usageByModel,
            'topUsers' => $topUsers,
            'recentRecharges' => $recentRecharges,
        ]);
    }

    /**
     * Lista de wallets de usuarios con uso reciente.
     */
    public function users(): Response
    {
        $users = AiWallet::with('user')
            ->orderByDesc('balance')
            ->get()
            ->map(function ($wallet) {
                $since = now()->subDays(30);
                $usage = AiUsageLog::where('user_id', $wallet->user_id)
                    ->where('created_at', '>=', $since)
                    ->where('is_error', false)
                    ->selectRaw("COUNT(*) as peticiones, SUM(credits_total) as creditos, SUM(cost_usd) as costo_usd")
                    ->first();

                return [
                    'user_id' => $wallet->user_id,
                    'name' => $wallet->user?->name ?? "\u{2014}",
                    'email' => $wallet->user?->email ?? "\u{2014}",
                    'balance' => $wallet->balance,
                    'grace_limit' => $wallet->grace_limit,
                    'peticiones_30d' => $usage?->peticiones ?? 0,
                    'creditos_30d' => $usage?->creditos ?? 0,
                    'costo_usd_30d' => $usage?->costo_usd ?? 0,
                    'created_at' => $wallet->created_at->toDateTimeString(),
                ];
            });

        return Inertia::render('V2/Admin/AiCredits/Users', [
            'users' => $users,
        ]);
    }

    /**
     * Catálogo de modelos IA con precios y estado.
     */
    public function models(): Response
    {
        $models = AiModel::with('provider')->get()->map(fn ($m) => [
            'id' => $m->id,
            'slug' => $m->slug,
            'display_name' => $m->display_name,
            'model_string' => $m->model_string,
            'provider_name' => $m->provider?->name ?? "\u{2014}",
            'provider_input_price' => $m->provider_input_price,
            'provider_output_price' => $m->provider_output_price,
            'credits_per_1k_input' => $m->credits_per_1k_input,
            'credits_per_1k_output' => $m->credits_per_1k_output,
            'is_active' => $m->is_active,
            'usage_count' => AiUsageLog::where('ai_model_id', $m->id)->count(),
        ]);

        return Inertia::render('V2/Admin/AiCredits/Models', [
            'models' => $models,
        ]);
    }

    /**
     * Análisis de rentabilidad: costo vs créditos por modelo y feature.
     */
    public function profitability(): Response
    {
        $since = now()->subDays(30);

        // Rentabilidad por modelo
        $perModel = AiUsageLog::where('created_at', '>=', $since)
            ->where('is_error', false)
            ->selectRaw("ai_model_id, COUNT(*) as peticiones, SUM(credits_total) as creditos, SUM(cost_usd) as costo_usd, SUM(total_tokens) as tokens, SUM(input_tokens) as input_tokens, SUM(output_tokens) as output_tokens")
            ->groupBy('ai_model_id')
            ->get()
            ->map(function ($row) {
                $model = AiModel::with('provider')->find($row->ai_model_id);

                return [
                    'model_name' => $model?->display_name ?? 'Desconocido',
                    'provider' => $model?->provider?->name ?? "\u{2014}",
                    'peticiones' => $row->peticiones,
                    'creditos' => round((float) $row->creditos, 2),
                    'costo_usd' => round((float) $row->costo_usd, 4),
                    'tokens' => $row->tokens,
                    'input_tokens' => $row->input_tokens,
                    'output_tokens' => $row->output_tokens,
                    'costo_por_peticion' => $row->peticiones > 0 ? round($row->costo_usd / $row->peticiones, 4) : 0,
                    'creditos_por_peticion' => $row->peticiones > 0 ? round($row->creditos / $row->peticiones, 2) : 0,
                ];
            });

        // Rentabilidad por feature
        $perFeature = AiUsageLog::where('created_at', '>=', $since)
            ->where('is_error', false)
            ->selectRaw("feature, COUNT(*) as peticiones, SUM(credits_total) as creditos, SUM(cost_usd) as costo_usd")
            ->groupBy('feature')
            ->orderByDesc('costo_usd')
            ->get()
            ->map(fn ($row) => [
                'feature' => $row->feature,
                'label' => self::featureLabel($row->feature),
                'peticiones' => $row->peticiones,
                'creditos' => round((float) $row->creditos, 2),
                'costo_usd' => round((float) $row->costo_usd, 4),
                'margen_creditos' => $row->costo_usd > 0 ? round($row->creditos / ($row->costo_usd * 100), 2) : 0,
            ]);

        // Tendencia mensual (últimos 6 meses)
        $monthlyTrend = AiUsageLog::where('created_at', '>=', now()->subMonths(6))
            ->where('is_error', false)
            ->selectRaw("DATE_FORMAT(created_at, '%Y-%m') as mes, COUNT(*) as peticiones, SUM(credits_total) as creditos, SUM(cost_usd) as costo_usd")
            ->groupBy('mes')
            ->orderBy('mes')
            ->get();

        return Inertia::render('V2/Admin/AiCredits/Profitability', [
            'perModel' => $perModel,
            'perFeature' => $perFeature,
            'monthlyTrend' => $monthlyTrend,
        ]);
    }

    /**
     * Recarga manual de créditos a un usuario.
     */
    public function rechargeUser(Request $request): RedirectResponse
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'credits' => 'required|numeric|min:1|max:1000000',
            'description' => 'nullable|string|max:500',
        ]);

        $user = User::findOrFail($request->user_id);
        $service = app(AiCreditService::class);

        $recharge = AiRecharge::create([
            'user_id' => $user->id,
            'credits' => $request->credits,
            'amount_usd' => 0,
            'payment_method' => 'admin_manual',
            'payment_reference' => 'Admin: ' . $request->user()->name,
            'status' => 'completed',
        ]);

        $service->recharge($user, $request->credits, $recharge);

        return back()->with('success', "Se recargaron {$request->credits} créditos a {$user->name}");
    }

    /**
     * Ajuste manual de créditos (positivo o negativo).
     */
    public function adjustCredits(Request $request): RedirectResponse
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'credits' => 'required|numeric|min:-1000000|max:1000000',
            'description' => 'required|string|max:500',
        ]);

        $user = User::findOrFail($request->user_id);
        app(AiCreditService::class)->adjust($user, $request->credits, $request->description);

        return back()->with('success', "Ajuste de {$request->credits} créditos aplicado a {$user->name}");
    }

    /**
     * Ajustar grace limit de un usuario.
     */
    public function adjustGrace(Request $request): RedirectResponse
    {
        $request->validate([
            'user_id' => 'required|exists:users,id',
            'grace_limit' => 'required|numeric|max:0',
        ]);

        $user = User::findOrFail($request->user_id);
        app(AiCreditService::class)->adjustGraceLimit($user, $request->grace_limit);

        return back()->with('success', "Grace limit actualizado para {$user->name}");
    }

    /**
     * Actualizar precios/estado de un modelo IA.
     */
    public function updateModel(Request $request, AiModel $aiModel): RedirectResponse
    {
        $request->validate([
            'credits_per_1k_input' => 'required|numeric|min:0',
            'credits_per_1k_output' => 'required|numeric|min:0',
            'is_active' => 'required|boolean',
        ]);

        $aiModel->update($request->only(['credits_per_1k_input', 'credits_per_1k_output', 'is_active']));

        return back()->with('success', "Modelo {$aiModel->display_name} actualizado");
    }

    /**
     * Recarga masiva a todos los usuarios con wallet.
     */
    public function bulkRecharge(Request $request): RedirectResponse
    {
        $request->validate([
            'credits' => 'required|numeric|min:1|max:1000000',
            'description' => 'nullable|string|max:500',
        ]);

        $service = app(AiCreditService::class);
        $wallets = AiWallet::all();
        $count = 0;

        foreach ($wallets as $wallet) {
            $recharge = AiRecharge::create([
                'user_id' => $wallet->user_id,
                'credits' => $request->credits,
                'amount_usd' => 0,
                'payment_method' => 'admin_bulk',
                'payment_reference' => 'Bulk: ' . ($request->description ?? 'Recarga masiva'),
                'status' => 'completed',
            ]);

            $service->recharge($wallet->user, $request->credits, $recharge);
            $count++;
        }

        return back()->with('success', "Se recargaron {$request->credits} créditos a {$count} usuarios");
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
}
