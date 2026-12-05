<?php

namespace Tests\Feature\PatientPortal;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientVaccine;
use App\Models\User;
use App\Models\VaccineScheduleItem;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cobertura de la cartilla de vacunación en el portal WEB (paridad con la
 * app móvil, ver PatientVaccineController de routes/api.php): props de
 * Inertia (vaccine_country/vaccine_schedule/patient_vaccines) y las
 * acciones portal.vaccines.store/destroy con las que el paciente registra
 * sus propias vacunas.
 */
class PatientPortalVaccinesTest extends TestCase
{
    use RefreshDatabase;

    public function test_patient_portal_index_exposes_vaccine_props(): void
    {
        $this->seedRoles();

        $organization = Organization::create([
            'name' => 'Demo Vacunas',
            'slug' => 'demo-vacunas-portal',
            'status' => 'active',
        ]);

        $patientUser = User::factory()->create([
            'name' => 'Paciente Vacunas',
            'email' => 'paciente-vacunas@example.com',
            'current_organization_id' => $organization->id,
            'preferred_region' => 'US',
            'is_active' => true,
            'password_changed_at' => now(),
        ]);
        $patientUser->assignRole('Paciente');

        $patient = Patient::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $patientUser->id,
            'first_name' => 'Vacunas',
            'paternal_last_name' => 'Test',
            'sex' => 'F',
        ]);

        VaccineScheduleItem::create([
            'country' => 'US', 'code' => 'TESTVAX', 'name' => 'Test Vaccine',
            'lang' => 'en', 'disease' => 'Test disease', 'recommended_age' => 'At birth',
            'doses' => 1, 'sort_order' => 0, 'is_covid' => false,
        ]);
        VaccineScheduleItem::create([
            'country' => 'INTL', 'code' => 'COVID19', 'name' => 'COVID-19',
            'lang' => 'en', 'disease' => 'COVID-19', 'recommended_age' => 'Per campaign',
            'doses' => 1, 'sort_order' => 1, 'is_covid' => true,
        ]);

        $response = $this->actingAs($patientUser)->get(route('portal.index'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->component('V2/PatientPortal/Index')
            ->where('vaccine_country', 'US')
            ->has('vaccine_schedule', 2)
            ->has('patient_vaccines', 0)
        );
    }

    public function test_patient_can_store_and_delete_own_vaccine_from_web(): void
    {
        $this->seedRoles();

        $organization = Organization::create([
            'name' => 'Demo Vacunas 2',
            'slug' => 'demo-vacunas-portal-2',
            'status' => 'active',
        ]);

        $patientUser = User::factory()->create([
            'email' => 'paciente-vacunas-2@example.com',
            'current_organization_id' => $organization->id,
            'is_active' => true,
            'password_changed_at' => now(),
        ]);
        $patientUser->assignRole('Paciente');

        $patient = Patient::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $patientUser->id,
        ]);

        $this->actingAs($patientUser)
            ->post(route('portal.vaccines.store'), [
                'vaccine_name' => 'Influenza',
                'dose_label' => 'Anual',
                'applied_on' => now()->subMonth()->toDateString(),
                'is_covid' => false,
            ])
            ->assertRedirect();

        $this->assertDatabaseHas('patient_vaccines', [
            'patient_id' => $patient->id,
            'vaccine_name' => 'Influenza',
            'country' => 'MX', // sin preferred_region/language explícitos -> default MX
        ]);

        $vaccine = PatientVaccine::where('patient_id', $patient->id)->firstOrFail();

        $this->actingAs($patientUser)
            ->delete(route('portal.vaccines.destroy', $vaccine->id))
            ->assertRedirect();

        $this->assertDatabaseMissing('patient_vaccines', ['id' => $vaccine->id]);
    }

    public function test_patient_cannot_delete_a_vaccine_validated_by_the_doctor(): void
    {
        [$patient, $patientUser, $doctor] = $this->escenarioBorrado('validada');

        $validada = PatientVaccine::create([
            'patient_id' => $patient->id, 'user_id' => $patientUser->id, 'vaccine_name' => 'Hepatitis B',
            'applied_on' => now()->subYear()->toDateString(), 'validated_at' => now(), 'validated_by_user_id' => $doctor->id,
        ]);

        $this->actingAs($patientUser)
            ->delete(route('portal.vaccines.destroy', $validada->id))
            ->assertForbidden();
        $this->assertDatabaseHas('patient_vaccines', ['id' => $validada->id]);

        // API de la app: misma regla.
        $this->actingAs($patientUser, 'sanctum')
            ->deleteJson('/api/patient/vacunas/'.$validada->id)
            ->assertForbidden();
        $this->assertDatabaseHas('patient_vaccines', ['id' => $validada->id]);

        // La pantalla le dice al paciente cuál puede borrar.
        $propia = PatientVaccine::create([
            'patient_id' => $patient->id, 'user_id' => $patientUser->id, 'vaccine_name' => 'Influenza',
            'applied_on' => now()->subYears(5)->toDateString(),
        ]);
        $this->actingAs($patientUser)->get(route('portal.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('patient_vaccines', 2)
                ->where('patient_vaccines.0.id', $validada->id)
                ->where('patient_vaccines.0.can_delete', false)
                ->where('patient_vaccines.1.id', $propia->id)
                ->where('patient_vaccines.1.can_delete', true)
            );
    }

    public function test_patient_cannot_delete_a_vaccine_registered_by_someone_else(): void
    {
        [$patient, $patientUser, $doctor] = $this->escenarioBorrado('ajena');

        // Registrada por el médico en el expediente del paciente, y otra sin autor (cuenta borrada).
        $delMedico = PatientVaccine::create([
            'patient_id' => $patient->id, 'user_id' => $doctor->id, 'vaccine_name' => 'Tétanos',
        ]);
        $sinAutor = PatientVaccine::create([
            'patient_id' => $patient->id, 'user_id' => null, 'vaccine_name' => 'BCG',
        ]);

        foreach ([$delMedico, $sinAutor] as $vacuna) {
            $this->actingAs($patientUser)
                ->delete(route('portal.vaccines.destroy', $vacuna->id))
                ->assertForbidden();
            $this->actingAs($patientUser, 'sanctum')
                ->deleteJson('/api/patient/vacunas/'.$vacuna->id)
                ->assertForbidden();
            $this->assertDatabaseHas('patient_vaccines', ['id' => $vacuna->id]);
        }

        // Vacuna del expediente de OTRO paciente: 404, sin revelar que existe.
        $otroPaciente = Patient::factory()->create(['organization_id' => $patient->organization_id]);
        $ajena = PatientVaccine::create([
            'patient_id' => $otroPaciente->id, 'user_id' => $patientUser->id, 'vaccine_name' => 'Sarampión',
        ]);
        $this->actingAs($patientUser)
            ->delete(route('portal.vaccines.destroy', $ajena->id))
            ->assertNotFound();
        $this->actingAs($patientUser, 'sanctum')
            ->deleteJson('/api/patient/vacunas/'.$ajena->id)
            ->assertNotFound();
        $this->assertDatabaseHas('patient_vaccines', ['id' => $ajena->id]);
    }

    public function test_patient_can_delete_own_unvalidated_vaccine_from_the_app_api(): void
    {
        [$patient, $patientUser] = $this->escenarioBorrado('api');

        $propia = PatientVaccine::create([
            'patient_id' => $patient->id, 'user_id' => $patientUser->id, 'vaccine_name' => 'Influenza',
        ]);

        $this->actingAs($patientUser, 'sanctum')
            ->deleteJson('/api/patient/vacunas/'.$propia->id)
            ->assertOk();
        $this->assertDatabaseMissing('patient_vaccines', ['id' => $propia->id]);
    }

    /** @return array{0: Patient, 1: User, 2: User} */
    private function escenarioBorrado(string $sufijo): array
    {
        $this->seedRoles();

        $organization = Organization::create([
            'name' => 'Demo Vacunas '.$sufijo,
            'slug' => 'demo-vacunas-'.$sufijo,
            'status' => 'active',
        ]);

        $doctor = User::factory()->create([
            'email' => "medico-vacunas-{$sufijo}@example.com",
            'current_organization_id' => $organization->id,
        ]);
        $doctor->assignRole('Médico');

        $patientUser = User::factory()->create([
            'email' => "paciente-vacunas-{$sufijo}@example.com",
            'current_organization_id' => $organization->id,
            'is_active' => true,
            'password_changed_at' => now(),
        ]);
        $patientUser->assignRole('Paciente');

        $patient = Patient::factory()->create([
            'organization_id' => $organization->id,
            'user_id' => $patientUser->id,
        ]);

        return [$patient, $patientUser, $doctor];
    }

    private function seedRoles(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'admin'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }
    }
}
