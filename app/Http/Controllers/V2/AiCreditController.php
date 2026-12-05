<?php

namespace App\Http\Controllers\V2;

use App\Domain\Billing\Services\AiCreditService;
use App\Http\Controllers\Controller;
use App\Models\AiModel;
use App\Models\AiUsageLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AiCreditController extends Controller
{
    public function __construct(
        private readonly AiCreditService $creditService,
    ) {}

    /**
     * Saldo actual del wallet del usuario.
     */
    public function balance(Request $request): JsonResponse
    {
        $wallet = $this->creditService->ensureWalletExists($request->user());

        return response()->json([
            'balance' => (float) $wallet->balance,
            'grace_limit' => (float) $wallet->grace_limit,
            'has_balance' => $wallet->hasBalance(),
        ]);
    }

    /**
     * Historial de uso de IA con paginación.
     */
    public function usage(Request $request): JsonResponse
    {
        $logs = AiUsageLog::where('user_id', $request->user()->id)
            ->with('aiModel:id,slug,display_name')
            ->orderByDesc('created_at')
            ->paginate(50);

        return response()->json($logs);
    }

    /**
     * Catálogo de modelos IA activos con precios.
     */
    public function models(): JsonResponse
    {
        $models = AiModel::active()
            ->with('provider:id,slug,name')
            ->get(['id', 'ai_provider_id', 'slug', 'display_name', 'credits_per_1k_input', 'credits_per_1k_output', 'provider_input_price', 'provider_output_price']);

        return response()->json($models);
    }
}
