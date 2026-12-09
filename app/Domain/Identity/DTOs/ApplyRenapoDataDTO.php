<?php

declare(strict_types=1);

namespace App\Domain\Identity\DTOs;

use App\Http\Requests\Identity\ApplyRenapoDataRequest;

/** Qué aplicar de una validación RENAPO y a quién. Ningún valor de la ficha viaja aquí: solo nombres de campo. */
final readonly class ApplyRenapoDataDTO
{
    /** @param list<string> $fields */
    public function __construct(
        public string $curp,
        public ?int $patientId,
        public ?int $userId,
        public array $fields,
    ) {}

    public static function fromRequest(ApplyRenapoDataRequest $request): self
    {
        return new self(
            curp: strtoupper(trim((string) $request->validated('curp'))),
            patientId: $request->filled('patient_id') ? (int) $request->validated('patient_id') : null,
            userId: $request->filled('user_id') ? (int) $request->validated('user_id') : null,
            fields: $request->requestedFields(),
        );
    }
}
