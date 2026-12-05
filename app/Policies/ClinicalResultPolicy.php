<?php

namespace App\Policies;

use App\Domain\Clinical\Services\ConsultationAccessGuard;
use App\Models\ClinicalResult;
use App\Models\User;
use Illuminate\Auth\Access\Response;

/**
 * Editar o borrar un resultado clínico (defecto del 2026-11-29). ClinicalResultController::update y ::destroy no
 * comprobaban nada por sí mismos y DoctorPatientScope deja pasar a Administrador y Super Admin sin filtro de
 * establecimiento (app/Models/Scopes/DoctorPatientScope.php:47): el Administrador de otra organización cambiaba o
 * borraba el resultado, archivo incluido.
 *
 * Regla, la misma del resto del expediente: el resultado es del establecimiento actual del usuario y su paciente es
 * visible para él (ConsultationAccessGuard::patientIsVisible). Vale también para Super Admin, que tiene que estar
 * parado en ese establecimiento. Se niega como 404 para no revelar que el resultado existe.
 */
class ClinicalResultPolicy
{
    public function update(User $user, ClinicalResult $result): Response
    {
        return $this->manage($user, $result);
    }

    public function delete(User $user, ClinicalResult $result): Response
    {
        return $this->manage($user, $result);
    }

    private function manage(User $user, ClinicalResult $result): Response
    {
        $orgId = (int) $user->current_organization_id;

        if ($orgId <= 0 || (int) $result->organization_id !== $orgId) {
            return Response::denyAsNotFound();
        }

        return app(ConsultationAccessGuard::class)->patientIsVisible($user, (int) $result->patient_id, $orgId)
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
