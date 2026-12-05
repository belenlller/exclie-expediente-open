<?php

namespace Tests\Feature\PatientPortal;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientShare;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Las notas internas del médico (patients.medical_notes) y el resto del modelo Patient no deben viajar al
 * navegador en las pantallas de "compartir mi información": ni al paciente, ni al visitante sin sesión que abre
 * el enlace, ni al médico invitado (que solo recibe las categorías que el paciente eligió). Datos ficticios.
 */
class PortalPatientModelLeakTest extends TestCase
{
    use RefreshDatabase;

    private const NOTA = 'NOTA-INTERNA-FICTICIA-7731 sospecha no comunicada al paciente';

    private const CURP = 'XEXX010101HNEXXXA4';

    public function test_el_paciente_no_recibe_las_notas_internas_en_la_pantalla_de_compartir(): void
    {
        [$patient, $patientUser] = $this->escenario();
        $this->compartir($patient, $patientUser, ['doctor_email' => 'invitado-ficticio@example.com']);

        $response = $this->actingAs($patientUser)->get(route('v2.portal.patient-shares.index', $patient->id));

        $response->assertOk();
        $response->assertDontSee('NOTA-INTERNA-FICTICIA-7731');
        $response->assertInertia(fn (Assert $page) => $page
            ->component('V2/Portal/Shares/Index')
            ->where('patient.id', $patient->id)
            ->missing('patient.medical_notes')
            ->missing('patient.curp')
            ->has('shares.data', 1)
            ->where('shares.data.0.doctor_email', 'invitado-ficticio@example.com')
            ->missing('shares.data.0.patient')
        );
    }

    public function test_el_paciente_solo_recibe_nombre_y_correo_del_medico_invitado(): void
    {
        [$patient, $patientUser, $organization] = $this->escenario();
        $doctor = User::factory()->create([
            'name' => 'Medico Invitado Ficticio',
            'email' => 'medico-invitado@example.com',
            'current_organization_id' => $organization->id,
            'professional_license' => 'CED-FICTICIA-99',
        ]);
        $doctor->assignRole('Médico');
        $this->compartir($patient, $patientUser, [
            'doctor_id' => $doctor->id, 'status' => 'active', 'accepted_at' => now(),
        ]);

        $response = $this->actingAs($patientUser)->get(route('v2.portal.patient-shares.index', $patient->id));

        $response->assertOk();
        $response->assertDontSee('CED-FICTICIA-99');
        $response->assertInertia(fn (Assert $page) => $page
            ->where('shares.data.0.doctor.name', 'Medico Invitado Ficticio')
            ->where('shares.data.0.doctor.email', 'medico-invitado@example.com')
            ->missing('shares.data.0.doctor.professional_license')
        );
    }

    public function test_el_visitante_sin_sesion_no_recibe_el_expediente_al_abrir_el_enlace(): void
    {
        [$patient, $patientUser] = $this->escenario();
        $share = $this->compartir($patient, $patientUser, ['doctor_email' => 'invitado-ficticio@example.com']);

        $response = $this->get(route('v2.patient-share.access', $share->share_token));

        $response->assertOk();
        $response->assertDontSee('NOTA-INTERNA-FICTICIA-7731');
        $response->assertDontSee(self::CURP);
        $response->assertInertia(fn (Assert $page) => $page
            ->component('V2/PatientShare/Register')
            ->where('share.doctor_email', 'invitado-ficticio@example.com')
            ->missing('share.patient')
            ->missing('share.patient_user')
        );
    }

    public function test_el_medico_invitado_no_recibe_el_modelo_completo_del_paciente(): void
    {
        [$patient, $patientUser, $organization] = $this->escenario();
        $doctor = User::factory()->create([
            'email' => 'medico-invitado@example.com',
            'current_organization_id' => $organization->id,
        ]);
        $doctor->assignRole('Médico');
        $share = $this->compartir($patient, $patientUser, [
            'doctor_id' => $doctor->id, 'status' => 'active', 'accepted_at' => now(),
        ]);
        $this->compartir($patient, $patientUser, ['doctor_email' => 'medico-invitado@example.com']);

        // Lista de accesos recibidos e invitaciones pendientes
        $lista = $this->actingAs($doctor)->get(route('v2.patient-shares.doctor-index'));
        $lista->assertOk();
        $lista->assertDontSee('NOTA-INTERNA-FICTICIA-7731');
        $lista->assertDontSee(self::CURP);
        $lista->assertInertia(fn (Assert $page) => $page
            ->component('V2/PatientShare/DoctorIndex')
            ->where('shares.data.0.patient.first_name', 'Fuga')
            ->where('shares.data.0.share_token', $share->share_token)
            ->missing('shares.data.0.patient.medical_notes')
            ->missing('shares.data.0.patient_user')
            ->where('pendingInvitations.0.patient.first_name', 'Fuga')
            ->missing('pendingInvitations.0.patient.medical_notes')
        );

        // Vista de lo compartido (solo diagnósticos): las notas internas no entran en ninguna categoría
        $vista = $this->actingAs($doctor)->get(route('v2.patient-share.access', $share->share_token));
        $vista->assertOk();
        $vista->assertDontSee('NOTA-INTERNA-FICTICIA-7731');
        $vista->assertDontSee(self::CURP);
        $vista->assertInertia(fn (Assert $page) => $page
            ->component('V2/PatientShare/View')
            ->where('patient.id', $patient->id)
            ->missing('share.patient')
            ->missing('share.patient_user')
        );
    }

    /** @return array{0: Patient, 1: User, 2: Organization} */
    private function escenario(): array
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'admin'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }

        $organization = Organization::create([
            'name' => 'Demo Fuga Portal',
            'slug' => 'demo-fuga-portal',
            'status' => 'active',
        ]);

        $patientUser = User::factory()->create([
            'email' => 'paciente-fuga@example.com',
            'current_organization_id' => $organization->id,
            'is_active' => true,
            'password_changed_at' => now(),
        ]);
        $patientUser->assignRole('Paciente');

        $patient = Patient::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $patientUser->id,
            'first_name' => 'Fuga',
            'paternal_last_name' => 'Ficticia',
            'email' => 'paciente-fuga@example.com',
            'curp' => self::CURP,
            'medical_notes' => self::NOTA,
        ]);

        return [$patient, $patientUser, $organization];
    }

    private function compartir(Patient $patient, User $patientUser, array $extra = []): PatientShare
    {
        return PatientShare::create(array_merge([
            'patient_id' => $patient->id,
            'patient_user_id' => $patientUser->id,
            'status' => 'pending',
            'shared_categories' => [PatientShare::CATEGORY_DIAGNOSES],
            'expires_at' => now()->addDays(30),
        ], $extra));
    }
}
