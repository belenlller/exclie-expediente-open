<?php

namespace App\Http\Controllers\Clinical;

use App\Http\Controllers\Controller;
use Illuminate\Contracts\Auth\Authenticatable;

abstract class ClinicalBaseController extends Controller
{
    protected function currentOrganizationId(): int
    {
        /** @var Authenticatable&\App\Models\User $user */
        $user = auth()->user();

        $orgId = (int) ($user->current_organization_id ?? 0);
        if ($orgId <= 0) {
            abort(403, 'No current organization selected.');
        }

        return $orgId;
    }

    /**
     * Detect if the current request came through a V2 route.
     * Used by controllers to redirect to V2 pages instead of V1.
     */
    protected function isV2(): bool
    {
        return str_starts_with(request()->route()?->getName() ?? '', 'v2.');
    }

    /**
     * Check if current user should only see their own patients.
     * Returns user ID for filtering, or null if user can see all patients.
     */
    protected function getPatientFilterUserId(): ?int
    {
        /** @var Authenticatable&\App\Models\User $user */
        $user = auth()->user();

        // Super Admin and Administrador can see all patients
        if ($user->hasRole(['Super Admin', 'Administrador'])) {
            return null;
        }

        // Médico, Asistente, Enfermería only see their own patients
        return $user->id;
    }
}
