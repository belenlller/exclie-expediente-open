<?php

namespace App\Domain\Clinical\DTOs;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Respuestas capturadas por el cuidador vía el magic link (borrador o envío).
 *
 * Frontera de licencia: solo respuestas + puntos de inicio + cabecera del informante.
 * NUNCA recomendaciones ni puntajes (eso es praxis del médico, se captura en la consulta).
 */
final readonly class QuestionnaireResponseDTO
{
    public function __construct(
        public array $responses,
        public array $startItems,
        public ?string $informantName,
        public ?string $informantRelationship,
        public ?float $subjectAgeYears,
    ) {}

    public static function fromRequest(FormRequest $request): self
    {
        $v = $request->validated();

        return new self(
            responses: $v['responses'] ?? [],
            startItems: $v['start_items'] ?? [],
            informantName: $v['informant_name'] ?? null,
            informantRelationship: $v['informant_relationship'] ?? null,
            subjectAgeYears: isset($v['subject_age_years']) ? (float) $v['subject_age_years'] : null,
        );
    }
}
