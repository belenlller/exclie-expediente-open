<?php

namespace App\Domain\Privacy\DTOs;

use App\Http\Requests\Privacy\StoreArcoRequestRequest;

final readonly class CreateArcoRequestDTO
{
    public function __construct(
        public string $right,
        public string $description,
        public ?int $targetDoctorUserId,
        public ?string $ip,
    ) {}

    public static function fromRequest(StoreArcoRequestRequest $request): self
    {
        return new self(
            (string) $request->input('right'),
            trim((string) $request->input('description')),
            $request->filled('target_doctor_user_id') ? (int) $request->input('target_doctor_user_id') : null,
            $request->ip(),
        );
    }
}
