<?php

namespace App\Policies;

use App\Domain\Privacy\Services\FullRecordExport\ExportScope;
use App\Models\FullRecordExport;
use App\Models\User;

/**
 * «Mi copia»: la pide el dueño de los datos o el administrador de su establecimiento (ExportScope), y solo quien la
 * pidió la ve, la descarga o la borra. Ni un administrador ni Super Admin bajan la copia de otra persona.
 */
class FullRecordExportPolicy
{
    public function create(User $user): bool
    {
        return ExportScope::for($user) !== null;
    }

    public function view(User $user, FullRecordExport $export): bool
    {
        return (int) $export->user_id === (int) $user->id;
    }

    /**
     * Descargar exige además que quien la pidió conserve hoy el mismo alcance (rol, membresía y establecimiento) que
     * cuando la pidió: si perdió el acceso o la membresía, ya no baja su copia.
     */
    public function download(User $user, FullRecordExport $export): bool
    {
        if (! $this->view($user, $export)) {
            return false;
        }
        $scope = ExportScope::for($user);

        return $scope !== null
            && $scope->organizationId === (int) $export->organization_id
            && $scope->kind === $export->scope;
    }

    public function delete(User $user, FullRecordExport $export): bool
    {
        return $this->view($user, $export);
    }
}
