<?php

namespace App\Domain\Nutrition\Services\Calculators;

use App\Models\NutritionPlan;
use App\Models\NutritionRecipe;

class NutritionCalculator
{
    /**
     * Recalculate totals for a recipe based on its items.
     * Stores result in recipe->calculated_totals as JSON.
     */
    public function recalculateRecipeTotals(NutritionRecipe $recipe): array
    {
        $recipe->load('items.food');

        $totals = [
            'kcal' => 0,
            'protein_g' => 0,
            'carbs_g' => 0,
            'fat_g' => 0,
            'fiber_g' => 0,
            'sodium_mg' => 0,
        ];

        foreach ($recipe->items as $item) {
            $food = $item->food;
            if (! $food) {
                continue;
            }

            // Calculate ratio: item quantity / food serving size
            $servingSize = (float) ($food->serving_size ?: 1);
            $ratio = (float) $item->quantity / $servingSize;

            $totals['kcal'] += (float) $food->kcal * $ratio;
            $totals['protein_g'] += (float) $food->protein_g * $ratio;
            $totals['carbs_g'] += (float) $food->carbs_g * $ratio;
            $totals['fat_g'] += (float) $food->fat_g * $ratio;
            $totals['fiber_g'] += (float) $food->fiber_g * $ratio;
            $totals['sodium_mg'] += (float) $food->sodium_mg * $ratio;
        }

        // Per portion
        $portions = max((float) $recipe->portions, 1);
        $perPortion = array_map(fn ($v) => round($v / $portions, 2), $totals);

        $result = [
            'total' => array_map(fn ($v) => round($v, 2), $totals),
            'per_portion' => $perPortion,
            'portions' => $portions,
        ];

        $recipe->update(['calculated_totals' => $result]);

        return $result;
    }

    /**
     * Recalculate totals cache for an entire nutrition plan (days, meals).
     */
    public function recalculatePlanTotals(NutritionPlan $plan): void
    {
        $plan->load('days.meals.items.recipe', 'days.meals.items.food');

        foreach ($plan->days as $day) {
            $dayTotals = $this->emptyTotals();

            foreach ($day->meals as $meal) {
                $mealTotals = $this->emptyTotals();

                foreach ($meal->items as $item) {
                    $itemMacros = $this->resolveItemMacros($item);
                    $mealTotals = $this->sumTotals($mealTotals, $itemMacros);
                }

                $meal->update(['totals_cache' => $mealTotals]);
                $dayTotals = $this->sumTotals($dayTotals, $mealTotals);
            }

            $day->update(['totals_cache' => $dayTotals]);
        }
    }

    /**
     * Resolve macros for a single plan item (recipe or food).
     */
    private function resolveItemMacros($item): array
    {
        $quantity = (float) ($item->quantity ?: 1);

        if ($item->item_type === 'recipe' && $item->recipe) {
            $totals = $item->recipe->calculated_totals;
            if (! $totals || ! isset($totals['per_portion'])) {
                return $this->emptyTotals();
            }
            $pp = $totals['per_portion'];

            return [
                'kcal' => round(($pp['kcal'] ?? 0) * $quantity, 2),
                'protein_g' => round(($pp['protein_g'] ?? 0) * $quantity, 2),
                'carbs_g' => round(($pp['carbs_g'] ?? 0) * $quantity, 2),
                'fat_g' => round(($pp['fat_g'] ?? 0) * $quantity, 2),
                'fiber_g' => round(($pp['fiber_g'] ?? 0) * $quantity, 2),
                'sodium_mg' => round(($pp['sodium_mg'] ?? 0) * $quantity, 2),
            ];
        }

        if ($item->item_type === 'food' && $item->food) {
            $food = $item->food;
            $servingSize = (float) ($food->serving_size ?: 1);
            $ratio = $quantity / $servingSize;

            return [
                'kcal' => round((float) $food->kcal * $ratio, 2),
                'protein_g' => round((float) $food->protein_g * $ratio, 2),
                'carbs_g' => round((float) $food->carbs_g * $ratio, 2),
                'fat_g' => round((float) $food->fat_g * $ratio, 2),
                'fiber_g' => round((float) $food->fiber_g * $ratio, 2),
                'sodium_mg' => round((float) $food->sodium_mg * $ratio, 2),
            ];
        }

        return $this->emptyTotals();
    }

    private function emptyTotals(): array
    {
        return ['kcal' => 0, 'protein_g' => 0, 'carbs_g' => 0, 'fat_g' => 0, 'fiber_g' => 0, 'sodium_mg' => 0];
    }

    private function sumTotals(array $a, array $b): array
    {
        return [
            'kcal' => round(($a['kcal'] ?? 0) + ($b['kcal'] ?? 0), 2),
            'protein_g' => round(($a['protein_g'] ?? 0) + ($b['protein_g'] ?? 0), 2),
            'carbs_g' => round(($a['carbs_g'] ?? 0) + ($b['carbs_g'] ?? 0), 2),
            'fat_g' => round(($a['fat_g'] ?? 0) + ($b['fat_g'] ?? 0), 2),
            'fiber_g' => round(($a['fiber_g'] ?? 0) + ($b['fiber_g'] ?? 0), 2),
            'sodium_mg' => round(($a['sodium_mg'] ?? 0) + ($b['sodium_mg'] ?? 0), 2),
        ];
    }
}
