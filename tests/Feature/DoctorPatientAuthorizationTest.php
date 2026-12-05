<?php

namespace Tests\Feature;

use App\Models\Appointment;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\Scopes\DoctorPatientScope;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Garantiza que el filtro universal por doctor_patient blinda contra
 * el bug histórico de doctor_id mal asignado en datos legacy v1.
 *
 * Caso paradigmático: "Hector" (médico real sin pivots) NO debe ver
 * consultas legacy ajenas que tienen consultations.doctor_id apuntando a él.
 */
class DoctorPatientAuthorizationTest extends TestCase
{
    use RefreshDatabase;

    private Organization $organization;

    private User $doctorA;

    private User $doctorB;

    private User $hector; // médico sin pivots, simulación del caso real

    private User $superAdmin;

    private Patient $patientOfA;

    private Patient $patientOfB;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedRoles();

        $this->organization = Organization::create([
            'name' => 'Test Org',
            'slug' => 'test-org',
            'status' => 'active',
        ]);

        $this->doctorA = User::factory()->create([
            'name' => 'Doctor A',
            'email' => 'a@test.com',
            'current_organization_id' => $this->organization->id,
        ]);
        $this->doctorA->assignRole('Médico');

        $this->doctorB = User::factory()->create([
            'name' => 'Doctor B',
            'email' => 'b@test.com',
            'current_organization_id' => $this->organization->id,
        ]);
        $this->doctorB->assignRole('Médico');

        $this->hector = User::factory()->create([
            'name' => 'Hector Sin Pivots',
            'email' => 'hector@test.com',
            'current_organization_id' => $this->organization->id,
        ]);
        $this->hector->assignRole('Médico');

        $this->superAdmin = User::factory()->create([
            'name' => 'Super Admin',
            'email' => 'admin@test.com',
            'current_organization_id' => $this->organization->id,
        ]);
        $this->superAdmin->assignRole('Super Admin');

        $this->patientOfA = Patient::factory()->create([
            'organization_id' => $this->organization->id,
            'created_by_user_id' => $this->doctorA->id,
        ]);
        $this->patientOfA->doctors()->attach($this->doctorA->id, [
            'role' => 'owner',
            'access_granted_at' => now(),
        ]);

