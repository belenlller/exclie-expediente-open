<?php

namespace App\Domain\Privacy\Services;

use App\Domain\Privacy\DTOs\SaveSecurityIncidentDTO;
use App\Models\SecurityIncident;

/** Valores comparables de una vulneración (los mismos que produce SaveSecurityIncidentDTO::attributes()). */
final class SecurityIncidentSnapshot
{
    public static function of(SecurityIncident $incident): array
    {
        return [
            'title' => $incident->title,
            'type' => $incident->type,
            'detected_at' => $incident->detected_at?->copy()->utc()->format('Y-m-d H:i:s'),
            'occurred_at' => $incident->occurred_at?->copy()->utc()->format('Y-m-d H:i:s'),
            'description' => $incident->description,
            'data_categories' => array_values((array) $incident->data_categories),
            'affected_staff_count' => $incident->affected_staff_count,
            'counts_are_estimates' => (bool) $incident->counts_are_estimates,
            'containment_measures' => $incident->containment_measures,
            'holder_summary' => $incident->holder_summary,
            'holder_recommendations' => $incident->holder_recommendations,
            'post_review' => $incident->post_review,
            'establishments' => self::establishments($incident),
        ];
    }

    /** @return array<string, ?int> «Nombre (id)» => pacientes afectados, ordenado para comparar. */
    public static function establishments(SecurityIncident $incident): array
    {
        $map = $incident->establishments()->get()
            ->mapWithKeys(fn ($e) => [$e->organization_name.' (#'.$e->organization_id.')' => $e->affected_patients_count])
            ->all();
        ksort($map);

        return $map;
    }

    /** Diferencias campo por campo: [campo => [antes, después]]. */
    public static function diff(array $before, array $after): array
    {
        $changes = [];
        foreach ($after as $field => $new) {
            $old = $before[$field] ?? null;
            if ($old !== $new) {
                $changes[$field] = [$old, $new];
            }
        }

        return $changes;
    }

    public static function fromDto(SaveSecurityIncidentDTO $dto, array $establishments): array
    {
        return $dto->attributes() + ['establishments' => $establishments];
    }
}
