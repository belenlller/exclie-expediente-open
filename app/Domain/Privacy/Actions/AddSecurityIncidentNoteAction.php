<?php

namespace App\Domain\Privacy\Actions;

use App\Models\SecurityIncident;
use App\Models\SecurityIncidentEvent;
use App\Models\User;

/** Agrega una nota a la bitácora del incidente (lo que se hizo o se supo, con su hora). No se edita ni se borra. */
final class AddSecurityIncidentNoteAction
{
    public function execute(User $user, SecurityIncident $incident, string $note): SecurityIncidentEvent
    {
        return SecurityIncidentEvent::record($incident, 'note', $user, null, $note);
    }
}
