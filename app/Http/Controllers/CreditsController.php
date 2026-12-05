<?php

namespace App\Http\Controllers;

use App\Domain\Billing\Actions\CreateRechargePaymentIntentAction;
use App\Domain\Billing\Services\AiCreditService;
use App\Models\AiRechargePackage;
use App\Models\AiWalletTransaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;
use Stripe\Stripe;

class CreditsController extends Controller
{
    public function __construct(private readonly AiCreditService $credits)
    {
        Stripe::setApiKey(config('services.stripe.secret'));
    }

    public function recharge(): Response
    {
        $user = Auth::user();
        $wallet = $this->credits->ensureWalletExists($user);

        $packages = AiRechargePackage::active()->get(['id', 'slug', 'name', 'description', 'credits', 'price_mxn', 'discount_percent']);

        $recentTransactions = AiWalletTransaction::where('ai_wallet_id', $wallet->id)
            ->whereIn('type', ['recharge', 'bonus', 'adjustment'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get(['id', 'type', 'amount', 'balance_after', 'description', 'created_at']);

        return Inertia::render('V2/AiCredits/Recharge', [
            'wallet' => [
                'balance' => (float) $wallet->balance,
                'grace_limit' => (float) $wallet->grace_limit,
            ],
            'packages' => $packages,
            'recentTransactions' => $recentTransactions,
            'stripeKey' => config('services.stripe.key'),
        ]);
    }

    public function createPaymentIntent(AiRechargePackage $package, CreateRechargePaymentIntentAction $action): JsonResponse
    {
        $result = $action->execute(Auth::user(), $package);

        return response()->json(['success' => true, ...$result]);
    }
}
