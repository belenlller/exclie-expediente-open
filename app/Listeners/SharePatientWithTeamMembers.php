<?php

namespace App\Listeners;

use App\Domain\Clinical\Events\PatientCreated;
use App\Models\DoctorTeamMember;

class SharePatientWithTeamMembers
{
    public function handle(PatientCreated $event): void
    {
        $activeMembers = DoctorTeamMember::active()
            ->forPrincipal($event->creator->id)
            ->with('member')
            ->get();

        foreach ($activeMembers as $teamMember) {
            // Solo miembros del establecimiento del paciente (H2, 2026-11-28).
            if (! $teamMember->member || ! $teamMember->member->belongsToOrganization((int) $event->patient->organization_id)) {
                continue;
            }

            $event->patient->grantAccessTo(
                $teamMember->member,
                'guest',
                ['view_all_consultations' => true],
                'Compartido automáticamente por equipo médico',
                $event->creator->id,
            );
        }
    }
}
