<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\Patient;
use App\Models\PsychCrisisFlag;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Vista de banderas de crisis: pacientes jamás; médico solo SUS pacientes;
 * atender registra quién y cuándo.
 */
class CrisisFlagsTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        foreach (['Médico', 'Paciente', 'Super Admin'] as $r) {
            Role::query()->firstOrCreate(['name' => $r, 'guard_name' => 'web']);
        }
    }

    public function test_paciente_no_ve_banderas(): void
    {
        $p = User::factory()->create(['is_active' => true, 'password_changed_at' => now()]);
        $p->assignRole('Paciente');
        $this->actingAs($p)->get('/v2/crisis-flags')->assertStatus(403);
    }

    public function test_admin_ve_y_atiende_bandera(): void
    {
        $org = Organization::create(['name' => 'O', 'slug' => 'o', 'status' => 'active']);
        $admin = User::factory()->create(['is_onboarding_complete' => true, 'is_active' => true]);
        $admin->assignRole('Super Admin');
        $patient = Patient::factory()->create(['organization_id' => $org->id]);
        $flag = PsychCrisisFlag::create([
            'organization_id' => $org->id, 'patient_id' => $patient->id,
            'level' => 'crisis', 'detected_at' => now(),
        ]);

        $this->actingAs($admin)->get('/v2/crisis-flags')->assertOk();
        $this->actingAs($admin)->patch('/v2/crisis-flags/'.$flag->id.'/ack')->assertRedirect();
        $this->assertDatabaseHas('psych_crisis_flags', [
            'id' => $flag->id, 'acknowledged_by_user_id' => $admin->id,
        ]);
        $this->assertNotNull($flag->fresh()->acknowledged_at);
    }
}
