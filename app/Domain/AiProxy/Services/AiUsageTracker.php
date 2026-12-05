<?php

declare(strict_types=1);

namespace App\Domain\AiProxy\Services;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\Billing\Services\AiCreditService;
use App\Models\AiModel;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Registra el consumo de IA para servicios existentes sin refactorizarlos.
 *
 * Los servicios siguen funcionando igual — el tracker solo registra
 * tokens consumidos y cobra créditos después de cada llamada.
 */
final class AiUsageTracker
{
    public function __construct(
        private readonly AiCreditService $creditService,
    ) {}

    /**
     * Registrar consumo desde una respuesta del Gemini PHP SDK.
     *
     * @param  User        $user           Usuario que hizo la petición
     * @param  array       $usageData      ['promptTokenCount' => int, 'candidatesTokenCount' => int]
     * @param  AiFeature   $feature        Feature que disparó la petición
     * @param  string      $modelString    Modelo usado (ej: 'gemini-2.5-flash')
     * @param  string|null $context        Contexto adicional (ej: 'paciente:123')
     * @param  int         $responseTimeMs Latencia en milisegundos
     */
    public function trackGeminiUsage(
        User $user,
        array $usageData,
        AiFeature $feature,
        string $modelString,
        ?string $context = null,
        int $responseTimeMs = 0,
        ?string $providerRoute = null,
    ): void {
        try {
            $inputTokens = (int) ($usageData['promptTokenCount'] ?? 0);
            $outputTokens = (int) ($usageData['candidatesTokenCount'] ?? 0);

            if ($inputTokens === 0 && $outputTokens === 0) {
                return;
            }

            $aiModel = $this->resolveModel($modelString);
            if (! $aiModel) {
                Log::warning("AiUsageTracker: modelo '{$modelString}' no encontrado en ai_models", [
                    'feature' => $feature->value,
                    'user_id' => $user->id,
                    'input_tokens' => $inputTokens,
                    'output_tokens' => $outputTokens,
                ]);

                return;
            }

            $billingUser = $this->resolveBillingUser($user);
            $context = $this->annotateContext($context, $user, $billingUser);

            $this->creditService->chargeUsage(
                user: $billingUser,
                aiModel: $aiModel,
                inputTokens: $inputTokens,
                outputTokens: $outputTokens,
                feature: $feature->value,
                context: $context,
                responseMs: $responseTimeMs,
                providerRoute: $providerRoute,
            );
        } catch (\Throwable $e) {
            // NUNCA bloquear el flujo del médico por un error de tracking
            Log::error('AiUsageTracker: error registrando consumo', [
                'error' => $e->getMessage(),
                'feature' => $feature->value,
                'user_id' => $user->id,
            ]);
        }
    }

    /**
     * Registrar consumo fijo para servicios que cobran por unidad (ej: Imagen 4.0).
     * 1 imagen = 1000 "tokens virtuales" de output.
     */
    public function trackFixedUsage(
        User $user,
        AiFeature $feature,
        string $modelSlug,
        int $units = 1,
        ?string $context = null,
        int $responseTimeMs = 0,
    ): void {
        try {
            $aiModel = $this->resolveModel($modelSlug);
            if (! $aiModel) {
                return;
            }

            $billingUser = $this->resolveBillingUser($user);
            $context = $this->annotateContext($context, $user, $billingUser);

            $this->creditService->chargeUsage(
                user: $billingUser,
                aiModel: $aiModel,
                inputTokens: 0,
                outputTokens: $units * 1000, // 1 unidad = 1000 tokens virtuales
                feature: $feature->value,
                context: $context,
                responseMs: $responseTimeMs,
            );
        } catch (\Throwable $e) {
            Log::error('AiUsageTracker: error registrando consumo fijo', [
                'error' => $e->getMessage(),
                'feature' => $feature->value,
            ]);
        }
    }

    /**
     * Verificar saldo antes de permitir una petición de IA.
     * Considera el wallet del médico cuando recepción/asistente lo invoca.
     */
    public function canProceed(User $user): bool
    {
        return $this->creditService->hasBalance($this->resolveBillingUser($user));
    }

    /**
     * Registrar un error (sin cobro, solo analytics).
     */
    public function trackError(
        User $user,
        AiFeature $feature,
        string $modelString,
        ?string $context = null,
        int $responseTimeMs = 0,
    ): void {
        try {
            $aiModel = $this->resolveModel($modelString);
            if (! $aiModel) {
                return;
            }

            $billingUser = $this->resolveBillingUser($user);
            $context = $this->annotateContext($context, $user, $billingUser);

            $this->creditService->chargeUsage(
                user: $billingUser,
                aiModel: $aiModel,
                inputTokens: 0,
                outputTokens: 0,
                feature: $feature->value,
                context: $context,
                responseMs: $responseTimeMs,
                isError: true,
            );
        } catch (\Throwable $e) {
            Log::error('AiUsageTracker: error registrando error', [
                'error' => $e->getMessage(),
            ]);
        }
    }

    /**
     * Buscar un AiModel por model_string o slug.
     */
    private function resolveModel(string $modelString): ?AiModel
    {
        return AiModel::where('model_string', $modelString)
            ->orWhere('slug', $modelString)
            ->first();
    }

    /**
     * Determina contra qué wallet se cobra. Si el usuario es Asistente,
     * Recepción o Enfermería con un médico principal en doctor_team_members,
     * se cobra al wallet de ese médico — la recepcionista usa los créditos
     * Exclie del médico al que asiste.
     *
     * Retorna el mismo $user si no hay team principal o el rol no aplica.
     */
    private function resolveBillingUser(User $user): User
    {
        if (! method_exists($user, 'hasAnyRole')) {
            return $user;
        }
        if (! $user->hasAnyRole(['Asistente', 'Recepción', 'Recepcion', 'Enfermería', 'Enfermeria'])) {
            return $user;
        }

        $principalId = DB::table('doctor_team_members')
            ->where('member_user_id', $user->id)
            ->where('status', 'active')
            ->whereNull('removed_at')
            ->orderBy('id')
            ->value('principal_user_id');

        if (! $principalId) {
            return $user;
        }

        return User::find($principalId) ?? $user;
    }

    /**
     * Si el cobro va al médico pero quien ejecutó fue otro user (recepción),
     * deja constancia en `context` para auditoría: "via:user_<id>".
     */
    private function annotateContext(?string $context, User $actor, User $billingUser): ?string
    {
        if ((int) $actor->id === (int) $billingUser->id) {
            return $context;
        }
        $tag = 'via:user_'.$actor->id;
        return $context ? trim($context).' '.$tag : $tag;
    }
}
