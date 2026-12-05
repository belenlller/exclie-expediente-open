<?php

namespace Tests\Feature\PatientPortal;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\PatientMedication;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * «Mis medicamentos» (API de la app) es capa reportada por el paciente: no hay validación del médico ni borrado
 * físico. Revisado 2026-11-09 junto con el hueco de vacunas: aquí "quitar" solo desactiva y solo dentro del propio
 * expediente. Esta prueba fija ese comportamiento. Datos ficticios.
 */
class PatientMedicationApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_quitar_un_medicamento_solo_lo_desactiva_y_solo_en_el_expediente_propio(): void
    {
        app()[PermissionRegistrar::class]->forgetCachedPermissions();
        foreach (['Médico', 'Administrador', 'Super Admin', 'Paciente', 'admin'] as $roleName) {
            Role::firstOrCreate(['name' => $roleName, 'guard_name' => 'web']);
        }
        $org = Organization::create(['name' => 'Demo Medicamentos', 'slug' => 'demo-medicamentos-app', 'status' => 'active']);
        $patientUser = User::factory()->create([
            'email' => 'paciente-medicamentos@example.com', 'current_organization_id' => $org->id, 'is_active' => true,
        ]);
        $patientUser->assignRole('Paciente');
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'user_id' => $patientUser->id]);
        $otro = Patient::factory()->create(['organization_id' => $org->id]);

        $propio = PatientMedication::create(['patient_id' => $patient->id, 'user_id' => $patientUser->id, 'name' => 'Medicamento ficticio A', 'active' => true]);
        $ajeno = PatientMedication::create(['patient_id' => $otro->id, 'name' => 'Medicamento ficticio B', 'active' => true]);

        $this->actingAs($patientUser, 'sanctum');

        $this->deleteJson('/api/patient/medicamentos/'.$ajeno->id)->assertOk();
        $this->assertDatabaseHas('patient_medications', ['id' => $ajeno->id, 'active' => true]);

        $this->deleteJson('/api/patient/medicamentos/'.$propio->id)->assertOk();
        // Se conserva el renglón (historial para el médico); solo deja de estar activo.
        $this->assertDatabaseHas('patient_medications', ['id' => $propio->id, 'active' => false]);

        $this->getJson('/api/patient/medicamentos')->assertOk()->assertJsonCount(0, 'items');
    }
}
