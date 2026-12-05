<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Gestiona el toggle del permiso 'consultas avanzadas' por médico.
 * Solo Super Admin puede acceder. El permiso es la gate del módulo
 * Consultas en el sidebar (`canSeeConsultasModule` en LayoutV2.vue).
 */
class SettingsConsultationsAccessController extends Controller
{
    private const PERMISSION = 'consultas avanzadas';

    public function index(Request $request): Response
    {
        $this->ensureSuperAdmin($request);

        $search = (string) $request->input('search', '');

        $query = User::query()
            ->whereNull('deleted_at')
            ->where('is_active', true)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', ['Médico', 'Administrador', 'Asistente']))
            ->orderBy('name');

        if ($search !== '') {
            $query->searchTokens($search);
        }

        $users = $query
            ->paginate(20)
            ->through(fn (User $u) => [
                'id' => $u->id,
                'name' => $u->name,
                'email' => $u->email,
                'legacy_username' => $u->legacy_username,
                'roles' => $u->getRoleNames()->all(),
                'has_advanced_access' => $u->hasPermissionTo(self::PERMISSION),
            ])
            ->withQueryString();

        return Inertia::render('V2/Settings/ConsultationsAccess', [
            'users' => $users,
            'filters' => ['search' => $search],
            'permission_name' => self::PERMISSION,
        ]);
    }

    /**
     * Toggle del permiso para un usuario específico.
     * Body: { has_advanced_access: bool }
     */
    public function update(Request $request, User $user): RedirectResponse
    {
        $this->ensureSuperAdmin($request);

        $request->validate([
            'has_advanced_access' => 'required|boolean',
        ]);

        if ($request->boolean('has_advanced_access')) {
            $user->givePermissionTo(self::PERMISSION);
            $msg = "Permiso 'consultas avanzadas' otorgado a {$user->name}.";
        } else {
            $user->revokePermissionTo(self::PERMISSION);
            $msg = "Permiso 'consultas avanzadas' revocado de {$user->name}.";
        }

        return redirect()->back()->with('success', $msg);
    }

    private function ensureSuperAdmin(Request $request): void
    {
        $u = $request->user();
        abort_unless($u, 401);
        abort_unless($u->hasRole('Super Admin'), 403, 'Solo Super Admin puede gestionar este módulo.');
    }
}
