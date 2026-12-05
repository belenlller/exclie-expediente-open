<?php

namespace App\Http\Middleware;

use App\Domain\Billing\Services\AiCreditService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAiBalance
{
    public function __construct(
        private readonly AiCreditService $creditService,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if (! $user) {
            return response()->json([
                'error' => 'No autenticado.',
            ], 401);
        }

        if (! $this->creditService->hasBalance($user)) {
            $wallet = $this->creditService->ensureWalletExists($user);

            $message = isDemoUser($user)
                ? config('demo.exhausted_message')
                : 'Saldo de créditos IA insuficiente. Recarga tu monedero para continuar.';

            return response()->json([
                'error' => $message,
                'message' => $message,
                'demo' => isDemoUser($user),
                'balance' => (float) $wallet->balance,
                'grace_limit' => (float) $wallet->grace_limit,
            ], 402);
        }

        return $next($request);
    }
}
