<?php

namespace App\Domain\Privacy\Services;

use App\Models\User;

/** Aviso de privacidad simplificado para los puntos de captura, con el nombre del médico titular como responsable. */
final class SimplifiedNotice
{
    /** HTML del aviso, o null si el paciente aún no tiene el portal nuevo (PatientPortalRollout). */
    public static function htmlFor(?User $user): ?string
    {
        $patient = $user ? PatientPortalRollout::patientFor($user) : null;
        if (! $patient) {
            return null;
        }

        return view('legal.partials.privacy-simplified', [
            'responsable' => $patient->ownerDoctors()->value('users.name'),
        ])->render();
    }
}
