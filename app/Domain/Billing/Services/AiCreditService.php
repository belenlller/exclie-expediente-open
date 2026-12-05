<?php

namespace App\Domain\Billing\Services;

use App\Models\AiModel;
use App\Models\AiRecharge;
use App\Models\AiUsageLog;
use App\Models\AiWallet;
use App\Models\AiWalletTransaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class AiCreditService
{
    /**
     * Verifica si el usuario tiene saldo suficiente (considerando grace_limit).
     */
    public function hasBalance(User $user): bool
    {
        $wallet = $this->ensureWalletExists($user);

        return $wallet->hasBalance();
    }

    /**
     * Obtiene el saldo actual del usuario.
     */
    public function getBalance(User $user): float
    {
        $wallet = $this->ensureWalletExists($user);

        return (float) $wallet->balance;
    }

    /**
     * Registra el consumo de una petición IA y descuenta créditos.
     *
     * @param  string       $feature   Identificador del feature (virtual-doctor, chef, lab-results, etc.)
     * @param  string|null  $context   Contexto adicional (patient_id, consultation_id, etc.)
     * @param  int|null     $responseMs  Latencia de respuesta en milisegundos
     */
    public function chargeUsage(
        User $user,
        AiModel $aiModel,
        int $inputTokens,
        int $outputTokens,
        string $feature,
        ?string $context = null,
        ?int $responseMs = null,
        bool $isError = false,
        ?string $providerRoute = null,
    ): AiUsageLog {
        $creditsInput = $aiModel->creditsForInput($inputTokens);
        $creditsOutput = $aiModel->creditsForOutput($outputTokens);
        $totalCredits = $creditsInput + $creditsOutput;
        $costUsd = $aiModel->costUsd($inputTokens, $outputTokens);

        return DB::transaction(function () use (
            $user, $aiModel, $inputTokens, $outputTokens,
            $creditsInput, $creditsOutput, $totalCredits, $costUsd,
            $feature, $context, $responseMs, $isError, $providerRoute,
        ) {
            // Lock wallet para evitar race conditions
            $wallet = AiWallet::where('user_id', $user->id)->lockForUpdate()->first();
            if (! $wallet) {
                $wallet = $this->ensureWalletExists($user);
                $wallet = AiWallet::where('user_id', $user->id)->lockForUpdate()->first();
            }

            // Crear log de uso
            $usageLog = AiUsageLog::create(array_filter([
                'user_id' => $user->id,
                'ai_model_id' => $aiModel->id,
                'feature' => $feature,
                // Solo si viene: así nada truena antes de correr la migración.
                'provider_route' => $providerRoute,
                'input_tokens' => $inputTokens,
                'output_tokens' => $outputTokens,
                'credits_input' => $creditsInput,
                'credits_output' => $creditsOutput,
                'cost_usd' => $costUsd,
                'context' => $context,
                'response_ms' => $responseMs,
                'is_error' => $isError,
            ], fn ($v, $k) => $k !== 'provider_route' || $v !== null, ARRAY_FILTER_USE_BOTH));

            // Descontar créditos del wallet (solo si no es error)
            if (! $isError && $totalCredits > 0) {
                $wallet->balance -= $totalCredits;
                $wallet->save();

                // Registrar transacción
                AiWalletTransaction::create([
                    'ai_wallet_id' => $wallet->id,
                    'type' => 'usage',
                    'amount' => -$totalCredits,
                    'balance_after' => $wallet->balance,
                    'description' => "Uso: {$feature} ({$aiModel->display_name})",
                    'reference_type' => AiUsageLog::class,
                    'reference_id' => $usageLog->id,
                ]);
            }

            Log::info('AI credits charged', [
                'user_id' => $user->id,
                'model' => $aiModel->slug,
                'feature' => $feature,
                'credits' => $totalCredits,
                'balance' => $wallet->balance,
            ]);

            return $usageLog;
        }, attempts: 3);
    }

    /**
     * Recarga créditos al wallet del usuario.
     */
    public function recharge(User $user, float $credits, AiRecharge $recharge): AiWalletTransaction
    {
        return DB::transaction(function () use ($user, $credits, $recharge) {
            $wallet = AiWallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            $wallet->balance += $credits;
            $wallet->save();

            $transaction = AiWalletTransaction::create([
                'ai_wallet_id' => $wallet->id,
                'type' => 'recharge',
                'amount' => $credits,
                'balance_after' => $wallet->balance,
                'description' => "Recarga: {$credits} créditos",
                'reference_type' => AiRecharge::class,
                'reference_id' => $recharge->id,
            ]);

            Log::info('AI credits recharged', [
                'user_id' => $user->id,
                'credits' => $credits,
                'balance' => $wallet->balance,
            ]);

            return $transaction;
        }, attempts: 3);
    }

    /**
     * Reembolsa créditos de un uso previo.
     */
    public function refund(User $user, AiUsageLog $usageLog, ?string $reason = null): AiWalletTransaction
    {
        return DB::transaction(function () use ($user, $usageLog, $reason) {
            $wallet = AiWallet::where('user_id', $user->id)->lockForUpdate()->firstOrFail();

            $refundAmount = (float) $usageLog->credits_total;
            $wallet->balance += $refundAmount;
            $wallet->save();

            $description = "Reembolso: {$usageLog->feature}";
            if ($reason) {
                $description .= " — {$reason}";
            }

            $transaction = AiWalletTransaction::create([
                'ai_wallet_id' => $wallet->id,
                'type' => 'refund',
                'amount' => $refundAmount,
                'balance_after' => $wallet->balance,
                'description' => $description,
                'reference_type' => AiUsageLog::class,
                'reference_id' => $usageLog->id,
            ]);

            Log::info('AI credits refunded', [
                'user_id' => $user->id,
                'credits' => $refundAmount,
                'reason' => $reason,
            ]);

            return $transaction;
        }, attempts: 3);
    }

    /**
     * Ajuste manual del saldo (admin).
     */
    public function adjust(User $user, float $credits, string $description): AiWalletTransaction
    {
        return DB::transaction(function () use ($user, $credits, $description) {
            $wallet = AiWallet::where('user_id', $user->id)->lockForUpdate()->first();
            if (! $wallet) {
                $wallet = $this->ensureWalletExists($user);
                $wallet = AiWallet::where('user_id', $user->id)->lockForUpdate()->first();
            }

            $wallet->balance += $credits;
            $wallet->save();

            $transaction = AiWalletTransaction::create([
                'ai_wallet_id' => $wallet->id,
                'type' => 'adjustment',
                'amount' => $credits,
                'balance_after' => $wallet->balance,
                'description' => $description,
            ]);

            Log::info('AI credits adjusted (admin)', [
                'user_id' => $user->id,
                'credits' => $credits,
                'balance' => $wallet->balance,
                'description' => $description,
            ]);

            return $transaction;
        }, attempts: 3);
    }

    /**
     * Bonificación (admin).
     */
    public function grantBonus(User $user, float $credits, string $description): AiWalletTransaction
    {
        return DB::transaction(function () use ($user, $credits, $description) {
            $wallet = AiWallet::where('user_id', $user->id)->lockForUpdate()->first();
            if (! $wallet) {
                $wallet = $this->ensureWalletExists($user);
                $wallet = AiWallet::where('user_id', $user->id)->lockForUpdate()->first();
            }

            $wallet->balance += $credits;
            $wallet->save();

            $transaction = AiWalletTransaction::create([
                'ai_wallet_id' => $wallet->id,
                'type' => 'bonus',
                'amount' => $credits,
                'balance_after' => $wallet->balance,
                'description' => $description,
            ]);

            Log::info('AI credits bonus granted', [
                'user_id' => $user->id,
                'credits' => $credits,
                'balance' => $wallet->balance,
                'description' => $description,
            ]);

            return $transaction;
        }, attempts: 3);
    }

    /**
     * Ajustar grace limit del wallet.
     */
    public function adjustGraceLimit(User $user, float $newGraceLimit): AiWallet
    {
        $wallet = $this->ensureWalletExists($user);
        $wallet->update(['grace_limit' => $newGraceLimit]);

        Log::info('AI wallet grace limit adjusted', [
            'user_id' => $user->id,
            'grace_limit' => $newGraceLimit,
        ]);

        return $wallet->fresh();
    }

    /**
     * Crea el wallet si no existe, con saldo y grace_limit por defecto.
     */
    public function ensureWalletExists(User $user): AiWallet
    {
        return AiWallet::firstOrCreate(
            ['user_id' => $user->id],
            [
                'balance' => config('services.ai_credits.default_balance', 1000),
                'grace_limit' => config('services.ai_credits.default_grace_limit', -500),
            ],
        );
    }

    /**
     * Otorga los créditos Exclie iniciales del PACIENTE (500 por defecto) con
     * grace amplio para que una sesión con datos importantes pueda terminar en
     * negativo. Idempotente: si ya tiene wallet, no lo pisa.
     */
    public function grantPatientInitialCredits(User $user): AiWallet
    {
        return AiWallet::firstOrCreate(
            ['user_id' => $user->id],
            [
                'balance' => config('services.ai_credits.patient_initial_balance', 500),
                'grace_limit' => config('services.ai_credits.patient_grace_limit', -100000),
            ],
        );
    }
}
