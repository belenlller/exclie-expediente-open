<?php

namespace App\Http\Controllers\Nutrition;

use App\Http\Controllers\Controller;
use App\Http\Requests\NutritionRecipeRequest;
use App\Models\NutritionFood;
use App\Models\NutritionFoodPortion;
use App\Models\NutritionRecipe;
use App\Models\Organization;
use App\Domain\Nutrition\Services\Calculators\NutritionCalculator;
use App\Domain\Nutrition\Services\NutritionTeamScopeResolver;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NutritionRecipeController extends Controller
{
    public function __construct(
        private readonly NutritionCalculator $calculator,
        private readonly NutritionTeamScopeResolver $teamScope,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);

        $perPage = (int) $request->query('per_page', 30);
        if ($perPage < 1) {
            $perPage = 30;
        }
        if ($perPage > 100) {
            $perPage = 100;
        }

        $userIds = $this->teamScope->resolveUserIds($request->user(), $orgId);

        $recipes = NutritionRecipe::query()
            ->where('organization_id', $orgId)
            ->whereIn('created_by_user_id', $userIds)
            ->where('is_active', true)
            ->with([
                'items.food:id,organization_id,name,kcal,serving_size,serving_unit,family',
                'creator:id,name',
            ])
            ->orderByDesc('updated_at')
            ->paginate($perPage);

        return response()->json($recipes);
    }

    public function store(NutritionRecipeRequest $request): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $data = $request->validated();

        $recipe = DB::transaction(function () use ($data, $orgId, $request) {
            $recipe = NutritionRecipe::create([
                'organization_id' => $orgId,
                'name' => $data['name'],
                'meal_type' => $data['meal_type'] ?? null,
                'tags' => $data['tags'] ?? null,
                'instructions' => $data['instructions'] ?? null,
                'portions' => $data['portions'] ?? 1,
                'created_by_user_id' => $request->user()->id,
                'is_active' => true,
            ]);

            foreach ($data['items'] as $item) {
                $normalized = $this->normalizeItemForOrg($orgId, $item);
                $recipe->items()->create($normalized);
            }

            $this->calculator->recalculateRecipeTotals($recipe);

            return $recipe->fresh('items.food');
        });

        return response()->json($recipe, 201);
    }

    public function show(Request $request, NutritionRecipe $recipe): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeView($request, $recipe, $orgId);

        return response()->json($recipe->load('items.food'));
    }

    public function update(NutritionRecipeRequest $request, NutritionRecipe $recipe): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeMutate($request, $recipe, $orgId);

        $data = $request->validated();

        DB::transaction(function () use ($data, $recipe, $orgId) {
            $recipe->update([
                'name' => $data['name'],
                'meal_type' => $data['meal_type'] ?? null,
                'tags' => $data['tags'] ?? null,
                'instructions' => $data['instructions'] ?? null,
                'portions' => $data['portions'] ?? 1,
            ]);

            $recipe->items()->delete();
            foreach ($data['items'] as $item) {
                $normalized = $this->normalizeItemForOrg($orgId, $item);
                $recipe->items()->create($normalized);
            }

            $this->calculator->recalculateRecipeTotals($recipe);
        });

        return response()->json($recipe->fresh('items.food'));
    }

    public function destroy(Request $request, NutritionRecipe $recipe): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeMutate($request, $recipe, $orgId);

        $recipe->update(['is_active' => false]);

        return response()->json(null, 204);
    }

    private function authorizeView(Request $request, NutritionRecipe $recipe, int $orgId): void
    {
        abort_unless((int) $recipe->organization_id === $orgId, 404);

        if ($request->user()?->hasRole('Super Admin')) {
            return;
        }

        $userIds = $this->teamScope->resolveUserIds($request->user(), $orgId);
        abort_unless(in_array((int) $recipe->created_by_user_id, $userIds, true), 404);
    }

    private function authorizeMutate(Request $request, NutritionRecipe $recipe, int $orgId): void
    {
        abort_unless((int) $recipe->organization_id === $orgId, 404);

        if ($request->user()?->hasRole('Super Admin')) {
            return;
        }

        abort_unless((int) $recipe->created_by_user_id === (int) $request->user()->id, 403, 'Solo el creador puede modificar esta receta.');
    }

    private function normalizeItemForOrg(int $orgId, array $item): array
    {
        $food = NutritionFood::query()->whereKey($item['food_id'])->firstOrFail();
        abort_unless((int) $food->organization_id === $orgId, 422);

        $portionId = $item['portion_id'] ?? null;
        $portion = null;
        if ($portionId) {
            $portion = NutritionFoodPortion::query()->whereKey($portionId)->firstOrFail();
            abort_unless((int) $portion->food_id === (int) $food->id, 422);
        }

        $qty = (float) $item['quantity'];
        $unit = $item['unit'] ?? null;
        $grams = isset($item['grams']) ? (float) $item['grams'] : null;

        if ($portion) {
            $grams = round($qty * (float) $portion->grams_equivalent, 2);
        } elseif ($grams === null && is_string($unit)) {
            $u = strtolower(trim($unit));
            if (in_array($u, ['g', 'gram', 'grams', 'gr'], true)) {
                $grams = round($qty, 2);
            }
        }

        return [
            'food_id' => $food->id,
            'portion_id' => $portion?->id,
            'quantity' => $qty,
            'unit' => $unit,
            'grams' => $grams,
            'notes' => $item['notes'] ?? null,
        ];
    }

    private function requireOrgAndEnabled(Request $request): int
    {
        $orgId = (int) ($request->user()?->current_organization_id ?? 0);
        abort_unless($orgId > 0, 403);

        if ($request->user()?->hasRole('Super Admin')) {
            return $orgId;
        }

        $org = Organization::query()->find($orgId);
        abort_unless($org && (bool) ($org->diets_enabled ?? false), 403);

        return $orgId;
    }
}
