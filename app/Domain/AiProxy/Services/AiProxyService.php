<?php

declare(strict_types=1);

namespace App\Domain\AiProxy\Services;

use App\Domain\AiProxy\Contracts\AiProviderContract;
use App\Domain\AiProxy\DTOs\AiRequestDTO;
use App\Domain\AiProxy\DTOs\AiResponseDTO;
use App\Domain\AiProxy\Exceptions\AiProviderException;
use App\Domain\AiProxy\Exceptions\InsufficientCreditsException;
use App\Domain\AiProxy\Providers\AnthropicProvider;
use App\Domain\AiProxy\Providers\GeminiProvider;
use App\Domain\Billing\Services\AiCreditService;
use App\Models\AiModel;
use App\Models\User;
use Generator;
use Illuminate\Support\Facades\Log;

final class AiProxyService
{
    private array $providerInstances = [];

    public function __construct(
        private readonly AiCreditService $creditService,
    ) {}

    /**
     * La cuenta demo no puede recargar: su mensaje apunta al reset de las 8am.
     */
    private function insufficientMessage(User $user): string
    {
        return isDemoUser($user)
            ? config('demo.exhausted_message')
            : 'Saldo insuficiente. Por favor recargue créditos para continuar.';
    }

    /**
     * Petición sincrónica con cobro automático de créditos.
     *
     * Flujo:
     * 1. Verificar saldo del usuario
     * 2. Resolver qué provider usar según el modelo
     * 3. Hacer la llamada al proveedor
     * 4. Cobrar créditos según tokens consumidos
     * 5. Retornar respuesta normalizada
     */
    public function complete(User $user, AiRequestDTO $request): AiResponseDTO
    {
        // 1. Verificar saldo
        if (! $this->creditService->hasBalance($user)) {
            throw new InsufficientCreditsException($this->insufficientMessage($user));
        }

        // 2. Resolver modelo y provider
        $model = AiModel::where('slug', $request->modelSlug)
            ->where('is_active', true)
            ->firstOrFail();

        $provider = $this->resolveProvider($model);

        try {
            // 3. Llamar al proveedor
            $response = $provider->complete($request);

            // 4. Cobrar créditos
            $this->creditService->chargeUsage(
                user: $user,
                aiModel: $model,
                inputTokens: $response->usage->inputTokens,
                outputTokens: $response->usage->outputTokens,
                feature: $request->feature->value,
                context: $request->featureContext,
                responseMs: $response->responseTimeMs,
            );

            return $response;
        } catch (AiProviderException $e) {
            // Registrar intento fallido sin cobrar créditos
            $this->creditService->chargeUsage(
                user: $user,
                aiModel: $model,
                inputTokens: 0,
                outputTokens: 0,
                feature: $request->feature->value,
                context: $request->featureContext,
                isError: true,
            );

            throw $e;
        }
    }

    /**
     * Petición con streaming SSE + cobro automático al finalizar.
     *
     * Retorna un Generator que yield chunks de texto.
     * Al agotar el Generator, se cobra automáticamente.
     *
     * Uso en controller:
     *   return response()->stream(function () use ($user, $request) {
     *       foreach ($proxy->stream($user, $request) as $chunk) {
     *           echo "data: " . json_encode(['text' => $chunk]) . "\n\n";
     *           ob_flush(); flush();
     *       }
     *   }, 200, ['Content-Type' => 'text/event-stream']);
     */
    public function stream(User $user, AiRequestDTO $request): Generator
    {
        // 1. Verificar saldo
        if (! $this->creditService->hasBalance($user)) {
            throw new InsufficientCreditsException($this->insufficientMessage($user));
        }

        // 2. Resolver modelo y provider
        $model = AiModel::where('slug', $request->modelSlug)
            ->where('is_active', true)
            ->firstOrFail();

        $provider = $this->resolveProvider($model);

        // 3. Stream del proveedor
        $generator = $provider->stream($request);

        foreach ($generator as $chunk) {
            yield $chunk;
        }

        // 4. Al terminar el stream, obtener response final con usage
        /** @var AiResponseDTO $finalResponse */
        $finalResponse = $generator->getReturn();

        // 5. Cobrar créditos
        $this->creditService->chargeUsage(
            user: $user,
            aiModel: $model,
            inputTokens: $finalResponse->usage->inputTokens,
            outputTokens: $finalResponse->usage->outputTokens,
            feature: $request->feature->value,
            context: $request->featureContext,
            responseMs: $finalResponse->responseTimeMs,
        );
    }

    /**
     * Resolver qué provider usar según el modelo.
     */
    private function resolveProvider(AiModel $model): AiProviderContract
    {
        $providerSlug = $model->provider->slug;

        if (isset($this->providerInstances[$providerSlug])) {
            return $this->providerInstances[$providerSlug];
        }

        // Todo lo del proxy lleva datos clínicos: Vertex AI primero; la API
        // directa solo si Vertex no está configurado y AI_PHI_ALLOW_DIRECT_API=true.
        $allowDirect = (bool) config('ai_phi.allow_direct_fallback', false);

        $provider = match ($providerSlug) {
            'anthropic' => match (true) {
                \App\Ai\Vertex\VertexAnthropic::project() !== null && (bool) config('ai_phi.vertex.enabled', true) => new AnthropicProvider(
                    apiKey: '',
                    useVertex: true,
                ),
                $allowDirect && ! empty(config('services.anthropic.api_key')) => new AnthropicProvider(
                    apiKey: config('services.anthropic.api_key'),
                ),
                default => throw new AiProviderException('La IA clínica no está disponible: Vertex AI no está configurado.'),
            },
            'google' => match (true) {
                \App\Ai\Vertex\VertexGemini::enabled() => new GeminiProvider(apiKey: '', useVertexAi: true),
                \App\Ai\Vertex\VertexGemini::directFallbackAllowed() => new GeminiProvider(apiKey: (string) config('services.gemini.api_key')),
                default => throw new AiProviderException('La IA clínica no está disponible: Vertex AI no está configurado.'),
            },
            default => throw new AiProviderException("Provider '{$providerSlug}' not supported"),
        };

        $this->providerInstances[$providerSlug] = $provider;

        return $provider;
    }
}
