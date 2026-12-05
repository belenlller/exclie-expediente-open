<?php

namespace App\Http\Controllers\Nutrition;

use App\Http\Controllers\Controller;
use App\Models\NutritionFood;
use App\Models\NutritionFoodPortion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NutritionFoodPortionController extends Controller
{
    public function index(Request $request, NutritionFood $food): JsonResponse
    {
        $this->authorizeAccess($request, $food);

        $portions = $food->portions()->orderBy('sort_order')->orderBy('id')->get();

        return response()->json($portions);
    }

    public function store(Request $request, NutritionFood $food): JsonResponse
    {
        $this->authorizeAccess($request, $food);

        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'qty' => ['required', 'numeric', 'min:0.001'],
            'unit' => ['nullable', 'string', 'max:20'],
            'grams_equivalent' => ['required', 'numeric', 'min:0.01'],
            'is_default' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);

        if (! empty($data['is_default'])) {
            $food->portions()->update(['is_default' => false]);
        }

        $portion = $food->portions()->create($data);

        return response()->json($portion, 201);
    }

    public function update(Request $request, NutritionFood $food, NutritionFoodPortion $portion): JsonResponse
    {
        $this->authorizeAccess($request, $food);
        abort_unless((int) $portion->food_id === (int) $food->id, 404);

        $data = $request->validate([
            'label' => ['required', 'string', 'max:120'],
            'qty' => ['required', 'numeric', 'min:0.001'],
            'unit' => ['nullable', 'string', 'max:20'],
            'grams_equivalent' => ['required', 'numeric', 'min:0.01'],
            'is_default' => ['boolean'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:65535'],
        ]);

        if (! empty($data['is_default'])) {
            $food->portions()->whereKeyNot($portion->id)->update(['is_default' => false]);
        }

        $portion->update($data);

        return response()->json($portion);
    }

    public function destroy(Request $request, NutritionFood $food, NutritionFoodPortion $portion): JsonResponse
    {
        $this->authorizeAccess($request, $food);
        abort_unless((int) $portion->food_id === (int) $food->id, 404);

        $portion->delete();

        return response()->json(null, 204);
    }

    private function authorizeAccess(Request $request, NutritionFood $food): void
    {
        $orgId = (int) ($request->user()?->current_organization_id ?? 0);
        if ($orgId > 0 && $food->organization_id !== null) {
            abort_unless((int) $food->organization_id === $orgId, 404);
        }
    }
}
