<?php

namespace App\Policies;

use App\Models\Patient;
use App\Models\User;

/**
 * Quién puede ver o modificar la ficha de un paciente. Es la misma regla con la que ya se edita la ficha
 * (rutas `v2.patients.*` con `can:access-clinical` y PatientController::update con el global scope y el
 * establecimiento actual), escrita como Policy para las rutas que reciben el paciente por id en el cuerpo
 * (por ejemplo, aplicar datos de RENAPO).
 *
 * Visibilidad: Patient::visibleTo (establecimiento actual + titular, pivote doctor_patient vigente o equipo).
 * Se consulta sin global scopes para que el resultado no dependa de quién esté en la sesión.
 */
class PatientPolicy
{
    public function view(User $user, Patient $patient): bool
    {
        return $this->visible($user, $patient);
    }

    public function update(User $user, Patient $patient): bool
    {
        return $this->visible($user, $patient);
    }

    private function visible(User $user, Patient $patient): bool
    {
        if (! $user->can('access-clinical')) {
            return false;
        }

        return Patient::withoutGlobalScopes()
            ->visibleTo($user)
            ->whereKey($patient->getKey())
            ->exists();
    }
}
