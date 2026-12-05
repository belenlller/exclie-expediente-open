<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services;

use App\Models\Medication;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Búsqueda de medicamentos para la receta.
 * Regla 7: Scout (Meilisearch) con fallback a BD — si Meili se cae o no devuelve nada, la receta
 * no se queda sin autocompletado (auditoría calidad 2026-10-02).
 * Además devuelve la última indicación del médico para ese medicamento (prellenado editable).
 */
final class MedicationSearchService
{
    /**
     * @return Collection<int, array<string, mixed>>
     */
    public function autocomplete(string $term, int $organizationId, ?int $userId = null, int $limit = 10): Collection
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return collect();
        }

        $medications = collect();
        try {
            $medications = Medication::search($term)
                ->where('organization_id', $organizationId)
                ->where('is_active', true)
                ->take($limit)
                ->get();
        } catch (\Throwable $e) {
            Log::warning('MedicationSearch: Scout falló, uso BD', ['error' => $e->getMessage()]);
        }

        if ($medications->isEmpty()) {
            $medications = $this->searchDatabase($term, $organizationId, $limit);
        }

        $lastUsed = $userId ? $this->lastUsedByDoctor($medications, $organizationId, $userId) : [];

        return $medications->map(fn (Medication $med) => [
            'id' => $med->id,
            'label' => trim("{$med->commercial_name} {$med->concentration}"),
            'value' => $med->commercial_name,
            'commercial_name' => $med->commercial_name,
            'generic_name' => $med->generic_name,
            'presentation' => $med->presentation,
            'concentration' => $med->concentration,
            'image_url' => $med->image_url,
            'controlled_group' => $med->controlled_group,
            'last_used' => $lastUsed[$med->id] ?? null,
        ])->values();
    }

    private function searchDatabase(string $term, int $organizationId, int $limit): Collection
    {
        $escaped = str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $term);
        $like = '%'.$escaped.'%';

        return Medication::query()
            ->where('organization_id', $organizationId)
            ->where('is_active', true)
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('generic_name', 'like', $like))
            ->orderByRaw('CASE WHEN name LIKE ? THEN 0 ELSE 1 END', [$escaped.'%'])
            ->orderBy('name')
            ->limit($limit)
            ->get();
    }

    /**
     * Última dosis/frecuencia/duración/vía con que ESTE médico recetó cada medicamento.
     *
     * @return array<int, array{dosage: ?string, frequency: ?string, duration: ?string, route: ?string}>
     */
    private function lastUsedByDoctor(Collection $medications, int $organizationId, int $userId): array
    {
        if ($medications->isEmpty()) {
            return [];
        }

        $rows = DB::table('consultation_prescriptions as p')
            ->join('consultations as c', 'c.id', '=', 'p.consultation_id')
            ->where('c.organization_id', $organizationId)
            ->where('c.created_by_user_id', $userId)
            ->whereNull('p.deleted_at')
            ->whereIn('p.medication_id', $medications->pluck('id'))
            ->where(fn ($q) => $q->whereNotNull('p.frequency')->orWhereNotNull('p.duration'))
            ->orderByDesc('p.id')
            ->limit(200)
            ->get(['p.medication_id', 'p.dosage', 'p.frequency', 'p.duration', 'p.route']);

        $out = [];
        foreach ($rows as $r) {
            $out[$r->medication_id] ??= [
                'dosage' => $r->dosage ?: null,
                'frequency' => $r->frequency ?: null,
                'duration' => $r->duration ?: null,
                'route' => $r->route ?: null,
            ];
        }

        return $out;
    }
}
