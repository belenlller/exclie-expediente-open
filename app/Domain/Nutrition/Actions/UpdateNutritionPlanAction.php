<?php

namespace App\Domain\Nutrition\Actions;

use App\Domain\Nutrition\DTOs\NutritionPlanDTO;
use App\Domain\Nutrition\Services\Calculators\NutritionCalculator;
use App\Models\NutritionPlan;
use Illuminate\Support\Facades\DB;

final class UpdateNutritionPlanAction
{
    public function __construct(
        private readonly SaveNutritionPlanRelationshipsAction $saveRelationships,
        private readonly NutritionCalculator $calculator,
    ) {}

    public function execute(NutritionPlan $plan, NutritionPlanDTO $dto): NutritionPlan
    {
        return DB::transaction(function () use ($plan, $dto) {
            $plan->update([
                'title' => $dto->title,
                'target_kcal_daily' => $dto->targetKcalDaily,
                'target_macros' => $dto->targetMacros,
                'starts_on' => $dto->startsOn,
                'ends_on' => $dto->endsOn,
                'notes' => $dto->notes,
            ]);

            $this->saveRelationships->execute($plan, $dto, replaceExisting: true);

            $this->calculator->recalculatePlanTotals($plan);

            return $plan;
        }, attempts: 3);
    }
}