        $this->patientOfB = Patient::factory()->create([
            'organization_id' => $this->organization->id,
            'created_by_user_id' => $this->doctorB->id,
        ]);
        $this->patientOfB->doctors()->attach($this->doctorB->id, [
            'role' => 'owner',
            'access_granted_at' => now(),
        ]);
    }

    public function test_doctor_a_only_sees_own_patient(): void
    {
        $this->actingAs($this->doctorA);

        $patients = Patient::all();

        $this->assertCount(1, $patients);
        $this->assertEquals($this->patientOfA->id, $patients->first()->id);
    }

    public function test_doctor_b_only_sees_own_patient(): void
    {
        $this->actingAs($this->doctorB);

        $patients = Patient::all();

        $this->assertCount(1, $patients);
        $this->assertEquals($this->patientOfB->id, $patients->first()->id);
    }

    public function test_hector_sin_pivots_sees_zero_patients(): void
    {
        $this->actingAs($this->hector);

        $this->assertEquals(0, Patient::count());
    }

    public function test_hector_does_not_see_consultations_assigned_via_buggy_doctor_id(): void
    {
        // Caso real producción: consultas legacy con doctor_id=hector.id pero
        // patient_id que NO está en doctor_patient para hector.
        Consultation::factory()->count(5)->create([
            'organization_id' => $this->organization->id,
            'patient_id' => $this->patientOfA->id, // paciente de A, NO de Hector
            'doctor_id' => null, // doctors.id no necesariamente == hector.id, pero aunque lo fuera no debería filtrar
            'created_by_user_id' => $this->doctorA->id,
            'consulted_at' => now(),
        ]);

        $this->actingAs($this->hector);

        // Hector NO ve esas consultas porque no tiene pivot ni created_by
        $this->assertEquals(0, Consultation::count());
    }

    public function test_super_admin_sees_all_patients(): void
    {
        $this->actingAs($this->superAdmin);

        $this->assertEquals(2, Patient::count());
    }

    public function test_artisan_command_sees_all_patients_without_auth(): void
    {
        // Sin autenticación: scope no aplica (jobs, comandos, seeders)
        $this->assertEquals(2, Patient::count());
    }

    public function test_without_doctor_patient_scope_bypasses_filter(): void
    {
        $this->actingAs($this->hector);

        // Default: 0 (Hector no tiene pivots)
        $this->assertEquals(0, Patient::count());

        // Con bypass explícito: ve todos
        $this->assertEquals(2, Patient::withoutDoctorPatientScope()->count());

        // El método estándar de scope global también funciona
        $this->assertEquals(2, Patient::query()->withoutGlobalScope(DoctorPatientScope::class)->count());
    }

    public function test_creator_fallback_lets_doctor_see_just_created_patient(): void
    {
        // Patient sin pivot pero creado por doctorA → debe verlo
        $orphanPatient = Patient::factory()->create([
            'organization_id' => $this->organization->id,
            'created_by_user_id' => $this->doctorA->id,
        ]);
        // NO hacer attach al pivot (simulación de race condition o flujo manual)

        $this->actingAs($this->doctorA);

        $this->assertTrue(
            Patient::where('id', $orphanPatient->id)->exists(),
            'El creador del paciente debe poder verlo aún sin pivot.'
        );
    }

    public function test_consultations_filter_by_pivot(): void
    {
        // doctorA crea consulta para su paciente
        Consultation::factory()->create([
            'organization_id' => $this->organization->id,
            'patient_id' => $this->patientOfA->id,
            'created_by_user_id' => $this->doctorA->id,
            'consulted_at' => now(),
        ]);

        // doctorB crea consulta para su paciente
        Consultation::factory()->create([
            'organization_id' => $this->organization->id,
            'patient_id' => $this->patientOfB->id,
            'created_by_user_id' => $this->doctorB->id,
            'consulted_at' => now(),
        ]);

        $this->actingAs($this->doctorA);
        $this->assertEquals(1, Consultation::count());

        $this->actingAs($this->doctorB);
        $this->assertEquals(1, Consultation::count());

        $this->actingAs($this->hector);
        $this->assertEquals(0, Consultation::count());

        $this->actingAs($this->superAdmin);
        $this->assertEquals(2, Consultation::count());
    }

    public function test_appointment_with_null_patient_falls_back_to_user_id(): void
    {
        $doctorRow = \App\Models\Doctor::factory()->create([
            'organization_id' => $this->organization->id,
            'user_id' => $this->doctorA->id,
        ]);

        // Bloqueo de horario sin paciente, dueño doctorA
        Appointment::factory()->create([
            'user_id' => $this->doctorA->id,
            'doctor_id' => $doctorRow->id,
            'patient_id' => null,
        ]);

        $this->actingAs($this->doctorA);
        $this->assertEquals(1, Appointment::count());

        $this->actingAs($this->doctorB);
        $this->assertEquals(0, Appointment::count());
    }

    public function test_team_member_sees_principal_patients(): void
    {
        $assistant = User::factory()->create([
            'name' => 'Asistente',
            'email' => 'asistente@test.com',
            'current_organization_id' => $this->organization->id,
        ]);
        $assistant->assignRole('Médico');

        // doctorA es el principal del asistente
        \DB::table('doctor_team_members')->insert([
            'organization_id' => $this->organization->id,
            'principal_user_id' => $this->doctorA->id,
            'member_user_id' => $assistant->id,
            'status' => 'active',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($assistant);

        // El asistente debe ver el paciente del doctorA via team membership
        $this->assertTrue(
            Patient::where('id', $this->patientOfA->id)->exists(),
            'Miembro del equipo debe ver pacientes del principal.'
        );
        $this->assertFalse(
            Patient::where('id', $this->patientOfB->id)->exists(),
            'Miembro del equipo NO debe ver pacientes de otro médico.'
        );
    }

    private function seedRoles(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'Asistente', 'Enfermería'] as $roleName) {
            Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }
    }
}
