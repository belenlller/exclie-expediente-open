<?php

namespace App\Domain\Billing\Actions;

use App\Models\Consultation;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Stripe\PaymentIntent;

final class CreatePaymentIntentAction
{
    /**
     * @return array{clientSecret: string, payment: array{id: int, amount: float, currency: string}}
     */
    public function execute(User $user, Consultation $consultation): array
    {
        $this->authorizeProcessPayment($user, $consultation);

        $amount = $this->calculateConsultationAmount($consultation);

        return DB::transaction(function () use ($consultation, $amount) {
            $payment = Payment::create([
                'consultation_id' => $consultation->id,
                'patient_id' => $consultation->patient_id,
                'doctor_id' => $consultation->doctor_id,
                'amount' => $amount,
                'currency' => 'mxn',
                'status' => 'pending',
                'description' => "Pago por consulta médica #{$consultation->id}",
            ]);

            $paymentIntent = PaymentIntent::create([
                'amount' => (int) ($amount * 100),
                'currency' => 'mxn',
                'automatic_payment_methods' => ['enabled' => true],
                'metadata' => [
                    'payment_id' => $payment->id,
                    'consultation_id' => $consultation->id,
                    'patient_id' => $consultation->patient_id,
                ],
            ]);

            $payment->update(['stripe_payment_intent_id' => $paymentIntent->id]);

            Log::info('PaymentIntent creado', [
                'payment_id' => $payment->id,
                'stripe_payment_intent_id' => $paymentIntent->id,
                'amount' => $amount,
            ]);

            return [
                'clientSecret' => $paymentIntent->client_secret,
                'payment' => [
                    'id' => $payment->id,
                    'amount' => $payment->amount,
                    'currency' => $payment->currency,
                ],
            ];
        }, attempts: 3);
    }

    public function authorizeProcessPayment(User $user, Consultation $consultation): void
    {
        if ($user->hasRole('admin') || $user->hasRole('Super Admin')) {
            return;
        }

        if ($consultation->doctor && $consultation->doctor->user_id === $user->id) {
            return;
        }

        if ($user->hasRole('Paciente')) {
            $patient = $user->patient ?? \App\Models\Patient::where('user_id', $user->id)->first();
            if ($patient && $consultation->patient_id === $patient->id) {
                return;
            }
        }

        abort(403, 'No tienes permiso para procesar pagos de esta consulta');
    }

    private function calculateConsultationAmount(Consultation $consultation): float
    {
        if ($consultation->consult_charge && $consultation->consult_charge > 0) {
            return (float) $consultation->consult_charge;
        }

        if ($consultation->doctor && $consultation->doctor->consultation_fee) {
            return (float) $consultation->doctor->consultation_fee;
        }

        return 500.0;
    }
}
