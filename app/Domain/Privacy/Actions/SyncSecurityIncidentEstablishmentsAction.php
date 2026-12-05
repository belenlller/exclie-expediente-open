<?php

namespace App\Domain\Privacy\Actions;

use App\Domain\Privacy\Services\SecurityIncidentSnapshot;
use App\Models\Organization;
use App\Models\SecurityIncident;
use App\Models\SecurityIncidentOrganization;

/**
 * Deja la lista de establecimientos afectados como la pide el formulario (con el nombre congelado). Lo que sale de la
 * lista no se borra: se marca removed_at y queda en la bitácora del incidente como «antes»; si vuelve, se reactiva.
 */
final class SyncSecurityIncidentEstablishmentsAction
{
    /** @param  list<array{organization_id: int, affected_patients_count: ?int}>  $rows */
    public function execute(SecurityIncident $incident, array $rows): array
    {
        $names = Organization::query()->whereIn('id', array_column($rows, 'organization_id'))->pluck('name', 'id');
        $keep = [];
        foreach ($rows as $row) {
            $orgId = $row['organization_id'];
            $existing = SecurityIncidentOrganization::query()
                ->where('security_incident_id', $incident->id)->where('organization_id', $orgId)->first();
            $existing
                ? $existing->update(['affected_patients_count' => $row['affected_patients_count'], 'removed_at' => null])
                : SecurityIncidentOrganization::create([
                    'security_incident_id' => $incident->id,
                    'organization_id' => $orgId,
                    'organization_name' => (string) ($names[$orgId] ?? 'Establecimiento #'.$orgId),
                    'affected_patients_count' => $row['affected_patients_count'],
                ]);
            $keep[] = $orgId;
        }
        // Lo que sale de la lista no se borra: se marca como quitado (la bitácora del incidente guarda el antes).
        SecurityIncidentOrganization::query()->where('security_incident_id', $incident->id)
            ->whereNotNull('organization_id')->whereNotIn('organization_id', $keep ?: [0])->whereNull('removed_at')
            ->update(['removed_at' => now(), 'updated_at' => now()]);

        return SecurityIncidentSnapshot::establishments($incident);
    }
}
