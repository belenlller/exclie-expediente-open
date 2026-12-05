<?php

namespace App\Http\Controllers\Clinical;

use App\Domain\Clinical\Actions\SavePersonalDiagnosisAction;
use App\Domain\Clinical\DTOs\SavePersonalDiagnosisDTO;
use App\Domain\Clinical\Services\DiagnosisCodingService;
use App\Domain\Clinical\Services\MyDiagnosesService;
use App\Http\Requests\Clinical\SavePersonalDiagnosisRequest;
use App\Http\Requests\Clinical\SuggestDiagnosisCodesRequest;
use App\Models\MedicalCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MedicalCatalogController extends ClinicalBaseController
{
    /** Campos que viajan al buscador (los personales llevan su equivalencia CIE). */
    private const FIELDS = ['id', 'code', 'description', 'type', 'mapped_cie10_code', 'mapped_cie11_code'];

    /** Diagnósticos que el médico ya usó, del más usado al menos usado (filtra por texto si viene q). */
    public function mine(Request $request, MyDiagnosesService $myDiagnoses): JsonResponse
    {
        $request->validate(['q' => 'nullable|string|max:100', 'limit' => 'nullable|integer|min:1|max:30']);

        return response()->json([
            'results' => $myDiagnoses->for($request->user(), $request->input('q'), (int) $request->input('limit', 12)),
        ]);
    }

    /**
     * Search medical catalogs (CIE-10, CIE-11, and personal diagnoses)
     */
    public function search(Request $request): JsonResponse
    {
        $request->validate([
            'q' => 'required|string|min:2',
            'type' => 'nullable|in:CIE10,CIE11,PERSONAL,ALL',
            'limit' => 'nullable|integer|min:1|max:50',
        ]);

        $query = $request->input('q');
        $type = $request->input('type', 'ALL');
        $limit = min((int) $request->input('limit', 50), 100);
        $orgId = $this->currentOrganizationId();
        $usedFallback = false;

        try {
            if ($type === 'ALL') {
                $results = $this->searchAllWithRatio($query, $limit, $orgId);
            } else {
                $scoutQuery = MedicalCatalog::search($query);
                if ($type === 'PERSONAL') {
                    $scoutQuery->where('type', 'PERSONAL')->where('organization_id', $orgId);
                } else {
                    $scoutQuery->where('type', $type);
                }
                $results = $scoutQuery->take($limit)->get()
                    ->map(fn ($item) => $item->only(self::FIELDS));
            }

            if ($results->isEmpty()) {
                $results = $this->searchDatabase($query, $type, $limit, $orgId);
                $usedFallback = true;
            }
        } catch (\Exception $e) {
            $results = $this->searchDatabase($query, $type, $limit, $orgId);
            $usedFallback = true;
        }

        return response()->json([
            'results' => $results,
            'count' => $results->count(),
            'query' => $query,
            'fallback' => $usedFallback,
        ]);
    }

    /**
     * Búsqueda ALL con ratio fijo: 25% CIE-10 + 75% CIE-11 (+ PERSONAL al final).
     * Si una capa devuelve menos de su cupo, el sobrante se rellena con la otra.
     */
    private function searchAllWithRatio(string $query, int $limit, int $orgId)
    {
        $cie10Limit = max(1, (int) floor($limit * 0.25));
        $cie11Limit = $limit - $cie10Limit;

        $personal = MedicalCatalog::search($query)
            ->where('type', 'PERSONAL')
            ->where('organization_id', $orgId)
            ->take(min(5, $limit))
            ->get();

        $cie10 = MedicalCatalog::search($query)
            ->where('type', 'CIE10')
            ->take($cie10Limit)
            ->get();

        $cie11 = MedicalCatalog::search($query)
            ->where('type', 'CIE11')
            ->take($cie11Limit)
            ->get();

        if ($cie10->count() < $cie10Limit) {
            $extra = MedicalCatalog::search($query)
                ->where('type', 'CIE11')
                ->take($cie11Limit + ($cie10Limit - $cie10->count()))
                ->get();
            $cie11 = $extra;
        } elseif ($cie11->count() < $cie11Limit) {
            $extra = MedicalCatalog::search($query)
                ->where('type', 'CIE10')
                ->take($cie10Limit + ($cie11Limit - $cie11->count()))
                ->get();
            $cie10 = $extra;
        }

        // Auditoría calidad 2026-10-02: CIE primero, personales al final (antes iban primero y
        // el médico elegía su Dx personal sin código).
        return $cie11->concat($cie10)->concat($personal)
            ->unique('id')
            ->take($limit + $personal->count())
            ->map(fn ($item) => $item->only(self::FIELDS))
            ->values();
    }

    /**
     * Fallback database search when Meilisearch is unavailable or returns no results.
     */
    private function searchDatabase(string $query, string $type, int $limit, int $orgId)
    {
        $base = fn () => MedicalCatalog::query()->where(function ($q) use ($query) {
            $q->where('code', 'like', "%{$query}%")
              ->orWhere('description', 'like', "%{$query}%");
        });

        if ($type === 'PERSONAL') {
            return $base()->where('type', 'PERSONAL')->where('organization_id', $orgId)
                ->orderBy('code')->limit($limit)->get()
                ->map(fn ($i) => $i->only(self::FIELDS));
        }

        if ($type !== 'ALL') {
            return $base()->where('type', $type)
                ->orderBy('code')->limit($limit)->get()
                ->map(fn ($i) => $i->only(self::FIELDS));
        }

        $cie10Limit = max(1, (int) floor($limit * 0.25));
        $cie11Limit = $limit - $cie10Limit;

        $personal = $base()->where('type', 'PERSONAL')->where('organization_id', $orgId)
            ->orderBy('code')->limit(min(5, $limit))->get();
        $cie10 = $base()->where('type', 'CIE10')->orderBy('code')->limit($cie10Limit)->get();
        $cie11 = $base()->where('type', 'CIE11')->orderBy('code')->limit($cie11Limit)->get();

        if ($cie10->count() < $cie10Limit) {
            $cie11 = $base()->where('type', 'CIE11')->orderBy('code')
                ->limit($cie11Limit + ($cie10Limit - $cie10->count()))->get();
        } elseif ($cie11->count() < $cie11Limit) {
            $cie10 = $base()->where('type', 'CIE10')->orderBy('code')
                ->limit($cie10Limit + ($cie11Limit - $cie11->count()))->get();
        }

        return $cie11->concat($cie10)->concat($personal)
            ->unique('id')
            ->take($limit + $personal->count())
            ->map(fn ($i) => $i->only(self::FIELDS))
            ->values();
    }

    /**
     * Store a new personal diagnosis (con equivalencia CIE opcional)
     */
    public function store(SavePersonalDiagnosisRequest $request, SavePersonalDiagnosisAction $action): JsonResponse
    {
        $catalog = $action->execute(SavePersonalDiagnosisDTO::fromRequest($request, $this->currentOrganizationId()));

        return response()->json([
            'success' => true,
            'catalog' => $catalog->only(self::FIELDS),
            'message' => 'Diagnóstico personal creado exitosamente',
        ], 201);
    }

    /**
     * Editar un diagnóstico PERSONAL de la organización (descripción y equivalencia CIE).
     */
    public function update(SavePersonalDiagnosisRequest $request, MedicalCatalog $catalog, SavePersonalDiagnosisAction $action): JsonResponse
    {
        abort_unless($catalog->type === 'PERSONAL' && (int) $catalog->organization_id === $this->currentOrganizationId(), 404);

        $catalog = $action->execute(SavePersonalDiagnosisDTO::fromRequest($request, $this->currentOrganizationId()), $catalog);

        return response()->json(['success' => true, 'catalog' => $catalog->only(self::FIELDS)]);
    }

    /**
     * Sugerencias CIE-10/CIE-11 (IA vía Vertex, verificadas contra el catálogo) para un texto libre.
     * Sin Vertex devuelve lista vacía (la UI simplemente no muestra nada).
     */
    public function suggestCodes(SuggestDiagnosisCodesRequest $request, DiagnosisCodingService $coding): JsonResponse
    {
        return response()->json(['suggestions' => $coding->suggestFromText($request->validated('text'))]);
    }
}
