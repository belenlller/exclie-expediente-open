<?php

namespace App\Domain\Clinical\DTOs\Dermatomes;

use App\Http\Requests\Clinical\StoreDermatomeAssessmentRequest;

final readonly class CreateDermatomeAssessmentDTO
{
    public function __construct(
        public int $patientId,
        public int $doctorId,
        public int $organizationId,
        public ?string $figure,
        public string $eventLabel,
        public ?int $consultationId = null,
        public ?string $notes = null,
    ) {}

    /**
     * La evaluación pertenece al PACIENTE; la consulta es OPCIONAL (el médico
     * elige a cuál anclarla desde el expediente, igual que en bioseñales).
     */
    public static function fromRequest(
        StoreDermatomeAssessmentRequest $request,
        int $patientId,
        int $doctorId,
        int $organizationId,
        ?string $figure = null,
        ?int $consultationId = null,
    ): self {
        return new self(
            patientId: $patientId,
            doctorId: $doctorId,
            organizationId: $organizationId,
            figure: $request->input('figure', $figure),
            eventLabel: $request->validated('event_label'),
            consultationId: $request->input('consultation_id', $consultationId),
            notes: $request->input('notes'),
        );
    }
}
