<?php

namespace Tests\Feature;

use App\Domain\Clinical\Services\InformesAseguradoraService;
use App\Models\Consultation;
use App\Models\Organization;
use App\Models\Patient;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * 2026-11-02 (decisión de producto): las 6 aseguradoras con formato plano roto no se ofrecen ni se generan hasta rehacerlas.
 */
class AseguradorasPendientesTest extends TestCase
{
    use RefreshDatabase;

    public function test_las_seis_rotas_salen_pendientes_y_no_se_generan(): void
    {
        config(['scout.driver' => 'null']);
        Role::findOrCreate('Médico', 'web');
        Permission::findOrCreate('ver consultas', 'web');
        Role::findByName('Médico', 'web')->givePermissionTo('ver consultas');
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $org = Organization::create(['name' => 'Org', 'slug' => 'org', 'status' => 'active']);
        $doctor = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true, 'current_organization_id' => $org->id]);
        $doctor->assignRole('Médico');
        $doctor->organizations()->attach($org->id);
        $patient = Patient::factory()->create(['organization_id' => $org->id, 'created_by_user_id' => $doctor->id]);
        $patient->doctors()->attach($doctor->id, ['role' => 'owner', 'access_granted_at' => now()]);
        $c = Consultation::factory()->create(['organization_id' => $org->id, 'patient_id' => $patient->id, 'created_by_user_id' => $doctor->id]);

        $this->assertSame(['Allianz', 'Atlas', 'Banorte', 'HDI', 'Inbursa', 'SURA'], config('aseguradoras.pendientes'));
        $this->assertNotContains('Inbursa', InformesAseguradoraService::activeKeys());
        $this->assertContains('AXA', InformesAseguradoraService::activeKeys());
        $this->assertCount(9, InformesAseguradoraService::activeKeys());

        $list = collect($this->actingAs($doctor)->getJson(route('clinical.consultations.informes.index', $c))->assertOk()->json('aseguradoras'))->keyBy('key');
        $this->assertSame('pending', $list['Inbursa']['status']);
        $this->assertSame('active', $list['AXA']['status']);

        $this->actingAs($doctor)->postJson(route('clinical.consultations.informes.generate', $c), ['aseguradora' => 'SURA'])
            ->assertStatus(422)->assertJsonValidationErrors('aseguradora');
    }
}
