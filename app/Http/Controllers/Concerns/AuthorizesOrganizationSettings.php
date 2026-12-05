<?php

namespace App\Http\Controllers\Concerns;

use App\Models\Organization;
use App\Models\User;

/**
 * Quién cambia la configuración de la organización actual (revisión de seguridad 2026-11-23 y seguimiento del
 * 2026-11-25). Dos criterios:
 *  - administrarla: roles de sus miembros y lista de su personal;
 *  - configurarla: sus datos (RFC, CLUES, logo), su zona horaria y sus módulos (Dietas). Es el personal clínico
 *    miembro o quien la administra, porque el médico que se registra solo es 'member' de su consultorio
 *    (CreateDoctorOrganizationAction) y tiene que poder configurarlo. Restringirlo al 'admin' de la pivote es la
 *    pregunta abierta y la decide el responsable del producto.
 */
trait AuthorizesOrganizationSettings
{
    /** Super Admin, Administrador o quien tenga el rol 'admin' en la pivote de esa organización. */
    protected function canAdministerOrganization(User $user, Organization $organization): bool
    {
        if ($user->hasRole(['Super Admin', 'Administrador'])) {
            return true;
        }

        $pivotRole = $organization->users()->where('users.id', $user->id)->first()?->pivot?->role;

        return strtolower(trim((string) $pivotRole)) === 'admin';
    }

    /**
     * Personal clínico miembro (access-clinical exige la membresía en current_organization_id) o quien la administra.
     * Quedan fuera quien solo tiene current_organization_id sin ser miembro, y los pacientes.
     */
    protected function canConfigureOrganization(User $user, Organization $organization): bool
    {
        return $this->canAdministerOrganization($user, $organization) || $user->can('access-clinical');
    }
}
