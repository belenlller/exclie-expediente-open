<?php

namespace App\Domain\Identity\DTOs;

use App\Http\Requests\StorePatientShareRequest;

final readonly class PatientShareDTO
{
    public function __construct(
        public int $patientId,
        public int $patientUserId,
        public ?string $doctorEmail,
        public ?string $doctorName,
        public ?string $doctorPhone,
        public array $sharedCategories,
        public ?string $message,
        public ?int $expiresInDays,
    ) {}

    public static function fromRequest(StorePatientShareRequest $request, int $patientId): self
    {
        $v = $request->validated();

        return new self(
            patientId: $patientId,
            patientUserId: $request->user()->id,
            doctorEmail: $v['doctor_email'] ?? null,
            doctorName: $v['doctor_name'] ?? null,
            doctorPhone: $v['doctor_phone'] ?? null,
            sharedCategories: $v['shared_categories'],
            message: $v['message'] ?? null,
            expiresInDays: (int) ($v['expires_in_days'] ?? \App\Models\PatientShare::DEFAULT_EXPIRES_DAYS),
        );
    }
}
