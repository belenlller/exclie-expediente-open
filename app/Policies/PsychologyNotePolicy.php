<?php

namespace App\Policies;

use App\Models\PsychologyNote;
use App\Models\User;

class PsychologyNotePolicy
{
    /**
     * Determine whether the user can view any models.
     */
    public function viewAny(User $user): bool
    {
        return $user->hasPermissionTo('view psychology_notes');
    }

    /**
     * Determine whether the user can view the model.
     */
    public function view(User $user, PsychologyNote $psychologyNote): bool
    {
        if ($user->hasRole('Super Admin')) {
            return true;
        }

        // Solo el creador (Psicólogo) o alguien con permisos explícitos de auditoría
        return $user->id === $psychologyNote->user_id || $user->hasPermissionTo('view all psychology_notes');
    }

    /**
     * Determine whether the user can create models.
     */
    public function create(User $user): bool
    {
        return $user->hasPermissionTo('create psychology_notes');
    }

    /**
     * Determine whether the user can update the model.
     */
    public function update(User $user, PsychologyNote $psychologyNote): bool
    {
        // No se pueden editar notas finalizadas
        if ($psychologyNote->isFinalized()) {
            return false;
        }

        return $user->id === $psychologyNote->user_id;
    }

    /**
     * Determine whether the user can delete the model.
     */
    public function delete(User $user, PsychologyNote $psychologyNote): bool
    {
        return $user->id === $psychologyNote->user_id && ! $psychologyNote->isFinalized();
    }
}
