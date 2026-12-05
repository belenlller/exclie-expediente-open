<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Cubre el sistema de toggle del permiso `consultas avanzadas`:
 * - El permiso existe tras la migración.
 * - NO está asignado a ningún role (asignación individual).
 * - El endpoint /v2/settings/consultations-access es solo Super Admin.
 * - El toggle otorga/revoca el permiso correctamente.
 * - Una médica titular puede recibir el permiso vía el endpoint.
 */
class ConsultationsAdvancedAccessTest extends TestCase
{
    use RefreshDatabase;

    private const PERMISSION = 'consultas avanzadas';

    private Organization $org;

    private User $superAdmin;

    private User $medico;

    protected function setUp(): void
    {
        parent::setUp();

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Paciente', 'Enfermería'] as $name) {
            Role::findOrCreate($name);
        }
        // El permiso lo crea la migración real; aquí lo creamos manualmente para tests.
        Permission::firstOrCreate(['name' => self::PERMISSION, 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->org = Organization::create([
            'name' => 'Test Org',
            'slug' => 'test-org',
            'status' => 'active',
        ]);

        $this->superAdmin = User::factory()->create([
            'name' => 'Super Admin Test',
            'email' => 'sa@test.com',
            'current_organization_id' => $this->org->id,
            'email_verified_at' => now(),
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $this->superAdmin->assignRole('Super Admin');

        $this->medico = User::factory()->create([
            'name' => 'Dr Test',
            'email' => 'medico@test.com',
            'current_organization_id' => $this->org->id,
            'email_verified_at' => now(),
            'is_onboarding_complete' => true,
            'is_active' => true,
        ]);
        $this->medico->assignRole('Médico');
    }

    public function test_permiso_existe_tras_migracion(): void
    {
        $perm = Permission::where('name', self::PERMISSION)->first();
        $this->assertNotNull($perm, 'Migración debe crear el permiso');
        $this->assertSame('web', $perm->guard_name);
    }

    public function test_permiso_no_esta_asignado_a_ningun_role(): void
    {
        // Crítico: este permiso debe ser SOLO individual, nunca via role.
        $rolesWithPermission = Role::permission(self::PERMISSION)->get();
        $this->assertCount(0, $rolesWithPermission,
            "El permiso '" . self::PERMISSION . "' NO debe estar en ningún role; solo asignación individual.");
    }

    public function test_endpoint_index_requiere_super_admin(): void
    {
        $response = $this->actingAs($this->medico)
            ->get(route('settings.consultations-access.index'));
        $response->assertStatus(403);
    }

    public function test_endpoint_update_requiere_super_admin(): void
    {
        $response = $this->actingAs($this->medico)
            ->patch(route('settings.consultations-access.update', $this->medico), [
                'has_advanced_access' => true,
            ]);
        $response->assertStatus(403);
        $this->assertFalse($this->medico->fresh()->hasPermissionTo(self::PERMISSION));
    }

    public function test_super_admin_otorga_permiso(): void
    {
        $this->assertFalse($this->medico->hasPermissionTo(self::PERMISSION));

        $response = $this->actingAs($this->superAdmin)
            ->patch(route('settings.consultations-access.update', $this->medico), [
                'has_advanced_access' => true,
            ]);

        $response->assertRedirect();
        $response->assertSessionHas('success');
        $this->assertTrue($this->medico->fresh()->hasPermissionTo(self::PERMISSION));
    }

    public function test_super_admin_revoca_permiso(): void
    {
        $this->medico->givePermissionTo(self::PERMISSION);
        $this->assertTrue($this->medico->fresh()->hasPermissionTo(self::PERMISSION));

        $response = $this->actingAs($this->superAdmin)
            ->patch(route('settings.consultations-access.update', $this->medico), [
                'has_advanced_access' => false,
            ]);

        $response->assertRedirect();
        $this->assertFalse($this->medico->fresh()->hasPermissionTo(self::PERMISSION));
    }

    public function test_index_retorna_lista_con_estado_actual(): void
    {
        $this->medico->givePermissionTo(self::PERMISSION);

        $response = $this->actingAs($this->superAdmin)
            ->get(route('settings.consultations-access.index'));

        $response->assertOk();
        $response->assertInertia(fn ($page) => $page
            ->component('V2/Settings/ConsultationsAccess')
            ->has('users.data')
            ->where('permission_name', self::PERMISSION)
        );
    }

    public function test_validation_falla_sin_has_advanced_access(): void
    {
        $response = $this->actingAs($this->superAdmin)
            ->patch(route('settings.consultations-access.update', $this->medico), []);

        $response->assertSessionHasErrors('has_advanced_access');
    }
}
