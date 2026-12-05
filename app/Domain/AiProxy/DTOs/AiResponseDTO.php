<?php

declare(strict_types=1);

namespace App\Domain\AiProxy\DTOs;

final readonly class AiResponseDTO
{
    public function __construct(
        /** Contenido de texto de la respuesta */
        public string $content,

        /** Tokens consumidos (extraídos de la respuesta del proveedor) */
        public AiUsageDTO $usage,

        /** Modelo real usado (puede diferir si hay fallback) */
        public string $modelUsed,

        /** Proveedor que procesó la petición */
        public string $providerSlug,

        /** Latencia en milisegundos */
        public int $responseTimeMs,

        /** Finish reason del proveedor (stop, max_tokens, end_turn, etc.) */
        public ?string $finishReason = null,

        /** Respuesta cruda del proveedor (para debugging, no exponer al frontend) */
        public ?array $rawResponse = null,
    ) {}

    /**
     * Construir respuesta de error (sin contenido, sin usage).
     */
    public static function error(string $message, string $providerSlug, int $responseTimeMs): self
    {
        return new self(
            content: '',
            usage: new AiUsageDTO(0, 0),
            modelUsed: 'unknown',
            providerSlug: $providerSlug,
            responseTimeMs: $responseTimeMs,
            finishReason: 'error',
        );
    }
}
