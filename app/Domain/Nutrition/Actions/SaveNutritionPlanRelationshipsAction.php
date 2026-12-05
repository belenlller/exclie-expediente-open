<?php

namespace App\Domain\Nutrition\Actions;

use App\Domain\Nutrition\DTOs\NutritionPlanDTO;
use App\Models\NutritionPlan;

final class SaveNutritionPlanRelationshipsAction
{
    /**
     * Delete existing children and recreate from DTO data.
     * Used by both Create and Update actions.
     */
    public function execute(NutritionPlan $plan, NutritionPlanDTO $dto, bool $replaceExisting = false): void
    {
        if ($replaceExisting) {
            $this->deleteExistingChildren($plan);
        }

        foreach ($dto->days as $dayData) {
            $day = $plan->days()->create([
                'day_date' => $dayData['day_date'],
                'day_of_week' => $dayData['day_of_week'],
            ]);

            foreach ($dayData['meals'] ?? [] as $mealData) {
                $meal = $day->meals()->create([
                    'meal_code' => $mealData['meal_code'],
                    'scheduled_time' => $mealData['scheduled_time'] ?? null,
                ]);

                foreach ($mealData['items'] ?? [] as $itemData) {
                    $meal->items()->create($itemData);
                }
            }
        }
    }

    private function deleteExistingChildren(NutritionPlan $plan): void
    {
        $plan->days()->each(function ($day) {
            $day->meals()->each(fn ($meal) => $meal->items()->delete());
            $day->meals()->delete();
        });
        $plan->days()->delete();
    }
}
