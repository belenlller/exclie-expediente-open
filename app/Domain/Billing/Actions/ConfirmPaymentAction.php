<?php

namespace App\Domain\Billing\Actions;

use App\Models\Payment;
use Illuminate\Support\Facades\Log;
use Stripe\PaymentIntent;

final class ConfirmPaymentAction
{
    public function execute(string $paymentIntentId): Payment
    {
        $paymentIntent = PaymentIntent::retrieve($paymentIntentId);

        abort_unless($paymentIntent->status === 'succeeded', 400, 'El pago no fue exitoso');

        $payment = Payment::where('stripe_payment_intent_id', $paymentIntent->id)->first();
        abort_unless($payment, 404, 'Registro de pago no encontrado');

        $payment->update([
            'status' => 'paid',
            'stripe_charge_id' => $paymentIntent->charges->data[0]->id ?? null,
            'paid_at' => now(),
            'payment_method' => $this->detectPaymentMethod($paymentIntent),
        ]);

        if ($payment->consultation) {
            $payment->consultation->update(['payment_status' => 'paid']);
        }

        Log::info('Pago confirmado exitosamente', [
            'payment_id' => $payment->id,
            'stripe_payment_intent_id' => $paymentIntent->id,
        ]);

        return $payment;
    }

    private function detectPaymentMethod($paymentIntent): ?string
    {
        if (empty($paymentIntent->charges->data)) {
            return null;
        }

        $charge = $paymentIntent->charges->data[0];
        $paymentMethodDetails = $charge->payment_method_details ?? null;

        if (! $paymentMethodDetails) {
            return null;
        }

        return match ($paymentMethodDetails->type ?? null) {
            'card' => 'card',
            'google_pay' => 'google_pay',
            'apple_pay' => 'card',
            default => 'other',
        };
    }
}
