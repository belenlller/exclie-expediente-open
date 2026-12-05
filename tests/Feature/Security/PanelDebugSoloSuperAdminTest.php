<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión de seguridad 2026-11-23: el panel de depuración (todas las rutas, roles, permisos y rutas de archivo del
 * servidor) solo para Super Admin. Antes bastaba ser Médico, Asistente o Enfermería y abrir la URL.
 */
class PanelDebugSoloSuperAdminTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        foreach (['Super Admin', 'Médico', 'Asistente', 'Enfermería'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);
        $this->withoutVite();
        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
    }

    private function usuario(string $rol): User
    {
        $u = User::factory()->create(['email' => uniqid('u').'@example.test', 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $this->org->id]);
        $u->assignRole($rol);
        $u->organizations()->attach($this->org->id);

        return $u;
    }

    public function test_personal_que_no_es_super_admin_no_abre_el_panel(): void
    {
        foreach (['Médico', 'Asistente', 'Enfermería'] as $rol) {
            $u = $this->usuario($rol);

            $this->actingAs($u)->get(route('admin.debug.index'))->assertForbidden();
            $this->actingAs($u)->get(route('v2.admin.debug.index'))->assertForbidden();
            $this->actingAs($u)->getJson(route('admin.debug.views'))->assertForbidden();
            $this->actingAs($u)->postJson(route('admin.debug.test-route'), ['route_name' => 'login'])->assertForbidden();
        }
    }

    public function test_super_admin_sigue_usando_el_panel(): void
    {
        $admin = $this->usuario('Super Admin');

        $this->actingAs($admin)->getJson(route('admin.debug.views'))->assertOk()->assertJsonStructure(['views', 'count']);
        $this->actingAs($admin)->postJson(route('admin.debug.test-route'), ['route_name' => 'login'])
            ->assertOk()->assertJson(['exists' => true]);
    }
}
