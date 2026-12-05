<?php

namespace App\Domain\ClientManagement\DTOs;

use Illuminate\Foundation\Http\FormRequest;

final readonly class ClientOfficeDTO
{
    public function __construct(
        public int $medicalClientId,
        public string $name,
        public ?string $address,
        public ?string $city,
        public ?string $state,
        public ?string $postalCode,
        public ?string $phone,
        public ?string $email,
        public bool $isPrimary,
        public bool $isActive,
        public ?array $schedule,
    ) {}

    public static function fromRequest(FormRequest $request, int $medicalClientId): self
    {
        $v = $request->validated();

        return new self(
            medicalClientId: $medicalClientId,
            name: $v['name'],
            address: $v['address'] ?? null,
            city: $v['city'] ?? null,
            state: $v['state'] ?? null,
            postalCode: $v['postal_code'] ?? null,
            phone: $v['phone'] ?? null,
            email: $v['email'] ?? null,
            isPrimary: (bool) ($v['is_primary'] ?? false),
            isActive: (bool) ($v['is_active'] ?? true),
            schedule: $v['schedule'] ?? null,
        );
    }

    public function toAttributes(): array
    {
        return [
            'medical_client_id' => $this->medicalClientId,
            'name' => $this->name,
            'address' => $this->address,
            'city' => $this->city,
            'state' => $this->state,
            'postal_code' => $this->postalCode,
            'phone' => $this->phone,
            'email' => $this->email,
            'is_primary' => $this->isPrimary,
            'is_active' => $this->isActive,
            'schedule' => $this->schedule,
        ];
    }
}
