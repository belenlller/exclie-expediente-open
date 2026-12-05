<?php

namespace App\Policies;

use App\Models\SecurityIncident;
use App\Models\User;

/**
 * Registro de vulneraciones: solo Super Admin (Exclie) lo ve, lo crea y lo cambia. Ningún otro rol, ni el Administrador
 * de una organización, ni el asistente Residente (que no tiene herramienta para leerlo). Nadie lo borra.
 */
class SecurityIncidentPolicy
{
    public function viewAny(User $user): bool
    {
        return $this->superAdmin($user);
    }

    public function view(User $user, SecurityIncident $incident): bool
    {
        return $this->superAdmin($user);
    }

    public function create(User $user): bool
    {
        return $this->superAdmin($user);
    }

    public function update(User $user, SecurityIncident $incident): bool
    {
        return $this->superAdmin($user);
    }

    public function delete(User $user, SecurityIncident $incident): bool
    {
        return false;
    }

    private function superAdmin(User $user): bool
    {
        return $user->hasRole('Super Admin');
    }
}
