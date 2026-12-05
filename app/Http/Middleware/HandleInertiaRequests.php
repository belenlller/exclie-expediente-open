<?php

namespace App\Http\Middleware;

use Illuminate\Http\Request;
use Inertia\Middleware;

class HandleInertiaRequests extends Middleware
{
    /**
     * The root template that is loaded on the first page visit.
     *
     * @var string
     */
    protected $rootView = 'app-v2';

    /**
     * Determine the current asset version.
     */
    public function version(Request $request): ?string
    {
        return parent::version($request);
    }

    /**
     * Define the props that are shared by default.
     *
     * @return array<string, mixed>
     */
    public function share(Request $request): array
    {
        $user = $request->user();
        $supportedLanguages = ['es', 'en', 'ja', 'fr', 'ko'];
        $supportedRegions = ['MX', 'US', 'CA', 'JP', 'KR'];
        $normalizeRole = static fn ($value): string => strtolower(trim((string) $value));

        $language = in_array($user?->preferred_language, $supportedLanguages, true)
            ? $user->preferred_language
            : 'es';

        $region = in_array($user?->preferred_region, $supportedRegions, true)
            ? $user->preferred_region
            : 'MX';

        // Cargar roles y permisos del usuario si está autenticado
        $userData = null;
        $roles = [];
        $permissions = [];
        $canAccessClinical = false;
        $canManageWidgets = false;
        if ($user) {
            $roles = $user->getRoleNames()->toArray();
            $permissions = $user->getPermissionNames()->toArray();
            $normalizedRoles = array_map($normalizeRole, $roles);
            $isAdminFlag = (bool) ($user->is_admin ?? false);
            $isSuperAdmin = in_array('super admin', $normalizedRoles, true) || $isAdminFlag;
            $hasClinicalRole = $isSuperAdmin
                || in_array('medico', $normalizedRoles, true)
                || in_array('doctor', $normalizedRoles, true)
                || in_array('administrador', $normalizedRoles, true)
                || in_array('asistente', $normalizedRoles, true)
                || in_array('enfermeria', $normalizedRoles, true)
                || in_array('enfermería', $normalizedRoles, true);
            $canAccessClinical = $user->can('access-clinical') || $hasClinicalRole;
            $canManageWidgets = $user->can('manage-widgets') || $isSuperAdmin;

            $userData = [
                'id' => $user->id,
                'professional_title' => $user->professional_title ?? 'Dr.',
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $roles,
                'permissions' => $permissions,
                'current_organization_id' => $user->current_organization_id,
                // Perfil elegido al registrarse ('doctor' | 'patient'; null = cuenta anterior).
                'account_type' => $user->account_type,
                'is_admin' => $isAdminFlag,
                'is_super_admin' => $isSuperAdmin,
                'active_specialties' => $user->active_specialties ?? [],
                // Piloto del Acompañante psicológico: el FAB solo se
                // renderiza para pacientes en la allowlist (config).
                'acompanante_enabled' => in_array('Paciente', $roles, true)
                    && \App\Http\Controllers\V2\ResidenteController::acompananteAllowed(
                        $user->primaryPatientRecord()?->id
                    ),
            ];
        }

        return [
            ...parent::share($request),
            'auth' => [
                'user' => $userData,
                'impersonating' => $request->session()->has('impersonator_id')
                    ? [
                        'admin_id' => $request->session()->get('impersonator_id'),
                        'admin_name' => optional(\App\Models\User::find($request->session()->get('impersonator_id')))->name,
                    ]
                    : null,
            ],
            'abilities' => [
                'manageWidgets' => $canManageWidgets,
                'accessClinical' => $canAccessClinical,
                'accessStudio' => $this->userCanAccessStudio($user),
                // Cumplimiento 2026: e.firma y documentos firmados (Super Admin + médicos nuevos).
                'signedDocuments' => fn () => \App\Domain\Signing\Services\ComplianceRollout::enabledFor($user),
                // Bóveda del paciente (documentos firmados, mi copia, mi privacidad): para todo paciente desde 2026-11-09.
                'portalVault' => fn () => \App\Domain\Privacy\Services\PatientPortalRollout::vaultEnabledForUser($user),
                // Cumplimiento 2026 Fase 3: reaceptación del aviso (solo si su médico titular tiene el flag).
                'portalCompliance' => fn () => \App\Domain\Privacy\Services\PatientPortalRollout::enabledForUser($user),
            ],
            'organization' => [
                'id' => $user?->current_organization_id,
                'diets_enabled' => fn () => $user?->currentOrganization?->diets_enabled ?? false,
            ],
            'locale' => [
                'language' => $language,
                'region' => $region,
                'regionsEnabled' => false,
                'availableLanguages' => $supportedLanguages,
                'availableRegions' => $supportedRegions,
            ],
            // Versión de los assets anatómicos (dermatomas). Es el sha1 de los
            // propios archivos, así que si alguien regenera una figura y olvida
            // "subir la versión", cambia sola y el navegador deja de servir la
            // vieja. Sustituye a la constante manual que había en el componente.
            'anatomy_version' => fn () => $this->anatomyVersion(),
            'csrf_token' => csrf_token(),
            'flash' => [
                'success' => fn () => $request->session()->get('success'),
                'error' => fn () => $request->session()->get('error'),
            ],
            'google_places_api_key' => config('services.google.places_api_key'),
            // «Mi copia» (copia completa del expediente): el menú la muestra solo con su interruptor encendido.
            'copia_completa_activa' => (bool) config('copia-completa.enabled'),
            'novedades' => fn () => app(\App\Domain\Identity\Services\NovedadesService::class)->paraUsuario($user),
            'userCustomization' => fn () => $user
                ? $user->customization?->only(['hidden_modules', 'custom_texts', 'ux_overrides'])
                : null,
        ];
    }

    private function userCanAccessStudio(?\App\Models\User $user): bool
    {
        if (! $user) {
            return false;
        }

        $hasRole = $user->hasAnyRole(['Médico', 'Medico', 'Super Admin', 'SuperAdmin']);
        if (! $hasRole) {
            return false;
        }

        $whitelist = collect(config('services.exclie_studio.access_whitelist', []))
            ->filter()
            ->map(fn ($email) => mb_strtolower(trim((string) $email)));

        if ($whitelist->isEmpty()) {
            return true;
        }

        return $whitelist->contains(mb_strtolower((string) $user->email));
    }

    /**
     * Lee la versión del MANIFEST de los mapas anatómicos. Se cachea contra el
     * mtime del archivo: en caliente no toca disco, y si el manifest cambia la
     * clave cambia sola.
     */
    private function anatomyVersion(): ?string
    {
        $path = public_path('anatomy/MANIFEST.json');
        if (! is_file($path)) {
            return null;
        }

        return \Illuminate\Support\Facades\Cache::remember(
            'anatomy.version.'.filemtime($path),
            3600,
            fn () => json_decode(file_get_contents($path), true)['version'] ?? null,
        );
    }
}
