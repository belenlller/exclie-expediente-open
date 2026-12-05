<?php

namespace App\Domain\Billing\Actions;

use App\Models\AiRecharge;
use App\Models\AiRechargePackage;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\PaymentIntent;

final class CreateRechargePaymentIntentAction
{
    /**
     * @return array{clientSecret: string, recharge: array{id:int, credits:float, amount_mxn:float, package:string}}
     */
    public function execute(User $user, AiRechargePackage $package): array
    {
        abort_unless($package->is_active, 422, 'Paquete no disponible');

        return DB::transaction(function () use ($user, $package) {
            $recharge = AiRecharge::create([
                'user_id' => $user->id,
                'ai_recharge_package_id' => $package->id,
                'credits' => $package->credits,
                'amount_mxn' => $package->price_mxn,
                'amount_usd' => 0,
                'payment_method' => 'stripe',
                'status' => 'pending',
            ]);

            $paymentIntent = PaymentIntent::create([
                'amount' => (int) ($package->price_mxn * 100),
                'currency' => 'mxn',
                'automatic_payment_methods' => ['enabled' => true],
                'description' => "Recarga {$package->name}: {$package->credits} créditos Exclie",
                'metadata' => [
                    'type' => 'recharge',
                    'recharge_id' => $recharge->id,
                    'user_id' => $user->id,
                    'package_slug' => $package->slug,
                    'credits' => (string) $package->credits,
                ],
            ]);

            $recharge->update(['payment_reference' => $paymentIntent->id]);

            Log::info('Recharge PaymentIntent creado', [
                'recharge_id' => $recharge->id,
                'user_id' => $user->id,
                'package' => $package->slug,
                'credits' => $package->credits,
                'amount_mxn' => $package->price_mxn,
                'payment_intent_id' => $paymentIntent->id,
            ]);

            return [
                'clientSecret' => $paymentIntent->client_secret,
                'recharge' => [
                    'id' => $recharge->id,
                    'credits' => (float) $package->credits,
                    'amount_mxn' => (float) $package->price_mxn,
                    'package' => $package->name,
                ],
            ];
        }, attempts: 3);
    }
}
