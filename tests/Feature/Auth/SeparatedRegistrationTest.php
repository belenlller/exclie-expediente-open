<?php

namespace Tests\Feature\Auth;

use App\Models\Doctor;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Registro separado médico/paciente (H-005, 2026-10-02): el alta self-service
 * exige perfil + aviso de privacidad y nunca usa la organización 1.
 */
class SeparatedRegistrationTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente', 'Administrador', 'Super Admin'] as $role) {
            Role::findOrCreate($role, 'web');
        }

        // La "org 1" grande de PROD: nadie debe caer aquí por registrarse.
        Organization::create(['name' => 'Clínica grande', 'slug' => 'clinica-grande', 'status' => 'active']);
    }

    public function test_register_screen_offers_profile_choice_and_accepts_perfil_query(): void
    {
        $this->get('/register?perfil=paciente')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Auth/Register', false)
                ->where('perfil', 'paciente'));

        $this->get('/v2/register?perfil=medico')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('perfil', 'medico'));

        $this->get('/register?perfil=hacker')
            ->assertInertia(fn (Assert $page) => $page->where('perfil', null));
    }

    public function test_registration_requires_profile_and_privacy_acceptance(): void
    {
        $this->post('/register', [
            'name' => 'Sin Perfil',
            'email' => 'sinperfil@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
        ])->assertSessionHasErrors(['perfil', 'acepta_aviso']);

        $this->assertGuest();
        $this->assertDatabaseMissing('users', ['email' => 'sinperfil@example.com']);
    }

    public function test_doctor_password_registration_gets_own_new_organization_never_org_1(): void
    {
        $response = $this->post('/register', [
            'perfil' => 'medico',
            'name' => 'Ana López Pérez',
            'email' => 'ana.medico@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'acepta_aviso' => '1',
        ]);

        $user = User::where('email', 'ana.medico@example.com')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('v2.onboarding.index'));

        $this->assertTrue($user->hasRole('Médico'));
        $this->assertFalse($user->hasRole('Paciente'));
        $this->assertSame(User::ACCOUNT_DOCTOR, $user->account_type);
        $this->assertSame('password', $user->registered_via);
        $this->assertNotNull($user->privacy_accepted_at);

        $this->assertNotNull($user->current_organization_id);
        $this->assertNotSame(1, (int) $user->current_organization_id);
        $org = Organization::find($user->current_organization_id);
        $this->assertSame(Organization::KIND_CLINIC, $org->kind);
        $this->assertStringContainsString('Ana López Pérez', $org->name);
        $this->assertTrue($user->organizations()->whereKey($org->id)->exists());

        $doctor = Doctor::where('user_id', $user->id)->firstOrFail();
        $this->assertSame($org->id, (int) $doctor->organization_id);
        $this->assertSame('Ana', $doctor->first_name);

        $this->assertTrue(Gate::forUser($user)->allows('access-clinical'));
    }

    public function test_patient_password_registration_is_isolated_without_clinical_access(): void
    {
        $response = $this->post('/register', [
            'perfil' => 'paciente',
            'name' => 'Luis Paciente',
            'email' => 'luis.paciente@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'acepta_aviso' => true,
        ]);

        $user = User::where('email', 'luis.paciente@example.com')->firstOrFail();

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('v2.portal.intake'));

        $this->assertTrue($user->hasRole('Paciente'));
        $this->assertFalse($user->hasRole('Médico'));
        $this->assertSame(User::ACCOUNT_PATIENT, $user->account_type);
        $this->assertTrue($user->isPatientOnly());

        // Organización personal aislada, nunca la 1, y SIN membresía.
        $org = Organization::find($user->current_organization_id);
        $this->assertNotSame(1, (int) $org->id);
        $this->assertSame(Organization::KIND_PATIENT_PERSONAL, $org->kind);
        $this->assertFalse($user->organizations()->exists());

        // Sin acceso al entorno clínico.
        $this->assertFalse(Gate::forUser($user)->allows('access-clinical'));
        $this->actingAs($user)->get('/v2/patients')->assertForbidden();
        $this->actingAs($user)->get('/v2/consultations')->assertForbidden();

        // El tablero lo manda a su cuestionario de entrada (aún sin expediente).
        $this->actingAs($user)->get('/v2/dashboard')->assertRedirect(route('v2.portal.intake'));

        // No pasa por el onboarding de médico ni puede convertirse en Médico.
        $this->actingAs($user)->post('/v2/onboarding', [
            'phone' => '6141234567', 'specialty' => 'X', 'professional_license' => '123', 'institution' => 'X',
        ])->assertRedirect();
        $this->assertFalse($user->fresh()->hasRole('Médico'));
    }

    public function test_patient_member_of_a_clinic_still_has_no_clinical_access(): void
    {
        // Caso sandbox demo / invitaciones viejas: paciente con membresía.
        $clinic = Organization::create(['name' => 'Consultorio', 'slug' => 'consultorio-x', 'status' => 'active']);
        $patientUser = User::factory()->create(['current_organization_id' => $clinic->id]);
        $patientUser->assignRole('Paciente');
        $patientUser->organizations()->attach($clinic->id, ['role' => 'member']);

        $this->assertFalse(Gate::forUser($patientUser)->allows('access-clinical'));

        // Un médico que además es paciente conserva su acceso clínico.
        $doctorPatient = User::factory()->create(['current_organization_id' => $clinic->id]);
        $doctorPatient->assignRole(['Paciente', 'Médico']);
        $doctorPatient->organizations()->attach($clinic->id, ['role' => 'member']);
        $this->assertTrue(Gate::forUser($doctorPatient)->allows('access-clinical'));
    }

    public function test_onboarding_without_organization_creates_own_org_instead_of_org_1(): void
    {
        $user = User::factory()->create(['current_organization_id' => null, 'is_onboarding_complete' => false, 'is_active' => true]);

        $this->actingAs($user)->post('/v2/onboarding', [
            'phone' => '6141234567',
            'specialty' => 'Medicina General',
            'professional_license' => '1234567',
            'institution' => 'UACH',
        ])->assertRedirect(route('v2.dashboard'));

        $user->refresh();
        $this->assertNotNull($user->current_organization_id);
        $this->assertNotSame(1, (int) $user->current_organization_id);
        $this->assertTrue($user->hasRole('Médico'));
    }

    public function test_onboarding_minimo_sin_telefono_ni_precio_no_inventa_servicios(): void
    {
        $user = User::factory()->create(['current_organization_id' => null, 'is_onboarding_complete' => false, 'is_active' => true]);

        $this->actingAs($user)->post('/v2/onboarding', [
            'specialty' => 'Medicina general', 'professional_license' => '1234567', 'institution' => 'UNAM',
        ])->assertSessionHasNoErrors()->assertRedirect(route('v2.dashboard'));

        $this->assertTrue($user->fresh()->is_onboarding_complete);
        $this->assertSame(0, \App\Models\MedicalService::where('user_id', $user->id)->count());
    }

    public function test_onboarding_con_precio_crea_servicios_con_ese_precio(): void
    {
        $user = User::factory()->create(['current_organization_id' => null, 'is_onboarding_complete' => false, 'is_active' => true]);

        $this->actingAs($user)->post('/v2/onboarding', [
            'specialty' => 'Medicina general', 'professional_license' => '1234567', 'institution' => 'UNAM', 'consult_price' => '650',
        ])->assertSessionHasNoErrors();

        $prices = \App\Models\MedicalService::where('user_id', $user->id)->pluck('price')->map(fn ($p) => (float) $p)->unique()->values()->all();
        $this->assertSame([650.0], $prices);
    }

    public function test_self_registered_patient_is_not_visible_to_doctors_of_other_orgs(): void
    {
        $this->post('/register', [
            'perfil' => 'paciente',
            'name' => 'María Aislada',
            'email' => 'maria@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'acepta_aviso' => '1',
        ]);
        $patientUser = User::where('email', 'maria@example.com')->firstOrFail();

        $this->actingAs($patientUser)->post('/v2/portal/historia-clinica/personales', [
            'first_name' => 'María',
            'paternal_last_name' => 'Aislada',
            'birth_date' => '1990-05-10',
            'sex' => 'F',
            'mobile_phone' => '6141112233',
        ])->assertSessionHasNoErrors();

        $patient = Patient::withoutGlobalScopes()->where('user_id', $patientUser->id)->firstOrFail();

        $clinic = Organization::create(['name' => 'Otro consultorio', 'slug' => 'otro-consultorio', 'status' => 'active']);
        $doctor = User::factory()->create(['current_organization_id' => $clinic->id, 'is_onboarding_complete' => true, 'is_active' => true]);
        $doctor->assignRole('Médico');
        $doctor->organizations()->attach($clinic->id, ['role' => 'member']);

        $this->actingAs($doctor);
        $this->assertFalse(Patient::query()->whereKey($patient->id)->exists());
        $this->assertFalse(Patient::visibleTo($doctor)->whereKey($patient->id)->exists());

        $status = $this->get('/v2/patients/'.$patient->id)->getStatusCode();
        $this->assertContains($status, [403, 404]);

        // Org 1 (la clínica grande) tampoco lo ve: ni siquiera está en su organización.
        $this->assertNotSame(1, (int) $patient->organization_id);
    }
}
