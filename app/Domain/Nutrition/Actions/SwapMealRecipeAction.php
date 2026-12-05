<?php

namespace App\Domain\Nutrition\Actions;

use App\Domain\Nutrition\Services\Calculators\NutritionCalculator;
use App\Models\NutritionPlanMeal;
use App\Models\NutritionRecipe;
use Illuminate\Support\Facades\DB;

final class SwapMealRecipeAction
{
    public function __construct(
        private NutritionCalculator $calculator,
    ) {}

    public function execute(NutritionPlanMeal $meal, NutritionRecipe $recipe): void
    {
        DB::transaction(function () use ($meal, $recipe) {
            $meal->items()->delete();

            $meal->items()->create([
                'item_type' => 'recipe',
                'recipe_id' => $recipe->id,
                'quantity' => 1,
                'unit' => 'porción',
            ]);

            $plan = $meal->day->plan;
            $this->calculator->recalculatePlanTotals($plan);
        }, attempts: 3);
    }
}
