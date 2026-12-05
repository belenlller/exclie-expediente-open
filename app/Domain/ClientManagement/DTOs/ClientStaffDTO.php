<?php

namespace App\Domain\ClientManagement\DTOs;

use Illuminate\Foundation\Http\FormRequest;

final readonly class ClientStaffDTO
{
    public function __construct(
        public int $medicalClientId,
        public int $userId,
        public ?int $officeId,
        public string $staffRole,
        public ?string $positionTitle,
        public ?string $hiredAt,
        public ?string $notes,
    ) {}

    public static function fromRequest(FormRequest $request, int $medicalClientId): self
    {
        $v = $request->validated();

        return new self(
            medicalClientId: $medicalClientId,
            userId: $v['user_id'],
            officeId: $v['office_id'] ?? null,
            staffRole: $v['staff_role'],
            positionTitle: $v['position_title'] ?? null,
            hiredAt: $v['hired_at'] ?? null,
            notes: $v['notes'] ?? null,
        );
    }

    public function toAttributes(): array
    {
        return [
            'medical_client_id' => $this->medicalClientId,
            'user_id' => $this->userId,
            'office_id' => $this->officeId,
            'staff_role' => $this->staffRole,
            'position_title' => $this->positionTitle,
            'hired_at' => $this->hiredAt,
            'notes' => $this->notes,
        ];
    }
}
