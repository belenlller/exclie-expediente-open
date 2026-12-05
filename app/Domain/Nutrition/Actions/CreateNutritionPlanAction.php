<?php

namespace App\Domain\Nutrition\Actions;

use App\Domain\Nutrition\DTOs\NutritionPlanDTO;
use App\Domain\Nutrition\Services\Calculators\NutritionCalculator;
use App\Models\NutritionPlan;
use App\Models\Patient;
use Illuminate\Support\Facades\DB;

final class CreateNutritionPlanAction
{
    public function __construct(
        private readonly SaveNutritionPlanRelationshipsAction $saveRelationships,
        private readonly NutritionCalculator $calculator,
    ) {}

    public function execute(NutritionPlanDTO $dto): NutritionPlan
    {
        $patient = Patient::query()->findOrFail($dto->patientId);
        abort_unless((int) $patient->organization_id === $dto->organizationId, 404);

        return DB::transaction(function () use ($dto) {
            $plan = NutritionPlan::create($dto->toPlanAttributes());

            $this->saveRelationships->execute($plan, $dto);

            $this->calculator->recalculatePlanTotals($plan);

            return $plan;
        }, attempts: 3);
    }
}
