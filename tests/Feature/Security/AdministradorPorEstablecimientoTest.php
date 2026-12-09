<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Un Administrador gestiona solo a los usuarios de su(s) propio(s) establecimiento(s); el Super Admin, a los de
 * todos. Antes UserController::authorizeManageUser dejaba salir
 * a cualquier Administrador sin mirar nada: desactivaba o cambiaba el rol de cuentas de otro establecimiento, incluido
 * un Super Admin. Datos ficticios.
 */
class AdministradorPorEstablecimientoTest extends TestCase
{
    use RefreshDatabase;

    private Organization $orgA;

    private Organization $orgB;

    private User $adminA;

    private User $usuarioA;

    private User $usuarioB;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        $this->withoutVite();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente', 'Enfermería'] as $rol) {
            Role::findOrCreate($rol, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $this->orgA = Organization::create(['name' => 'Org A', 'slug' => 'org-a-'.uniqid(), 'status' => 'active']);
        $this->orgB = Organization::create(['name' => 'Org B', 'slug' => 'org-b-'.uniqid(), 'status' => 'active']);

        $this->adminA = $this->usuario('admin-org-admin-a', 'Administrador', $this->orgA);
        $this->usuarioA = $this->usuario('admin-org-usuario-a', 'Asistente', $this->orgA);
        $this->usuarioB = $this->usuario('admin-org-usuario-b', 'Asistente', $this->orgB);
    }

    private function usuario(string $alias, string $rol, ?Organization $org): User
    {
        $u = User::factory()->create([
            'email' => "{$alias}@example.test", 'is_onboarding_complete' => true, 'is_active' => true,
            'current_organization_id' => $org?->id,
        ]);
        $u->assignRole($rol);
        if ($org) {
            $u->organizations()->attach($org->id);
        }

        return $u;
    }

    private function rolesDe(User $u): array
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh()->getRoleNames()->all();
    }

    // ── El abuso ya no funciona ─────────────────────────────────────────────

    public function test_el_administrador_no_desactiva_a_un_usuario_de_otro_establecimiento(): void
    {
        $this->actingAs($this->adminA)->patch(route('admin.users.toggle', $this->usuarioB))->assertNotFound();

        $this->assertTrue((bool) $this->usuarioB->fresh()->is_active);
    }

    public function test_el_administrador_no_cambia_el_rol_de_un_usuario_de_otro_establecimiento(): void
    {
        $this->actingAs($this->adminA)->put(route('admin.users.role', $this->usuarioB), ['role' => 'Administrador'])
            ->assertNotFound();

        $this->assertSame(['Asistente'], $this->rolesDe($this->usuarioB));
    }

    public function test_el_administrador_no_gestiona_a_un_super_admin_ni_de_su_establecimiento(): void
    {
        $super = $this->usuario('admin-org-super-en-a', 'Super Admin', $this->orgA);

        $this->actingAs($this->adminA)->patch(route('admin.users.toggle', $super))->assertNotFound();
        $this->actingAs($this->adminA)->put(route('admin.users.role', $super), ['role' => 'Asistente'])->assertNotFound();

        $this->assertTrue((bool) $super->fresh()->is_active);
        $this->assertSame(['Super Admin'], $this->rolesDe($super));
    }

    public function test_el_administrador_sin_establecimiento_actual_no_lista_a_todos(): void
    {
        $adminSinOrg = $this->usuario('admin-org-admin-sin-org', 'Administrador', null);

        $this->actingAs($adminSinOrg)->get(route('admin.users.index'))->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->has('users.data', 1)
                ->where('users.data.0.id', $adminSinOrg->id));
    }

    public function test_el_administrador_sin_establecimiento_no_crea_usuarios(): void
    {
        $adminSinOrg = $this->usuario('admin-org-admin-sin-org2', 'Administrador', null);

        $this->actingAs($adminSinOrg)->post(route('admin.users.store'), [
            'name' => 'Persona Ficticia', 'email' => 'admin-org-nueva@example.test', 'password' => 'Ficticia-12345',
            'role' => 'Administrador',
        ])->assertForbidden();

        $this->assertDatabaseMissing('users', ['email' => 'admin-org-nueva@example.test']);
    }

    // ── Los usos legítimos siguen funcionando ───────────────────────────────

    public function test_el_administrador_sigue_gestionando_a_los_de_su_establecimiento(): void
    {
        $this->actingAs($this->adminA)->patch(route('admin.users.toggle', $this->usuarioA))->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->usuarioA->fresh()->is_active);

        $this->actingAs($this->adminA)->put(route('admin.users.role', $this->usuarioA), ['role' => 'Enfermería'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Enfermería'], $this->rolesDe($this->usuarioA));
    }

    public function test_el_administrador_lista_a_los_de_su_establecimiento_y_no_a_los_de_otro(): void
    {
        $this->actingAs($this->adminA)->get(route('admin.users.index'))->assertOk()
            ->assertInertia(function (AssertableInertia $page) {
                $ids = collect($page->toArray()['props']['users']['data'])->pluck('id')->all();
                $this->assertContains($this->usuarioA->id, $ids);
                $this->assertNotContains($this->usuarioB->id, $ids);
            });
    }

    public function test_el_administrador_de_dos_establecimientos_gestiona_a_los_de_ambos(): void
    {
        $this->adminA->organizations()->attach($this->orgB->id);

        $this->actingAs($this->adminA)->patch(route('admin.users.toggle', $this->usuarioB))->assertSessionHasNoErrors();

        $this->assertFalse((bool) $this->usuarioB->fresh()->is_active);
    }

    public function test_el_administrador_crea_usuarios_en_su_establecimiento(): void
    {
        $this->actingAs($this->adminA)->post(route('admin.users.store'), [
            'name' => 'Persona Ficticia', 'email' => 'admin-org-creada@example.test', 'password' => 'Ficticia-12345',
            'role' => 'Administrador',
        ])->assertSessionHasNoErrors();

        $this->assertDatabaseHas('users', ['email' => 'admin-org-creada@example.test', 'current_organization_id' => $this->orgA->id]);
    }

    public function test_el_super_admin_gestiona_usuarios_de_cualquier_establecimiento(): void
    {
        $super = $this->usuario('admin-org-super', 'Super Admin', $this->orgB);

        $this->actingAs($super)->patch(route('admin.users.toggle', $this->usuarioA))->assertSessionHasNoErrors();
        $this->assertFalse((bool) $this->usuarioA->fresh()->is_active);

        $this->actingAs($super)->put(route('admin.users.role', $this->usuarioA), ['role' => 'Administrador'])
            ->assertSessionHasNoErrors();
        $this->assertSame(['Administrador'], $this->rolesDe($this->usuarioA));

        $this->actingAs($super)->get(route('admin.users.index'))->assertOk()
            ->assertInertia(function (AssertableInertia $page) {
                $ids = collect($page->toArray()['props']['users']['data'])->pluck('id')->all();
                $this->assertContains($this->usuarioA->id, $ids);
                $this->assertContains($this->usuarioB->id, $ids);
            });
    }
}
