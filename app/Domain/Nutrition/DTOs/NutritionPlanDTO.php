<?php

namespace App\Domain\Nutrition\DTOs;

use App\Http\Requests\Nutrition\StoreNutritionPlanRequest;

final readonly class NutritionPlanDTO
{
    public function __construct(
        public int $organizationId,
        public int $patientId,
        public int $createdByUserId,
        public string $title,
        public string $startsOn,
        public string $endsOn,
        public ?float $targetKcalDaily,
        public ?array $targetMacros,
        public ?string $notes,
        public array $days = [],
    ) {}

    public static function fromRequest(StoreNutritionPlanRequest $request, int $organizationId): self
    {
        $v = $request->validated();

        return new self(
            organizationId: $organizationId,
            patientId: $v['patient_id'],
            createdByUserId: $request->user()->id,
            title: $v['title'],
            startsOn: $v['starts_on'],
            endsOn: $v['ends_on'],
            targetKcalDaily: $v['target_kcal_daily'] ?? null,
            targetMacros: $v['target_macros'] ?? null,
            notes: $v['notes'] ?? null,
            days: $v['days'] ?? [],
        );
    }

    public function toPlanAttributes(): array
    {
        return [
            'organization_id' => $this->organizationId,
            'patient_id' => $this->patientId,
            'created_by_user_id' => $this->createdByUserId,
            'title' => $this->title,
            'target_kcal_daily' => $this->targetKcalDaily,
            'target_macros' => $this->targetMacros,
            'starts_on' => $this->startsOn,
            'ends_on' => $this->endsOn,
            'notes' => $this->notes,
        ];
    }
}
