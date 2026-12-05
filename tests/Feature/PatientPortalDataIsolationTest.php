<?php

namespace Tests\Feature;

use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class PatientPortalDataIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_doctor_portal_only_shows_accessible_patients_and_blocks_direct_access(): void
    {
        $this->seedRoles();

        $organization = Organization::create([
            'name' => 'Demo Medicos',
            'slug' => 'demo-medicos-portal',
            'status' => 'active',
        ]);

        $doctorA = User::factory()->create([
            'name' => 'Doctor A',
            'email' => 'doctora-portal@example.com',
            'current_organization_id' => $organization->id,
        ]);
        $doctorA->assignRole('Médico');

        $doctorB = User::factory()->create([
            'name' => 'Doctor B',
            'email' => 'doctorb-portal@example.com',
            'current_organization_id' => $organization->id,
        ]);
        $doctorB->assignRole('Médico');

        $patientA = Patient::factory()->create([
            'organization_id' => $organization->id,
            'created_by_user_id' => $doctorA->id,
            'first_name' => 'PortalA',
            'paternal_last_name' => 'PacienteA',
            'sex' => 'M',
        ]);

        $patientB = Patient::factory()->create([
            'organization_id' => $organization->id,
            'created_by_user_id' => $doctorB->id,
            'first_name' => 'PortalB',
            'paternal_last_name' => 'PacienteB',
            'sex' => 'F',
        ]);

        // Como en el alta real (PatientController), cada médico queda como
        // titular en doctor_patient: es la fuente de verdad de visibilidad.
        $patientA->grantAccessTo($doctorA, 'owner', null, null, $doctorA->id);
        $patientB->grantAccessTo($doctorB, 'owner', null, null, $doctorB->id);

        Consultation::factory()->create([
            'organization_id' => $organization->id,
            'patient_id' => $patientA->id,
            'created_by_user_id' => $doctorA->id,
            'consulted_at' => now()->subHour(),
        ]);

        Consultation::factory()->create([
            'organization_id' => $organization->id,
            'patient_id' => $patientB->id,
            'created_by_user_id' => $doctorB->id,
            'consulted_at' => now()->subHour(),
        ]);

        $this->actingAs($doctorA)
            ->get(route('portal.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/PatientPortal/Index')
                ->where('isDoctor', true)
                ->has('recentPatients', 1)
                ->where('recentPatients.0.id', $patientA->id)
            );

        $this->actingAs($doctorA)
            ->getJson(route('portal.api.search-patients', ['query' => 'Portal']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $patientA->id);

        $this->actingAs($doctorA)
            ->get(route('portal.patient.summary', $patientB->id))
            // El DoctorPatientScope oculta al paciente ajeno en el route
            // binding: 404 (no revela que el expediente existe).
            ->assertNotFound();
    }

    private function seedRoles(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'admin'] as $roleName) {
            Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }
    }
}
