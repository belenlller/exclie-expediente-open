<?php

namespace App\Domain\Scheduling\DTOs;

use App\Http\Requests\Scheduling\CancelAppointmentRequest;

final readonly class CancelAppointmentDTO
{
    public function __construct(
        public string $reason,
        public int $canceledByUserId,
    ) {}

    public static function fromRequest(CancelAppointmentRequest $request): self
    {
        return new self(
            reason: trim((string) $request->validated('reason')),
            canceledByUserId: (int) $request->user()->id,
        );
    }
}
