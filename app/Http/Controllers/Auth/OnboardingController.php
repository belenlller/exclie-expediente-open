<?php

namespace App\Http\Controllers\Auth;

use App\Domain\Identity\Actions\CreateDoctorOrganizationAction;
use App\Http\Controllers\Controller;
use App\Models\Doctor;
use App\Models\MedicalService;
use App\Rules\ValidCurp;
use Database\Seeders\DefaultTemplatesSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;

class OnboardingController extends Controller
{
    /**
     * Show the onboarding form.
     */
    public function index()
    {
        $user = Auth::user();

        // If already completed (o es paciente: su onboarding es el cuestionario
        // de entrada del portal), redirect to dashboard
        if ($user->is_onboarding_complete || $user->isPatientOnly() || $user->skipsDoctorOnboarding()) {
            return redirect()->route('dashboard');
        }

        return Inertia::render('Auth/Onboarding', [
            'user' => $user,
        ]);
    }

    /**
     * Store the onboarding details.
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            // Minimización de datos (LFPDPPP 2025, 2026-10-19): solo lo que exige la receta es obligatorio
            // (cédula, especialidad, institución: RIS art. 29 / RAM art. 64). Teléfono y precio son opcionales.
            'phone' => 'nullable|string|max:20',
            'specialty' => 'required|string|max:100',
            'professional_license' => 'required|string|max:50',
            'institution' => 'required|string|max:255',
            'curp' => ['nullable', 'string', 'size:18', new ValidCurp(Auth::user()?->curp)],
            'consult_price' => 'nullable|numeric|min:0|max:1000000',
        ]);

        $user = Auth::user();

        // El onboarding es solo de médico: un paciente nunca debe convertirse
        // en Médico por pasar por aquí.
        if ($user->isPatientOnly()) {
            return redirect()->route('v2.portal.index');
        }

        // Tampoco el personal que ya tiene su rol (Asistente, Enfermería, Administrador...): antes terminaba aquí y se
        // le sumaba el rol Médico, con sus permisos clínicos. No se toca nada de su cuenta.
        if ($user->skipsDoctorOnboarding()) {
            return redirect()->route('v2.dashboard');
        }

        // Antes: `?? 1` mandaba a cualquier cuenta sin organización a la org 1
        // (clínica real con cientos de miles de pacientes) — H-005. Ahora el
        // médico sin organización recibe la suya propia.
        $orgId = $user->current_organization_id
            ?: app(CreateDoctorOrganizationAction::class)->execute($user)->id;

        // Parsear nombre con seguridad (soporta 1, 2 o 3+ partes)
        $nameParts = preg_split('/\s+/', trim($user->name));
        $firstName = $nameParts[0] ?? '';
        $paternalLast = $nameParts[1] ?? '';
        $maternalLast = $nameParts[2] ?? '';

        DB::transaction(function () use ($user, $orgId, $validated, $firstName, $paternalLast, $maternalLast) {
            // 1. Marcar onboarding completo, asignar organización y persistir campos profesionales en users
            $fill = [
                'is_onboarding_complete'  => true,
                'current_organization_id' => $orgId,
                'mobile_phone'         => $validated['phone'] ?? null,
                'specialty'            => $validated['specialty'],
                'professional_license' => $validated['professional_license'],
                'institution'          => $validated['institution'],
            ];
            if (! empty($validated['curp'])) {
                $fill['curp'] = strtoupper($validated['curp']);
            }
            $user->forceFill($fill)->save();

            // 2. Asegurar que el usuario esté en el pivot organization_user
            $user->organizations()->syncWithoutDetaching([$orgId]);

            // 3. Crear o actualizar perfil de Doctor (tabla doctors para relaciones clínicas)
            Doctor::updateOrCreate(
                ['user_id' => $user->id],
                [
                    'organization_id'      => $orgId,
                    'first_name'           => $firstName,
                    'paternal_last_name'   => $paternalLast,
                    'maternal_last_name'   => $maternalLast,
                    'email'                => $user->email,
                    'phone'                => $validated['phone'] ?? null,
                    'specialty'            => $validated['specialty'],
                    'professional_license' => $validated['professional_license'],
                    'institution'          => $validated['institution'],
                ]
            );

            // 4. Asignar rol 'Médico' si no tiene rol clínico
            if (! $user->hasRole('Médico') && ! $user->hasRole('Super Admin')) {
                $user->assignRole('Médico');
            }
        }, attempts: 3);

        // Crear templates y servicios por defecto (fuera de la transacción, no es crítico)
        DefaultTemplatesSeeder::createForUser($user->id);

        // Servicios de consulta SOLO con el precio que el médico indicó. Antes se inventaban a $100 y cada
        // consulta salía "por cobrar" con ese monto (reporte de una médica usuaria 2026-10-14).
        if (isset($validated['consult_price']) && $validated['consult_price'] !== '') {
            $defaultServices = [
                ['name' => 'Consulta de Primera Vez', 'code' => 'CONS-001'],
                ['name' => 'Consulta Subsecuente', 'code' => 'CONS-002'],
            ];
            foreach ($defaultServices as $svc) {
                MedicalService::firstOrCreate(
                    ['user_id' => $user->id, 'name' => $svc['name'], 'type' => 'service'],
                    ['price' => (float) $validated['consult_price'], 'code' => $svc['code']],
                );
            }
        }

        return redirect()->route('v2.dashboard')->with('success', '¡Perfil completado! Bienvenido a Exclie.');
    }
}
