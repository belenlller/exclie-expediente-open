<?php

namespace App\Domain\ClientManagement\DTOs;

use Illuminate\Foundation\Http\FormRequest;

final readonly class MedicalClientDTO
{
    public function __construct(
        public int $userId,
        public int $organizationId,
        public string $displayName,
        public ?string $businessName,
        public ?string $rfc,
        public ?string $phone,
        public ?string $emailContact,
        public ?string $website,
        public ?string $logoPath,
        public string $plan,
        public string $status,
        public ?string $trialEndsAt,
        public ?string $subscriptionStartsAt,
        public ?string $subscriptionEndsAt,
        public float $monthlyRate,
        public ?array $settings,
        public ?string $notes,
    ) {}

    public static function fromRequest(FormRequest $request): self
    {
        $v = $request->validated();

        return new self(
            userId: $v['user_id'],
            organizationId: $v['organization_id'],
            displayName: $v['display_name'],
            businessName: $v['business_name'] ?? null,
            rfc: $v['rfc'] ?? null,
            phone: $v['phone'] ?? null,
            emailContact: $v['email_contact'] ?? null,
            website: $v['website'] ?? null,
            logoPath: $v['logo_path'] ?? null,
            plan: $v['plan'] ?? 'free',
            status: $v['status'] ?? 'trial',
            trialEndsAt: $v['trial_ends_at'] ?? null,
            subscriptionStartsAt: $v['subscription_starts_at'] ?? null,
            subscriptionEndsAt: $v['subscription_ends_at'] ?? null,
            monthlyRate: (float) ($v['monthly_rate'] ?? 0),
            settings: $v['settings'] ?? null,
            notes: $v['notes'] ?? null,
        );
    }

    public function toAttributes(): array
    {
        return array_filter([
            'user_id' => $this->userId,
            'organization_id' => $this->organizationId,
            'display_name' => $this->displayName,
            'business_name' => $this->businessName,
            'rfc' => $this->rfc,
            'phone' => $this->phone,
            'email_contact' => $this->emailContact,
            'website' => $this->website,
            'logo_path' => $this->logoPath,
            'plan' => $this->plan,
            'status' => $this->status,
            'trial_ends_at' => $this->trialEndsAt,
            'subscription_starts_at' => $this->subscriptionStartsAt,
            'subscription_ends_at' => $this->subscriptionEndsAt,
            'monthly_rate' => $this->monthlyRate,
            'settings' => $this->settings,
            'notes' => $this->notes,
        ], fn ($v) => $v !== null);
    }
}
