<?php

namespace Tests\Feature;

use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * El buscador de «Consultas avanzadas» llamaba a User::searchTokens, que no existía: cualquier
 * búsqueda respondía 500 (recorrido 2026-11-28). Datos ficticios.
 */
class ConsultationsAdvancedAccessSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $superAdmin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        foreach (['Super Admin', 'Administrador', 'Médico', 'Asistente'] as $name) {
            Role::findOrCreate($name);
        }
        Permission::firstOrCreate(['name' => 'consultas avanzadas', 'guard_name' => 'web']);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->superAdmin = User::factory()->create([
            'name' => 'Administración Ficticia', 'current_organization_id' => $org->id,
            'is_onboarding_complete' => true, 'is_active' => true,
        ]);
        $this->superAdmin->assignRole('Super Admin');

        $this->medico('Dra. Ximena Ficticia', 'ximena@ejemplo.test', 'xficticia');
        $this->medico('Dr. Otro Ficticio', 'otro@ejemplo.test', null);
    }

    private function medico(string $name, string $email, ?string $legacyUsername): User
    {
        $u = User::factory()->create(['name' => $name, 'email' => $email, 'is_active' => true]);
        $u->forceFill(['legacy_username' => $legacyUsername])->save();
        $u->assignRole('Médico');

        return $u;
    }

    public function test_buscar_por_nombre_responde_y_filtra(): void
    {
        $this->actingAs($this->superAdmin)->get(route('settings.consultations-access.index', ['search' => 'ximena']))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->where('users.total', 1)
                ->where('users.data.0.email', 'ximena@ejemplo.test'));
    }

    public function test_buscar_por_correo_o_usuario_y_por_varias_palabras(): void
    {
        $this->actingAs($this->superAdmin)->get(route('settings.consultations-access.index', ['search' => 'otro@ejemplo']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('users.total', 1));

        $this->actingAs($this->superAdmin)->get(route('settings.consultations-access.index', ['search' => 'xficticia']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('users.total', 1));

        // Cada palabra debe estar en algún campo.
        $this->actingAs($this->superAdmin)->get(route('settings.consultations-access.index', ['search' => 'ficticia ximena']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('users.total', 1));
    }

    public function test_sin_coincidencias_regresa_vacio_y_los_comodines_son_literales(): void
    {
        $this->actingAs($this->superAdmin)->get(route('settings.consultations-access.index', ['search' => '%%']))
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('users.total', 0));
    }

    public function test_solo_super_admin_puede_buscar(): void
    {
        $medico = User::query()->where('email', 'ximena@ejemplo.test')->first();

        $this->actingAs($medico)->get(route('settings.consultations-access.index', ['search' => 'ximena']))
            ->assertForbidden();
    }
}
