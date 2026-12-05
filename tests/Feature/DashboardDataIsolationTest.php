<?php

namespace Tests\Feature;

use App\Models\ClinicalResult;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class DashboardDataIsolationTest extends TestCase
{
    use RefreshDatabase;

    public function test_doctor_dashboard_only_shows_own_patients_data(): void
    {
        $this->seedRoles();

        $organization = Organization::create([
            'name' => 'Demo Medicos',
            'slug' => 'demo-medicos',
            'status' => 'active',
        ]);

        $doctorA = User::factory()->create([
            'name' => 'Doctor A',
            'email' => 'doctora@example.com',
            'current_organization_id' => $organization->id,
        ]);
        $doctorA->assignRole('Médico');

        $doctorB = User::factory()->create([
            'name' => 'Doctor B',
            'email' => 'doctorb@example.com',
            'current_organization_id' => $organization->id,
        ]);
        $doctorB->assignRole('Médico');

        $patientA = Patient::factory()->create([
            'organization_id' => $organization->id,
            'created_by_user_id' => $doctorA->id,
            'first_name' => 'PacienteA',
            'paternal_last_name' => 'PruebaA',
            'sex' => 'M',
        ]);

        $patientB = Patient::factory()->create([
            'organization_id' => $organization->id,
            'created_by_user_id' => $doctorB->id,
            'first_name' => 'PacienteB',
            'paternal_last_name' => 'PruebaB',
            'sex' => 'F',
        ]);

        // Como en el alta real (PatientController), cada médico queda como
        // titular en doctor_patient: es la fuente de verdad de visibilidad.
        $patientA->grantAccessTo($doctorA, 'owner', null, null, $doctorA->id);
        $patientB->grantAccessTo($doctorB, 'owner', null, null, $doctorB->id);

        // consulted_at es hora de pared del establecimiento (zona por omisión: America/Chihuahua). Con now() en UTC la
        // consulta caería «mañana» entre las 00:00 y las 06:00 UTC y la prueba fallaría según la hora de la corrida.
        $consultedAt = now('America/Chihuahua')->format('Y-m-d H:i:s');

        Consultation::factory()->create([
            'organization_id' => $organization->id,
            'patient_id' => $patientA->id,
            'created_by_user_id' => $doctorA->id,
            'consulted_at' => $consultedAt,
        ]);

        Consultation::factory()->create([
            'organization_id' => $organization->id,
            'patient_id' => $patientB->id,
            'created_by_user_id' => $doctorB->id,
            'consulted_at' => $consultedAt,
        ]);

        ClinicalResult::factory()->create([
            'organization_id' => $organization->id,
            'patient_id' => $patientA->id,
            'created_by_user_id' => $doctorA->id,
            'title' => 'Resultado A',
            'created_at' => now(),
        ]);

        ClinicalResult::factory()->create([
            'organization_id' => $organization->id,
            'patient_id' => $patientB->id,
            'created_by_user_id' => $doctorB->id,
            'title' => 'Resultado B',
            'created_at' => now(),
        ]);

        $this->actingAs($doctorA)
            ->get(route('v2.dashboard'))
            ->assertOk()
            // Tablero rehecho el 28-nov-2026: ya no hay «total de pacientes» ni «últimas consultas» (las últimas se
            // ven en Consultas). El aislamiento se comprueba en lo que sí muestra: sus consultas y sus resultados.
            ->assertInertia(fn (Assert $page) => $page
                ->component('V2/Dashboard')
                ->where('indicators.scope', 'propio')
                ->where('indicators.figures.totals.consultations', 1)
                ->where('resultsRecent', 1)
            );

        $searchResponse = $this->actingAs($doctorA)
            ->getJson(route('api.patients.search', ['query' => 'Paciente']));

        $searchResponse
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonPath('0.id', $patientA->id);
    }

    private function seedRoles(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente'] as $roleName) {
            Role::query()->firstOrCreate([
                'name' => $roleName,
                'guard_name' => 'web',
            ]);
        }
    }
}
