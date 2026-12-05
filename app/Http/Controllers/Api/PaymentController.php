<?php

namespace App\Http\Controllers\Api;

use App\Domain\Billing\Actions\ConfirmPaymentAction;
use App\Domain\Billing\Actions\CreatePaymentIntentAction;
use App\Http\Controllers\Controller;
use App\Models\Consultation;
use App\Models\Payment;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Stripe\PaymentIntent;
use Stripe\Stripe;

class PaymentController extends Controller
{
    public function __construct()
    {
        Stripe::setApiKey(config('services.stripe.secret'));
    }

    public function createPaymentIntent(Consultation $consultation, CreatePaymentIntentAction $action): JsonResponse
    {
        $result = $action->execute(Auth::user(), $consultation);

        return response()->json(['success' => true, ...$result]);
    }

    public function confirmPayment(Request $request, ConfirmPaymentAction $action): JsonResponse
    {
        $request->validate(['payment_intent_id' => 'required|string']);
        $payment = $action->execute($request->input('payment_intent_id'));

        return response()->json(['success' => true, 'message' => 'Pago confirmado exitosamente', 'payment' => $payment]);
    }

    public function getPaymentStatus(Payment $payment): JsonResponse
    {
        $this->authorizeViewPayment(Auth::user(), $payment);

        try {
            if ($payment->stripe_payment_intent_id) {
                $paymentIntent = PaymentIntent::retrieve($payment->stripe_payment_intent_id);

                return response()->json([
                    'success' => true,
                    'payment' => [
                        'id' => $payment->id,
                        'status' => $payment->status,
                        'stripe_status' => $paymentIntent->status,
                        'amount' => $payment->amount,
                        'currency' => $payment->currency,
                        'paid_at' => $payment->paid_at,
                    ],
                ]);
            }

            return response()->json([
                'success' => true,
                'payment' => [
                    'id' => $payment->id,
                    'status' => $payment->status,
                    'amount' => $payment->amount,
                    'currency' => $payment->currency,
                ],
            ]);
        } catch (\Exception $e) {
            Log::error('Error al obtener estado del pago', [
                'payment_id' => $payment->id,
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'message' => 'Error al obtener el estado del pago',
            ], 500);
        }
    }

    public function listPayments(Consultation $consultation): JsonResponse
    {
        $user = Auth::user();
        abort_unless($this->canProcessPayment($user, $consultation), 403, 'No tienes permiso para ver los pagos de esta consulta');

        $payments = Payment::where('consultation_id', $consultation->id)
            ->orderBy('created_at', 'desc')
            ->get();

        return response()->json(['success' => true, 'payments' => $payments]);
    }

    private function authorizeViewPayment($user, Payment $payment): void
    {
        if ($user->hasRole('admin')) {
            return;
        }

        if ($payment->doctor_id && $payment->doctor?->user_id === $user->id) {
            return;
        }

        if ($user->patient && $user->patient->id === $payment->patient_id) {
            return;
        }

        abort(403, 'No tienes permiso para ver este pago');
    }

    private function canProcessPayment($user, Consultation $consultation): bool
    {
        if ($user->hasRole('admin')) {
            return true;
        }

        return $consultation->doctor && $consultation->doctor->user_id === $user->id;
    }
}
