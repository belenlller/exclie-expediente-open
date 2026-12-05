<?php

namespace App\Policies;

use App\Models\DermatomeAssessment;
use App\Models\Patient;
use App\Models\User;

/**
 * Autorización de las evaluaciones de dermatomas.
 *
 * Antes de esta policy los 11 endpoints solo tenían middleware `auth`: cualquier
 * usuario clínico autenticado podía leer, firmar o borrar la evaluación de otro
 * consultorio cambiando el id en la URL (IDOR). Seis de ellos ni siquiera pasan
 * por el route-binding de `{patient}`, que sí aplica DoctorPatientScope.
 *
 * Todo pasa por `alcanza()`: misma organización + acceso real al paciente.
 */
class DermatomeAssessmentPolicy
{
    /**
     * Ver el historial de un paciente. Se permite aunque el médico no tenga la
     * especialidad activa si el paciente YA tiene evaluaciones: desactivar la
     * especialidad no debe esconder expediente existente.
     */
    public function viewAny(User $user, Patient $patient): bool
    {
        if (! $this->alcanzaPaciente($user, $patient)) {
            return false;
        }

        return $user->canUseDermatomes()
            || DermatomeAssessment::where('patient_id', $patient->id)->exists();
    }

    public function view(User $user, DermatomeAssessment $assessment): bool
    {
        return $this->alcanza($user, $assessment);
    }

    /**
     * Crear exige la especialidad activa: es una acción clínica nueva.
     */
    public function create(User $user, Patient $patient): bool
    {
        return $this->alcanzaPaciente($user, $patient) && $user->canUseDermatomes();
    }

    public function update(User $user, DermatomeAssessment $assessment): bool
    {
        return ! $assessment->immutable && $this->alcanza($user, $assessment);
    }

    public function sign(User $user, DermatomeAssessment $assessment): bool
    {
        return ! $assessment->immutable && $this->alcanza($user, $assessment);
    }

    public function delete(User $user, DermatomeAssessment $assessment): bool
    {
        return ! $assessment->immutable && $this->alcanza($user, $assessment);
    }

    /**
     * El Resumen IA sí se permite sobre evaluaciones firmadas: es contenido
     * derivado que no altera el registro clínico (ver el guard del modelo).
     */
    public function aiSummary(User $user, DermatomeAssessment $assessment): bool
    {
        return $this->alcanza($user, $assessment);
    }

    /**
     * Predicado único. Que sea uno solo es deliberado: con reglas separadas por
     * endpoint es cuestión de tiempo que una se quede corta.
     */
    private function alcanza(User $user, DermatomeAssessment $assessment): bool
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        // El aislamiento entre consultorios — esto es lo que faltaba.
        if ((int) $assessment->organization_id !== (int) $user->current_organization_id) {
            return false;
        }

        $patient = $assessment->patient;

        return $patient !== null && $patient->isAccessibleBy($user);
    }

    private function alcanzaPaciente(User $user, Patient $patient): bool
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        if ((int) $patient->organization_id !== (int) $user->current_organization_id) {
            return false;
        }

        return $patient->isAccessibleBy($user);
    }
}
