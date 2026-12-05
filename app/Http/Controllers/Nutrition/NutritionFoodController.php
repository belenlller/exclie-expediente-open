<?php

namespace App\Http\Controllers\Nutrition;

use App\Domain\Nutrition\Services\AiIngredientExtractorService;
use App\Domain\Nutrition\Services\NutritionTeamScopeResolver;
use App\Http\Controllers\Controller;
use App\Http\Requests\NutritionFoodRequest;
use App\Models\NutritionFood;
use App\Models\Organization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NutritionFoodController extends Controller
{
    public function __construct(
        private readonly NutritionTeamScopeResolver $teamScope,
        private readonly AiIngredientExtractorService $extractor,
    ) {}

    public function index(Request $request): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);

        $perPage = (int) $request->query('per_page', 50);
        if ($perPage < 1) {
            $perPage = 50;
        }
        if ($perPage > 200) {
            $perPage = 200;
        }

        $query = trim((string) $request->query('q', ''));
        $userIds = $this->teamScope->resolveUserIds($request->user(), $orgId);

        $foods = NutritionFood::query()
            ->where('organization_id', $orgId)
            // Visible: created by self/team OR system catalog (creator NULL).
            ->where(function ($q) use ($userIds) {
                $q->whereIn('created_by_user_id', $userIds)
                    ->orWhereNull('created_by_user_id');
            })
            ->where('is_active', true)
            ->when($query !== '', function ($q) use ($query) {
                $q->where('name', 'like', '%'.$query.'%');
            })
            ->with([
                'portions' => fn ($q) => $q->orderBy('sort_order')->orderBy('id'),
                'creator:id,name',
            ])
            ->orderBy('name')
            ->paginate($perPage);

        return response()->json($foods);
    }

    public function store(NutritionFoodRequest $request): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);

        $data = $request->validated();
        $data['created_by_user_id'] = $request->user()->id;
        $data['organization_id'] = $orgId;

        // Default to per-100g convention when not provided.
        $data['serving_size'] = $data['serving_size'] ?? 100;
        $data['serving_unit'] = $data['serving_unit'] ?? 'g';

        $food = NutritionFood::create($data);

        return response()->json($food->load('portions'), 201);
    }

    public function show(Request $request, NutritionFood $food): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeView($request, $food, $orgId);

        return response()->json($food->load('portions'));
    }

    public function update(NutritionFoodRequest $request, NutritionFood $food): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeMutate($request, $food, $orgId);

        $food->update($request->validated());

        return response()->json($food->fresh('portions'));
    }

    public function destroy(Request $request, NutritionFood $food): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);
        $this->authorizeMutate($request, $food, $orgId);

        $food->update(['is_active' => false]);

        return response()->json(null, 204);
    }

    /**
     * Bulk soft-delete (is_active=false). Only deactivates foods the user owns
     * and that belong to the current org. Silently skips others. Super Admin
     * can deactivate any in the org.
     */
    public function bulkDeactivate(Request $request): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);

        $validated = $request->validate([
            'food_ids' => 'required|array|min:1|max:500',
            'food_ids.*' => 'integer',
        ]);

        $isAdmin = (bool) $request->user()?->hasRole('Super Admin');
        $query = NutritionFood::query()
            ->where('organization_id', $orgId)
            ->whereIn('id', $validated['food_ids'])
            ->where('is_active', true);
        if (! $isAdmin) {
            $query->where('created_by_user_id', $request->user()->id);
        }

        $deactivated = $query->update(['is_active' => false]);
        $skipped = count($validated['food_ids']) - $deactivated;

        return response()->json([
            'deactivated' => $deactivated,
            'skipped' => max(0, $skipped),
        ]);
    }

    /**
     * AI Import: receives a file (image/PDF/etc) and/or text, extracts ingredients
     * with Gemini, and creates them. Returns the list of created foods + previews.
     */
    public function aiImport(Request $request): JsonResponse
    {
        $orgId = $this->requireOrgAndEnabled($request);

        $validated = $request->validate([
            'text' => 'nullable|string|max:50000',
            'file' => 'nullable|file|max:20480',
            'preview_only' => 'nullable|boolean',
            'items' => 'nullable|array|max:500',
            'items.*.name' => 'required_with:items|string|max:255',
        ]);

        // Fast path: client already has the parsed items (from preview stage),
        // possibly filtered. Skip the Gemini call and persist directly.
        if (! empty($validated['items'])) {
            $items = $this->normalizePersistableItems($validated['items']);
            if (empty($items)) {
                return response()->json(['message' => 'No hay ingredientes válidos para importar.'], 422);
            }

            $created = $this->persistFoods($items, $orgId, $request->user()->id);

            return response()->json(['created' => $created, 'count' => count($created)]);
        }

        $text = $validated['text'] ?? null;
        $fileBase64 = null;
        $fileMime = null;

        if ($request->hasFile('file')) {
            $file = $request->file('file');
            $fileMime = $file->getMimeType() ?: $file->getClientMimeType();
            $fileBase64 = base64_encode(file_get_contents($file->getRealPath()));

            // Only allow safe mime types for Gemini multimodal input.
            $allowed = [
                'image/jpeg', 'image/jpg', 'image/png', 'image/webp', 'image/heic', 'image/heif',
                'application/pdf', 'text/plain',
            ];
            if (! in_array($fileMime, $allowed, true)) {
                return response()->json([
                    'message' => 'Tipo de archivo no soportado aún: '.$fileMime.'. Para Word/Excel/PowerPoint, expórtalo a PDF o pega el texto.',
                    'allowed' => $allowed,
                ], 422);
            }
        }

        if (empty($text) && empty($fileBase64)) {
            return response()->json(['message' => 'Debes enviar texto o un archivo.'], 422);
        }

        try {
            $items = $this->extractor->extract($text, $fileBase64, $fileMime);
        } catch (\Throwable $e) {
            \Log::error('NutritionFood aiImport: extractor failed', ['error' => $e->getMessage()]);

            return response()->json(['message' => 'No se pudieron extraer ingredientes: '.$e->getMessage()], 502);
        }

        if (empty($items)) {
            return response()->json(['created' => [], 'preview' => [], 'message' => 'La IA no identificó ingredientes en el contenido.']);
        }

        // Preview-only: return without persisting (let user confirm in UI).
        if ($validated['preview_only'] ?? false) {
            return response()->json(['preview' => $items]);
        }

        $created = $this->persistFoods($items, $orgId, $request->user()->id);

        return response()->json(['created' => $created, 'count' => count($created)]);
    }

    /**
     * Normalize an array of items coming from the client preview to the same shape
     * the extractor returns. Missing or invalid fields fall back to safe defaults.
     */
    private function normalizePersistableItems(array $items): array
    {
        $out = [];
        foreach ($items as $it) {
            if (! is_array($it) || empty($it['name'])) {
                continue;
            }
            $out[] = [
                'name' => trim((string) $it['name']),
                'family' => isset($it['family']) && $it['family'] !== '' ? (string) $it['family'] : null,
                'brand' => isset($it['brand']) && $it['brand'] !== '' ? (string) $it['brand'] : null,
                'serving_size' => isset($it['serving_size']) ? (float) $it['serving_size'] : 100.0,
                'serving_unit' => isset($it['serving_unit']) && is_string($it['serving_unit']) && $it['serving_unit'] !== '' ? $it['serving_unit'] : 'g',
                'kcal' => isset($it['kcal']) ? (float) $it['kcal'] : 0,
                'protein_g' => isset($it['protein_g']) ? (float) $it['protein_g'] : 0,
                'carbs_g' => isset($it['carbs_g']) ? (float) $it['carbs_g'] : 0,
                'fat_g' => isset($it['fat_g']) ? (float) $it['fat_g'] : 0,
                'fiber_g' => isset($it['fiber_g']) ? (float) $it['fiber_g'] : 0,
                'sodium_mg' => isset($it['sodium_mg']) ? (float) $it['sodium_mg'] : 0,
                'synonyms' => isset($it['synonyms']) && is_array($it['synonyms']) ? array_values(array_filter(array_map('strval', $it['synonyms']))) : null,
            ];
        }

        return $out;
    }

    private function persistFoods(array $items, int $orgId, int $userId): array
    {
        return DB::transaction(function () use ($items, $orgId, $userId) {
            $out = [];
            foreach ($items as $it) {
                $food = NutritionFood::create([
                    'organization_id' => $orgId,
                    'created_by_user_id' => $userId,
                    'name' => $it['name'],
                    'family' => $it['family'] ?: null,
                    'brand' => $it['brand'] ?: null,
                    'synonyms' => $it['synonyms'] ?: null,
                    'serving_size' => $it['serving_size'],
                    'serving_unit' => $it['serving_unit'],
                    'kcal' => $it['kcal'],
                    'protein_g' => $it['protein_g'],
                    'carbs_g' => $it['carbs_g'],
                    'fat_g' => $it['fat_g'],
                    'fiber_g' => $it['fiber_g'],
                    'sodium_mg' => $it['sodium_mg'],
                    'is_active' => true,
                ]);
                $out[] = $food->load('portions');
            }

            return $out;
        }, 3);
    }

    private function authorizeView(Request $request, NutritionFood $food, int $orgId): void
    {
        abort_unless((int) $food->organization_id === $orgId, 404);

        if ($request->user()?->hasRole('Super Admin')) {
            return;
        }

        // System catalog (creator NULL) is visible to anyone in the org.
        if ($food->created_by_user_id === null) {
            return;
        }

        $userIds = $this->teamScope->resolveUserIds($request->user(), $orgId);
        abort_unless(in_array((int) $food->created_by_user_id, $userIds, true), 404);
    }

    private function authorizeMutate(Request $request, NutritionFood $food, int $orgId): void
    {
        abort_unless((int) $food->organization_id === $orgId, 404);

        if ($request->user()?->hasRole('Super Admin')) {
            return;
        }

        // System catalog is read-only for non-admins.
        abort_if($food->created_by_user_id === null, 403, 'Los ingredientes del catálogo base no se pueden modificar.');

        abort_unless((int) $food->created_by_user_id === (int) $request->user()->id, 403, 'Solo el creador puede modificar este ingrediente.');
    }

    private function requireOrgAndEnabled(Request $request): int
    {
        $orgId = (int) ($request->user()?->current_organization_id ?? 0);
        abort_unless($orgId > 0, 403);

        // Super Admin bypasses the toggle.
        if ($request->user()?->hasRole('Super Admin')) {
            return $orgId;
        }

        $org = Organization::query()->find($orgId);
        abort_unless($org && (bool) ($org->diets_enabled ?? false), 403);

        return $orgId;
    }
}
