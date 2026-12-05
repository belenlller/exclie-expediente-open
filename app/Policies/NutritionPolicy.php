<?php

namespace App\Policies;

use App\Models\User;

class NutritionPolicy
{
    /**
     * Any clinical user can manage nutrition data.
     */
    public function manage(User $user): bool
    {
        return $user->can('access-clinical');
    }

    public function create(User $user): bool
    {
        return $this->manage($user);
    }

    public function update(User $user): bool
    {
        return $this->manage($user);
    }

    public function delete(User $user): bool
    {
        return $this->manage($user);
    }
}
