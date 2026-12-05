<?php

namespace App\Policies;

use App\Models\DoctorResource;
use App\Models\User;

class DoctorResourcePolicy
{
    private function isOrgAdmin(User $user): bool
    {
        return $user->hasAnyRole(['Super Admin', 'Administrador', 'admin']);
    }

    private function sameOrganization(User $user, DoctorResource $resource): bool
    {
        return (int) $resource->organization_id > 0
            && (int) $user->current_organization_id > 0
            && (int) $resource->organization_id === (int) $user->current_organization_id;
    }

    public function view(User $user, DoctorResource $resource): bool
    {
        // Owner can always access their own resource, even if org context changed.
        if ((int) $resource->user_id === (int) $user->id) {
            return true;
        }

        if ($this->isOrgAdmin($user)) {
            return $this->sameOrganization($user, $resource);
        }

        return false;
    }

    public function update(User $user, DoctorResource $resource): bool
    {
        return $this->view($user, $resource);
    }

    public function delete(User $user, DoctorResource $resource): bool
    {
        return $this->view($user, $resource);
    }

    public function apply(User $user, DoctorResource $resource): bool
    {
        return $this->view($user, $resource);
    }
}
