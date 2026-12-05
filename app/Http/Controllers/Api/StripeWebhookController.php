<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Domain\Billing\Actions\GenerateRechargeReceiptAction;
use App\Domain\Billing\Services\AiCreditService;
use App\Http\Controllers\Controller;
use App\Models\AiRecharge;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;

class StripeWebhookController extends Controller
{
    public function handle(Request $request): JsonResponse
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');
        $secret = config('services.stripe.webhook_secret');

        try {
            $event = Webhook::constructEvent($payload, $sigHeader, $secret);
        } catch (SignatureVerificationException $e) {
            Log::error('Stripe webhook signature verification failed', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Invalid signature'], 400);
        } catch (\Exception $e) {
            Log::error('Stripe webhook error', ['error' => $e->getMessage()]);

            return response()->json(['error' => 'Invalid payload'], 400);
        }

        Log::info('Stripe webhook received', ['type' => $event->type, 'id' => $event->id]);

        switch ($event->type) {
            case 'payment_intent.succeeded':
                $this->handlePaymentIntentSucceeded($event->data->object);
                break;

            case 'payment_intent.payment_failed':
                $this->handlePaymentIntentFailed($event->data->object);
                break;

            case 'payment_intent.created':
                Log::info('Payment intent created', ['payment_intent_id' => $event->data->object->id]);
                break;

            default:
                Log::info('Unhandled Stripe webhook event', ['type' => $event->type]);
        }

        return response()->json(['status' => 'success']);
    }

    private function handlePaymentIntentSucceeded($paymentIntent): void
    {
        Log::info('Payment intent succeeded', [
            'payment_intent_id' => $paymentIntent->id,
            'amount' => $paymentIntent->amount,
            'currency' => $paymentIntent->currency,
        ]);

        $type = $paymentIntent->metadata->type ?? null;

        if ($type === 'recharge') {
            $this->handleRechargeSucceeded($paymentIntent);

            return;
        }

        $this->handleConsultationPaymentSucceeded($paymentIntent);
    }

    private function handleRechargeSucceeded($paymentIntent): void
    {
        $rechargeId = (int) ($paymentIntent->metadata->recharge_id ?? 0);
        $recharge = AiRecharge::find($rechargeId);

        if (! $recharge) {
            Log::warning('Recharge not found for succeeded payment intent', [
                'recharge_id' => $rechargeId,
                'payment_intent_id' => $paymentIntent->id,
            ]);

            return;
        }

        if ($recharge->status === 'completed') {
            Log::info('Recharge already completed, skipping duplicate webhook', [
                'recharge_id' => $recharge->id,
                'payment_intent_id' => $paymentIntent->id,
            ]);

            return;
        }

        $recharge->update(['status' => 'completed']);

        app(AiCreditService::class)->recharge($recharge->user, (float) $recharge->credits, $recharge);

        try {
            app(GenerateRechargeReceiptAction::class)->execute($recharge);
        } catch (\Throwable $e) {
            Log::error('Receipt generation failed for recharge (non-blocking)', [
                'recharge_id' => $recharge->id,
                'error' => $e->getMessage(),
            ]);
        }

        Log::info('Recharge completed', [
            'recharge_id' => $recharge->id,
            'user_id' => $recharge->user_id,
            'credits' => $recharge->credits,
            'amount_mxn' => $recharge->amount_mxn,
        ]);
    }

    private function handleConsultationPaymentSucceeded($paymentIntent): void
    {
        $payment = Payment::where('stripe_payment_intent_id', $paymentIntent->id)->first();

        if (! $payment) {
            Log::warning('Payment record not found for succeeded payment intent', [
                'payment_intent_id' => $paymentIntent->id,
            ]);

            return;
        }

        $payment->update([
            'status' => 'paid',
            'stripe_charge_id' => $paymentIntent->charges->data[0]->id ?? null,
            'paid_at' => now(),
        ]);

        Log::info('Payment marked as paid', [
            'payment_id' => $payment->id,
            'consultation_id' => $payment->consultation_id,
        ]);
    }

    private function handlePaymentIntentFailed($paymentIntent): void
    {
        Log::warning('Payment intent failed', [
            'payment_intent_id' => $paymentIntent->id,
            'error' => $paymentIntent->last_payment_error->message ?? 'Unknown error',
        ]);

        $type = $paymentIntent->metadata->type ?? null;

        if ($type === 'recharge') {
            $rechargeId = (int) ($paymentIntent->metadata->recharge_id ?? 0);
            $recharge = AiRecharge::find($rechargeId);
            if ($recharge && $recharge->status === 'pending') {
                $recharge->update(['status' => 'failed']);
                Log::info('Recharge marked as failed', ['recharge_id' => $recharge->id]);
            }

            return;
        }

        $payment = Payment::where('stripe_payment_intent_id', $paymentIntent->id)->first();
        if ($payment) {
            $payment->update(['status' => 'failed']);
            Log::info('Payment marked as failed', ['payment_id' => $payment->id]);
        }
    }
}
