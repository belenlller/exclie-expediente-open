<?php

declare(strict_types=1);

namespace App\Domain\AiProxy\DTOs;

final readonly class AiUsageDTO
{
    public int $totalTokens;

    public function __construct(
        public int $inputTokens,
        public int $outputTokens,
    ) {
        $this->totalTokens = $this->inputTokens + $this->outputTokens;
    }

    /**
     * Crear desde respuesta de Anthropic.
     * Formato: { "usage": { "input_tokens": 1250, "output_tokens": 843 } }
     */
    public static function fromAnthropic(array $response): self
    {
        $usage = $response['usage'] ?? [];

        return new self(
            inputTokens: (int) ($usage['input_tokens'] ?? 0),
            outputTokens: (int) ($usage['output_tokens'] ?? 0),
        );
    }

    /**
     * Crear desde respuesta de Gemini / Vertex AI.
     * Formato: { "usageMetadata": { "promptTokenCount": 1100, "candidatesTokenCount": 750 } }
     */
    public static function fromGemini(array $response): self
    {
        $usage = $response['usageMetadata'] ?? [];

        return new self(
            inputTokens: (int) ($usage['promptTokenCount'] ?? 0),
            outputTokens: (int) ($usage['candidatesTokenCount'] ?? 0),
        );
    }
}
