<?php

namespace Tests\Feature\Clinical\Quality;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Contexto común de las pruebas de calidad del dato en la consulta (auditoría 2026-10-02).
 */
trait QualityTestContext
{
    protected Organization $org;

    protected User $doctor;

    protected Patient $patient;

    protected function setUpQualityContext(): void
    {
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        Role::findOrCreate('Médico', 'web');
        Permission::findOrCreate('editar consulta', 'web');
        Role::findByName('Médico', 'web')->givePermissionTo('editar consulta');
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->doctor = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $this->org->id, 'name' => 'Dra. Prueba']);
        $this->doctor->assignRole('Médico');
        $this->doctor->organizations()->attach($this->org->id);
        $this->patient = Patient::factory()->create(['organization_id' => $this->org->id, 'created_by_user_id' => $this->doctor->id]);
        $this->patient->doctors()->attach($this->doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
    }

    protected function storeConsultation(array $payload = [])
    {
        return $this->actingAs($this->doctor)->post(route('v2.consultations.store'), $payload + [
            'patient_id' => $this->patient->id,
            'consulted_at' => now()->format('Y-m-d H:i:s'),
            'reason' => 'Control',
        ]);
    }
}
