<?php

namespace App\Domain\Nutrition\Actions;

use App\Domain\AiProxy\Enums\AiFeature;
use App\Domain\AiProxy\Services\AiUsageTracker;
use App\Domain\Nutrition\Services\Calculators\NutritionCalculator;
use App\Domain\Nutrition\Services\GeminiChefService;
use App\Domain\Nutrition\Services\GoogleImagenService;
use App\Models\NutritionFood;
use App\Models\NutritionRecipe;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

final class GenerateAiRecipeAction
{
    private ?array $lastChefUsage = null;

    private ?string $lastChefModel = null;

    public function __construct(
        private NutritionCalculator $calculator,
        private GoogleImagenService $imagenService,
        private AiUsageTracker $usageTracker,
    ) {}

    public function execute(int $orgId, int $userId, ?array $foodIds, ?string $mealType): NutritionRecipe
    {
        abort_unless(GeminiChefService::isConfigured(), 503, 'Gemini API no está configurada.');

        $query = NutritionFood::query()
            ->where('organization_id', $orgId)
            ->where('is_active', true);

        if (is_array($foodIds) && count($foodIds) > 0) {
            $query->whereIn('id', $foodIds);
        }

        $ingredientNames = $query->pluck('name')->toArray();
        abort_if(empty($ingredientNames), 422, 'No hay ingredientes seleccionados.');

        $chef = new GeminiChefService;
        $result = $chef->generate($ingredientNames, $mealType);
        $this->lastChefUsage = $chef->getLastUsage();
        $this->lastChefModel = $chef->getLastUsedModel();

        $recipe = DB::transaction(function () use ($result, $orgId, $userId, $mealType) {
            $recipe = $this->createRecipeFromAiResult($result, $orgId, $userId, $mealType);
            $this->attachIngredients($recipe, $result['ingredients'] ?? [], $orgId);
            $this->calculator->recalculateRecipeTotals($recipe);

            return $recipe->fresh('items.food');
        }, attempts: 3);

        $this->generateRecipeImage($recipe, $result['ingredients'] ?? []);

        return $recipe->fresh();
    }

    public function getLastChefUsage(): ?array
    {
        return $this->lastChefUsage;
    }

    public function getLastChefModel(): ?string
    {
        return $this->lastChefModel;
    }

    /**
     * Crea un NutritionRecipe a partir del resultado de IA.
     * Reutilizado por GenerateWeeklyPlanAction.
     */
    public function createRecipeFromAiResult(array $result, int $orgId, int $userId, ?string $mealType, array $extraTags = []): NutritionRecipe
    {
        $steps = $result['steps'] ?? [];
        $instructions = is_array($steps) ? implode("\n", array_map(
            fn ($step, $i) => ($i + 1).'. '.$step,
            $steps,
            array_keys($steps)
        )) : ($result['instructions'] ?? '');

        return NutritionRecipe::create([
            'organization_id' => $orgId,
            'name' => $result['name'] ?? $result['recipe_name'] ?? 'Receta IA',
            'meal_type' => $mealType ?? $result['meal_code'] ?? $result['meal_type'] ?? null,
            'instructions' => $instructions,
            'portions' => $result['portions'] ?? 1,
            'tags' => array_merge(['ia-generada'], $extraTags),
            'created_by_user_id' => $userId,
            'is_active' => true,
        ]);
    }

    /**
     * Vincula ingredientes de IA a una receta existente.
     * Reutilizado por GenerateWeeklyPlanAction.
     */
    public function attachIngredients(NutritionRecipe $recipe, array $ingredients, int $orgId): void
    {
        foreach ($ingredients as $item) {
            $food = NutritionFood::query()
                ->where('organization_id', $orgId)
                ->where('is_active', true)
                ->whereRaw('LOWER(name) = ?', [mb_strtolower($item['name'] ?? '')])
                ->first();

            if (! $food) {
                continue;
            }

            $recipe->items()->create([
                'food_id' => $food->id,
                'quantity' => $item['quantity'] ?? 100,
                'unit' => $item['unit'] ?? 'g',
                'grams' => $item['grams'] ?? $item['quantity'] ?? 100,
                'notes' => null,
            ]);
        }
    }

    /**
     * Genera imagen IA del platillo y la guarda en la receta.
     * No bloquea si falla — la receta se crea sin imagen.
     *
     * $billingUser permite cobrar correctamente cuando se ejecuta desde un
     * queue job (donde auth()->user() es null). Si es null, se intenta
     * resolver desde auth() y si tampoco hay, no se cobra (pero se loguea).
     */
    public function generateRecipeImage(NutritionRecipe $recipe, array $ingredients, ?User $billingUser = null): void
    {
        try {
            $ingredientNames = collect($ingredients)->pluck('name')->filter()->toArray();
            if (empty($ingredientNames)) {
                $ingredientNames = $recipe->items()->with('food')->get()
                    ->pluck('food.name')->filter()->toArray();
            }

            if (empty($ingredientNames)) {
                return;
            }

            $isSnack = in_array($recipe->meal_type, ['colacion1', 'colacion2']);
            $imageUrl = $this->imagenService->generateImage($recipe->name, $ingredientNames, $isSnack);

            if (! $imageUrl) {
                return;
            }

            $recipe->update(['image_url' => $imageUrl]);

            // Tracking de créditos — fail-safe, nunca bloquea la entrega de la imagen.
            try {
                $user = $billingUser ?? auth()->user();
                if (! ($user instanceof User)) {
                    // Last-resort: bill the recipe creator. Without a user we cannot charge.
                    if ($recipe->created_by_user_id) {
                        $user = User::find($recipe->created_by_user_id);
                    }
                }
                if (! ($user instanceof User)) {
                    Log::warning('AiUsageTracker: no billing user available for image', [
                        'recipe_id' => $recipe->id,
                    ]);

                    return;
                }

                $usage = $this->imagenService->getLastUsage();
                if ($usage && $usage['totalTokenCount'] > 0) {
                    // Charge by real token usage reported by Gemini.
                    $this->usageTracker->trackGeminiUsage(
                        user: $user,
                        usageData: [
                            'promptTokenCount' => $usage['promptTokenCount'],
                            // Include thinking tokens with the candidates so they're billed too.
                            'candidatesTokenCount' => $usage['candidatesTokenCount'] + $usage['thoughtsTokenCount'],
                        ],
                        feature: AiFeature::IMAGEN_GENERACION,
                        modelString: $this->imagenService->getModel(),
                        context: "receta:{$recipe->id}",
                    );
                } else {
                    // Fallback: bill a fixed unit if we somehow lost the usage payload.
                    $this->usageTracker->trackFixedUsage(
                        user: $user,
                        feature: AiFeature::IMAGEN_GENERACION,
                        modelSlug: $this->imagenService->getModel(),
                        units: 1,
                        context: "receta:{$recipe->id}",
                    );
                }
            } catch (\Throwable $e) {
                Log::warning('AiUsageTracker: no se pudo registrar consumo de imagen', [
                    'recipe_id' => $recipe->id,
                    'error' => $e->getMessage(),
                ]);
            }
        } catch (\Exception $e) {
            Log::warning('No se pudo generar imagen para receta', [
                'recipe_id' => $recipe->id,
                'error' => $e->getMessage(),
            ]);
        }
    }
}
