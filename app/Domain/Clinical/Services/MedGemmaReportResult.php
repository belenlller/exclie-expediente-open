<?php

namespace App\Domain\Clinical\Services;

final readonly class MedGemmaReportResult
{
    public function __construct(
        public bool $success,
        public ?string $findings,
        public ?string $impression,
        public ?string $technique,
        public ?array $rawResponse,
        public ?array $confidence,
        public string $promptVersion,
        public ?string $error,
    ) {}

    public static function notConfigured(): self
    {
        return new self(
            success: false,
            findings: null,
            impression: null,
            technique: null,
            rawResponse: null,
            confidence: null,
            promptVersion: 'none',
            error: 'MedGemma no está configurado. Configure las variables MEDGEMMA_* en .env para habilitar reportes IA.',
        );
    }

    public static function fromParsedResponse(
        string $findings,
        string $impression,
        string $technique,
        array $rawResponse,
        ?array $confidence,
        string $promptVersion,
    ): self {
        return new self(
            success: true,
            findings: $findings,
            impression: $impression,
            technique: $technique,
            rawResponse: $rawResponse,
            confidence: $confidence,
            promptVersion: $promptVersion,
            error: null,
        );
    }

    public static function failed(string $error): self
    {
        return new self(
            success: false,
            findings: null,
            impression: null,
            technique: null,
            rawResponse: null,
            confidence: null,
            promptVersion: 'none',
            error: $error,
        );
    }
}
