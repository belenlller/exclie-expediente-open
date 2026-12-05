<?php

declare(strict_types=1);

namespace App\Domain\AiProxy\DTOs;

use App\Domain\AiProxy\Enums\AiFeature;

final readonly class AiRequestDTO
{
    public function __construct(
        /** Slug del modelo (de la tabla ai_models, ej: 'claude-opus-5-5') */
        public string $modelSlug,

        /** Mensajes en formato unificado: [['role' => 'system|user|assistant', 'content' => '...']] */
        public array $messages,

        /** Feature que dispara la petición (para tracking y cobro) */
        public AiFeature $feature,

        /** Contexto adicional para logging (ej: 'paciente:12345') */
        public ?string $featureContext = null,

        public float $temperature = 0.7,
        public ?int $maxTokens = null,
        public ?string $systemPrompt = null,

        /** Si se debe usar streaming SSE */
        public bool $stream = false,

        /** Datos extra específicos del proveedor (tools, response_format, safety_settings, etc.) */
        public array $providerExtras = [],
    ) {}

    /**
     * Factory rápido para peticiones simples de texto.
     */
    public static function simple(
        string $modelSlug,
        string $userMessage,
        AiFeature $feature,
        ?string $systemPrompt = null,
        ?string $featureContext = null,
    ): self {
        $messages = [];
        if ($systemPrompt) {
            $messages[] = ['role' => 'system', 'content' => $systemPrompt];
        }
        $messages[] = ['role' => 'user', 'content' => $userMessage];

        return new self(
            modelSlug: $modelSlug,
            messages: $messages,
            feature: $feature,
            featureContext: $featureContext,
            systemPrompt: $systemPrompt,
        );
    }
}
