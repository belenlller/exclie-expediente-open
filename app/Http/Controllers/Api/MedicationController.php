<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\Api\StoreMedicationRequest;
use App\Http\Requests\Api\UpdateMedicationRequest;
use App\Models\Medication;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * MedicationController - API para el Vademécum Visual ("Exclie Smart")
 *
 * Permite búsqueda de medicamentos y gestión del catálogo
 */
class MedicationController extends Controller
{
    /**
     * Listar/búsqueda de medicamentos (para autocompletado en recetas)
     * GET /api/medications?search=tempra&limit=10
     */
    public function index(Request $request): JsonResponse
    {
        // Búsqueda por término via Scout o listado simple
        if ($request->has('search') && strlen($request->input('search')) >= 2) {
            $search = $request->input('search');
            $scoutQuery = Medication::search($search)
                ->where('is_active', true);

            if ($request->has('organization_id')) {
                $scoutQuery->where('organization_id', $request->input('organization_id'));
            }

            $limit = min($request->input('limit', 20), 50);
            $medications = $scoutQuery->take($limit)->get();
        } else {
            $query = Medication::active();

            if ($request->has('organization_id')) {
                $query->where('organization_id', $request->input('organization_id'));
            }

            $limit = min($request->input('limit', 20), 50);
            $medications = $query->limit($limit)->get();
        }

        return response()->json([
            'data' => $medications->map(fn ($med) => [
                'id' => $med->id,
                'commercial_name' => $med->commercial_name,
                'generic_name' => $med->generic_name,
                'presentation' => $med->presentation,
                'concentration' => $med->concentration,
                'image_url' => $med->image_url,
                'laboratory' => $med->laboratory,
                'source' => $med->source,
                'controlled_group' => $med->controlled_group,
            ]),
            'meta' => [
                'total' => $medications->count(),
                'search' => $request->input('search'),
            ],
        ]);
    }

    /**
     * Mostrar detalle de un medicamento
     * GET /api/medications/{id}
     */
    public function show(Medication $medication): JsonResponse
    {
        return response()->json([
            'data' => [
                'id' => $medication->id,
                'commercial_name' => $medication->commercial_name,
                'generic_name' => $medication->generic_name,
                'presentation' => $medication->presentation,
                'concentration' => $medication->concentration,
                'notes' => $medication->notes,
                'image_url' => $medication->image_url,
                'laboratory' => $medication->laboratory,
                'source' => $medication->source,
                'tags' => $medication->tags,
                'is_active' => $medication->is_active,
            ],
        ]);
    }

    /**
     * Crear nuevo medicamento
     * POST /api/medications
     */
    public function store(StoreMedicationRequest $request): JsonResponse
    {
        $validated = $request->validated();

        $medication = Medication::create([
            'name' => $validated['commercial_name'],
            'generic_name' => $validated['generic_name'] ?? null,
            'presentation' => $validated['presentation'] ?? null,
            'concentration' => $validated['concentration'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'image_url' => $validated['image_url'] ?? null,
            'laboratory' => $validated['laboratory'] ?? null,
            'tags' => $validated['tags'] ?? [],
            'source' => 'manual',
            'is_active' => true,
            'organization_id' => $validated['organization_id'],
            'created_by_user_id' => Auth::id(),
        ]);

        // 🧠 AUTO-IMAGE: Try to find an image if none provided
        if (empty($medication->image_url)) {
            try {
                $imageService = app(\App\Domain\Clinical\Services\MedicationImageService::class);
                $imageUrl = $imageService->findImage($medication->name);
                if ($imageUrl) {
                    $medication->update(['image_url' => $imageUrl, 'source' => 'google_images']);
                }
            } catch (\Exception $e) {
                // Silently fail to not block creation
            }
        }

        return response()->json([
            'message' => 'Medicamento creado exitosamente',
            'data' => [
                'id' => $medication->id,
                'commercial_name' => $medication->commercial_name,
                'generic_name' => $medication->generic_name,
            ],
        ], 201);
    }

    /**
     * Actualizar medicamento
     * PUT /api/medications/{id}
     */
    public function update(UpdateMedicationRequest $request, Medication $medication): JsonResponse
    {
        $validated = $request->validated();

        // Si viene commercial_name, mapear a name
        if (isset($validated['commercial_name'])) {
            $validated['name'] = $validated['commercial_name'];
            unset($validated['commercial_name']);
        }

        $medication->update($validated);

        return response()->json([
            'message' => 'Medicamento actualizado exitosamente',
            'data' => [
                'id' => $medication->id,
                'commercial_name' => $medication->commercial_name,
            ],
        ]);
    }

    /**
     * Buscar medicamentos para autocompletado (endpoint optimizado)
     * GET /api/medications/autocomplete?term=paracet
     */
    public function autocomplete(Request $request, \App\Domain\Clinical\Services\MedicationSearchService $search): JsonResponse
    {
        // Support 'q' (from PrimeVue/Frontend) or 'term' (standard). Scout con fallback a BD (regla 7).
        $mapped = $search->autocomplete(
            (string) ($request->input('q') ?? $request->input('term', '')),
            (int) ($request->user()->current_organization_id ?? 0),
            $request->user()?->id,
        );

        return response()->json([
            'data' => $mapped,
            'medications' => $mapped, // Frontend legacy support
        ]);
    }

    /**
     * Obtener fuentes disponibles para el Vademécum
     * GET /api/medications/sources
     */
    public function sources(): JsonResponse
    {
        return response()->json([
            'data' => Medication::sources(),
        ]);
    }
}
