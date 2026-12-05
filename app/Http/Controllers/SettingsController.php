<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Concerns\AuthorizesOrganizationSettings;
use App\Models\Doctor;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;

class SettingsController extends Controller
{
    use AuthorizesOrganizationSettings;

    /**
     * Display the settings page.
     */
    public function index()
    {
        $user = Auth::user();
        $organization = $user->currentOrganization;

        if (! $organization) {
            return redirect()->route('dashboard')->with('error', 'No tienes una organización asignada.');
        }

        // La página de Configuración la abre todo usuario con sesión (también recepción y pacientes) y hoy no usa estas
        // listas: el personal de la organización (correos, roles, cédulas) solo viaja al navegador de quien la administra.
        if (! $this->canAdministerOrganization($user, $organization)) {
            return Inertia::render('Settings/Index', [
                'organization' => $this->organizationProps($organization),
                'doctors' => [],
                'users' => [],
            ]);
        }

        // Get doctors for the organization
        $doctors = Doctor::where('organization_id', $organization->id)
            ->orderBy('first_name')
            ->get()
            ->map(function ($doctor) {
                return [
                    'id' => $doctor->id,
                    'name' => $doctor->name, // Uses the accessor
                    'professional_license' => $doctor->professional_license,
                    'specialty' => $doctor->specialty,
                ];
            });

        // Get users for the organization with their roles
        $users = $organization->users()
            ->withPivot('role')
            ->orderBy('id')
            ->get()
            ->map(function ($user) {
                return [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                    'role' => $user->pivot->role,
                ];
            });

        return Inertia::render('Settings/Index', [
            'organization' => $this->organizationProps($organization),
            'doctors' => $doctors,
            'users' => $users,
        ]);
    }

    private function organizationProps(Organization $organization): array
    {
        return [
            'id' => $organization->id,
            'name' => $organization->name,
            'business_name' => $organization->business_name,
            'rfc' => $organization->rfc,
            'clues' => $organization->clues,
            'address' => $organization->address,
            'logo_path' => $organization->logo_path,
            'logo_url' => $organization->logo_path ? Storage::url($organization->logo_path) : null,
        ];
    }

    public function ui(Request $request)
    {
        $user = $request->user();

        return Inertia::render('Settings/Ui', [
            'currentUiVersion' => $user?->ui_version ?? 'classic',
        ]);
    }

    public function updateUi(Request $request)
    {
        $validated = $request->validate([
            'ui_version' => 'required|string|in:classic,v2',
        ]);

        /** @var \App\Models\User $user */
        $user = $request->user();
        $user->update([
            'ui_version' => $validated['ui_version'],
        ]);

        return back()->with('success', 'Interfaz actualizada.');
    }

    /**
     * Update organization settings.
     */
    public function updateOrganization(Request $request)
    {
        $user = Auth::user();
        $organization = $user->currentOrganization;

        if (! $organization) {
            return back()->with('error', 'No tienes una organización asignada.');
        }

        // Personal clínico miembro de la organización o quien la administra (criterio y pregunta abierta de M-005 en
        // AuthorizesOrganizationSettings). El médico que se registra solo debe poder capturar su CLUES.
        abort_unless($this->canConfigureOrganization($user, $organization), 403);

        // CLUES (GIIS-B015 var 1, M-005): 11 caracteres, entidad (2) + institución (3) + 6 dígitos.
        if ($request->filled('clues')) {
            $request->merge(['clues' => strtoupper(trim((string) $request->input('clues')))]);
        }

        $validated = $request->validate([
            'business_name' => 'nullable|string|max:255',
            'rfc' => 'nullable|string|max:13',
            'clues' => ['nullable', 'string', 'regex:/^[A-Z]{5}\d{6}$/'],
            'address' => 'nullable|string|max:500',
            'logo' => 'nullable|image|max:2048', // 2MB max
        ]);

        // Handle logo upload
        if ($request->hasFile('logo')) {
            // Delete old logo if exists
            if ($organization->logo_path) {
                Storage::delete($organization->logo_path);
            }

            $path = $request->file('logo')->store('logos', 'public');
            $validated['logo_path'] = $path;
        }

        $organization->update($validated);

        return back()->with('success', 'Configuración actualizada correctamente.');
    }

    /**
     * Update user role in organization.
     */
    public function updateUserRole(Request $request, User $user)
    {
        $currentUser = Auth::user();
        $organization = $currentUser->currentOrganization;

        if (! $organization) {
            return back()->with('error', 'No tienes una organización asignada.');
        }

        // Antes cualquier usuario con sesión (recepción, enfermería, un paciente miembro de la organización) cambiaba el
        // rol de cualquier miembro, incluido el suyo: el rol 'reception' de la pivote da permisos en la agenda.
        abort_unless($this->canAdministerOrganization($currentUser, $organization), 403);

        $validated = $request->validate([
            'role' => 'required|string|in:admin,doctor,reception,staff',
        ]);

        // Update the user's role in the organization
        $organization->users()->updateExistingPivot($user->id, [
            'role' => $validated['role'],
        ]);

        return back()->with('success', 'Rol actualizado correctamente.');
    }
}
