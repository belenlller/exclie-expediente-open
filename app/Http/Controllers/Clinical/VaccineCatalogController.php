<?php

namespace App\Http\Controllers\Clinical;

use App\Models\VaccineCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VaccineCatalogController extends ClinicalBaseController
{
    /**
     * Search vaccines from the catalog (official + organization custom).
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'nullable|string|max:255',
            'limit' => 'nullable|integer|min:1|max:50',
        ]);

        $query = $request->input('q', '');
        $limit = $request->input('limit', 30);
        $orgId = $this->currentOrganizationId();

        $vaccines = VaccineCatalog::query()
            ->active()
            ->accessibleBy($orgId)
            ->when($query, function ($q) use ($query) {
                // Multi-word: cada token debe aparecer en al menos una de las columnas.
                $tokens = preg_split('/\s+/', trim($query), -1, PREG_SPLIT_NO_EMPTY);
                foreach ($tokens as $token) {
                    $q->where(function ($sq) use ($token) {
                        $sq->where('name', 'like', "%{$token}%")
                           ->orWhere('code', 'like', "%{$token}%")
                           ->orWhere('manufacturer', 'like', "%{$token}%");
                    });
                }
            })
            ->orderBy('is_custom')
            ->orderBy('name')
            ->limit($limit)
            ->get(['id', 'name', 'code', 'manufacturer', 'description', 'is_custom']);

        return response()->json([
            'vaccines' => $vaccines,
            'count' => $vaccines->count(),
        ]);
    }

    /**
     * Store a new custom vaccine in the catalog.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'manufacturer' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
        ]);

        $orgId = $this->currentOrganizationId();

        $vaccine = VaccineCatalog::create([
            'name' => $validated['name'],
            'code' => $validated['code'] ?? null,
            'manufacturer' => $validated['manufacturer'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_custom' => true,
            'created_by_user_id' => auth()->id(),
            'organization_id' => $orgId,
        ]);

        return response()->json([
            'success' => true,
            'vaccine' => $vaccine,
            'message' => 'Vacuna agregada al catálogo exitosamente.',
        ], 201);
    }

    /**
     * Update a custom vaccine in the catalog.
     */
    public function update(Request $request, VaccineCatalog $vaccineCatalog): JsonResponse
    {
        $orgId = $this->currentOrganizationId();

        // Only allow editing custom vaccines from the same organization
        abort_unless(
            $vaccineCatalog->is_custom && (int) $vaccineCatalog->organization_id === $orgId,
            403,
            'Solo puedes editar vacunas personalizadas de tu organización.'
        );

        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'code' => 'nullable|string|max:50',
            'manufacturer' => 'nullable|string|max:255',
            'description' => 'nullable|string|max:1000',
            'is_active' => 'nullable|boolean',
        ]);

        $vaccineCatalog->update($validated);

        return response()->json([
            'success' => true,
            'vaccine' => $vaccineCatalog->fresh(),
            'message' => 'Vacuna actualizada exitosamente.',
        ]);
    }

    /**
     * Deactivate a custom vaccine (soft disable, not delete).
     */
    public function destroy(VaccineCatalog $vaccineCatalog): JsonResponse
    {
        $orgId = $this->currentOrganizationId();

        abort_unless(
            $vaccineCatalog->is_custom && (int) $vaccineCatalog->organization_id === $orgId,
            403,
            'Solo puedes desactivar vacunas personalizadas de tu organización.'
        );

        $vaccineCatalog->update(['is_active' => false]);

        return response()->json([
            'success' => true,
            'message' => 'Vacuna desactivada del catálogo.',
        ]);
    }
}
