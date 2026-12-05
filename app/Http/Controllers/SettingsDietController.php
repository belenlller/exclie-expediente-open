<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesOrganizationSettings;
use App\Models\Organization;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;

class SettingsDietController extends Controller
{
    use AuthorizesOrganizationSettings;

    public function index(Request $request): Response
    {
        $user = Auth::user();
        $org = $user?->currentOrganization;

        abort_unless($org, 404);

        return Inertia::render('Settings/Diets', [
            'organization' => [
                'id' => $org->id,
                'name' => $org->name,
                'diets_enabled' => (bool) ($org->diets_enabled ?? false),
                'smae_premium_enabled' => (bool) ($org->smae_premium_enabled ?? false),
                'smae_premium_requested_at' => $org->smae_premium_requested_at?->toIso8601String(),
            ],
        ]);
    }

    public function requestSmaePremium(Request $request): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();
        $org = $user?->currentOrganization;
        abort_unless($org, 404);

        // Pedir SMAE Premium es una solicitud de toda la organización: mismo criterio que activar Dietas (personal
        // clínico miembro o quien la administra). Antes bastaba tener sesión, y el update() no guardaba la fecha porque
        // el campo no es asignable en masa (seguimiento 2 de la revisión de seguridad, 2026-11-25). Se asigna explícito
        // para no abrir smae_premium_* a otros update() de la organización.
        abort_unless($this->canConfigureOrganization($user, $org), 403);

        if (! $org->smae_premium_requested_at) {
            $org->forceFill(['smae_premium_requested_at' => now()])->save();
            // Solo ids: el correo de quien pide y el nombre de la organización (a menudo el del médico) se buscan con
            // ellos en el admin (seguimiento de la revisión de seguridad 2026-11-25).
            Log::info('SMAE Premium requested', [
                'organization_id' => $org->id,
                'requested_by_user_id' => $user->id,
            ]);
        }

        return back()->with('success', 'Solicitud de SMAE Premium recibida. Te contactaremos pronto.');
    }

    public function update(Request $request): RedirectResponse
    {
        /** @var \App\Models\User $user */
        $user = $request->user();
        $org = $user?->currentOrganization;
        abort_unless($org, 404);

        // Activar o apagar Dietas es para toda la organización: mismo criterio que sus datos (personal clínico miembro
        // o quien la administra). Antes bastaba tener sesión (seguimiento de la revisión de seguridad 2026-11-25).
        abort_unless($this->canConfigureOrganization($user, $org), 403);

        $validated = $request->validate([
            'diets_enabled' => ['required', 'boolean'],
        ]);

        $org->update([
            'diets_enabled' => (bool) $validated['diets_enabled'],
        ]);

        return back()->with('success', 'Configuración de Dietas actualizada.');
    }

    public function ingredients(Request $request): Response
    {
        $orgId = $this->requireOrgAndEnabled($request);

        return Inertia::render('Settings/Diets/Ingredients', [
            'organizationId' => $orgId,
        ]);
    }

    public function recipes(Request $request): Response
    {
        $orgId = $this->requireOrgAndEnabled($request);

        return Inertia::render('Settings/Diets/Recipes', [
            'organizationId' => $orgId,
        ]);
    }

    public function plans(Request $request): Response
    {
        $orgId = $this->requireOrgAndEnabled($request);

        return Inertia::render('Settings/Diets/Plans', [
            'organizationId' => $orgId,
        ]);
    }

    private function requireOrgAndEnabled(Request $request): int
    {
        $orgId = (int) ($request->user()?->current_organization_id ?? 0);
        abort_unless($orgId > 0, 403);

        // Super Admin bypasses the toggle.
        if ($request->user()?->hasRole('Super Admin')) {
            return $orgId;
        }

        $org = Organization::query()->find($orgId);
        abort_unless($org && (bool) ($org->diets_enabled ?? false), 403);

        return $orgId;
    }
}
