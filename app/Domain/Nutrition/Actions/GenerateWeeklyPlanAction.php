<?php

namespace App\Domain\Nutrition\Actions;

use App\Domain\Nutrition\Services\Calculators\NutritionCalculator;
use App\Domain\Nutrition\Services\GeminiChefService;
use App\Domain\Nutrition\Services\NutritionTemplateService;
use App\Models\NutritionFood;
use App\Models\NutritionPlan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class GenerateWeeklyPlanAction
{
    private ?array $lastChefUsage = null;

    private ?string $lastChefModel = null;

    public function __construct(
        private GenerateAiRecipeAction $recipeAction,
        private NutritionCalculator $calculator,
        private NutritionTemplateService $templateService,
    ) {}

    public function execute(
        int $orgId,
        int $userId,
        ?string $title = null,
        ?string $startsOn = null,
        ?string $endsOn = null,
        ?int $targetKcal = null,
        ?string $notes = null,
        ?array $recipeIds = null,
        ?int $patientId = null,
        ?\Closure $onImageProgress = null,
    ): NutritionPlan {
        abort_unless(GeminiChefService::isConfigured(), 503, 'Gemini API no está configurada.');

        $ingredientNames = NutritionFood::query()
            ->where('organization_id', $orgId)
            ->where('created_by_user_id', $userId)
            ->where('is_active', true)
            ->pluck('name')
            ->toArray();

        abort_if(empty($ingredientNames), 422, 'No hay ingredientes registrados.');

        // Calculate days from date range
        $start = $startsOn ? Carbon::parse($startsOn) : Carbon::now()->next(Carbon::MONDAY);
        $end = $endsOn ? Carbon::parse($endsOn) : $start->copy()->addDays(6);
        $numDays = (int) $start->diffInDays($end) + 1;
        $numDays = max(1, min($numDays, 30));

        // Build extra instructions for AI
        $extraInstructions = '';
        if ($targetKcal) {
            $extraInstructions .= " Objetivo calórico diario: {$targetKcal} kcal.";
        }
        if ($notes) {
            $extraInstructions .= " Notas/restricciones del médico: {$notes}";
        }

        $chef = new GeminiChefService;
        $result = $chef->generateWeeklyPlan($ingredientNames, $numDays, $extraInstructions);
        $this->lastChefUsage = $chef->getLastUsage();
        $this->lastChefModel = $chef->getLastUsedModel();

        $planTitle = $title ?: 'Plan IA - '.$start->format('Y-m-d');

        $plan = DB::transaction(function () use ($result, $orgId, $userId, $start, $end, $planTitle, $targetKcal, $patientId) {
            $plan = NutritionPlan::create([
                'organization_id' => $orgId,
                'created_by_user_id' => $userId,
                'patient_id' => $patientId,
                'title' => $planTitle,
                'starts_on' => $start->toDateString(),
                'ends_on' => $end->toDateString(),
                'target_kcal_daily' => $targetKcal,
            ]);

            foreach ($result['days'] ?? [] as $dayData) {
                $dayDate = $start->copy()->addDays(($dayData['day_of_week'] ?? 1) - 1);

                $planDay = $plan->days()->create([
                    'day_date' => $dayDate->toDateString(),
                    'day_of_week' => $dayData['day_of_week'] ?? 1,
                ]);

                foreach ($dayData['meals'] ?? [] as $mealData) {
                    $planMeal = $planDay->meals()->create([
                        'meal_code' => $mealData['meal_code'] ?? 'comida',
                        'scheduled_time' => $mealData['scheduled_time'] ?? null,
                    ]);

                    $recipe = $this->recipeAction->createRecipeFromAiResult(
                        $mealData,
                        $orgId,
                        $userId,
                        $mealData['meal_code'] ?? null,
                        ['plan-semanal'],
                    );

                    $this->recipeAction->attachIngredients($recipe, $mealData['ingredients'] ?? [], $orgId);
                    $this->calculator->recalculateRecipeTotals($recipe);

                    $planMeal->items()->create([
                        'item_type' => 'recipe',
                        'recipe_id' => $recipe->id,
                        'quantity' => 1,
                        'unit' => 'porción',
                    ]);
                }
            }

            $this->calculator->recalculatePlanTotals($plan);

            return $plan->fresh('days.meals.items.recipe');
        }, attempts: 3);

        $billingUser = User::find($userId);
        $this->generateImagesForPlan($plan, $onImageProgress, $billingUser);
        $this->autoSaveAsTemplate($plan);

        return $plan->fresh('days.meals.items.recipe');
    }

    public function getLastChefUsage(): ?array
    {
        return $this->lastChefUsage;
    }

    public function getLastChefModel(): ?string
    {
        return $this->lastChefModel;
    }

    private function generateImagesForPlan(NutritionPlan $plan, ?\Closure $onProgress = null, ?User $billingUser = null): void
    {
        $recipes = $plan->days
            ->flatMap(fn ($day) => $day->meals)
            ->flatMap(fn ($meal) => $meal->items)
            ->pluck('recipe')
            ->filter()
            ->unique('id')
            ->values();

        $total = $recipes->count();
        $current = 0;
        foreach ($recipes as $recipe) {
            $current++;
            if ($onProgress) {
                $onProgress($current, $total, (string) $recipe->name);
            }
            $this->recipeAction->generateRecipeImage($recipe, [], $billingUser);
            usleep(500_000); // 0.5s entre llamadas para respetar rate limits
        }
    }

    private function autoSaveAsTemplate(NutritionPlan $plan): void
    {
        try {
            $kcal = $plan->target_kcal_daily ?? 'Custom';
            $name = "IA - Plan 7D - {$kcal}kcal - ".now()->format('d/m/Y');

            $this->templateService->createTemplateFromPlan(
                plan: $plan,
                customName: $name,
                isPublic: true,
            );

            Log::info('Auto-template created from AI plan', ['plan_id' => $plan->id]);
        } catch (\Exception $e) {
            Log::error('Auto-template creation failed', [
                'plan_id' => $plan->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
