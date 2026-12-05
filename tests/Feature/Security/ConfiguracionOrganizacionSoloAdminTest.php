<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Revisión de seguridad 2026-11-23 (SettingsController): cambiar el rol de un miembro de la organización y ver la lista
 * de su personal es de quien administra la organización; sus datos fiscales y sanitarios (RFC, CLUES, logo), del
 * personal clínico miembro o de quien la administra. Antes bastaba tener sesión: una recepcionista podía darse el rol
 * 'admin' o 'reception' de la pivote, y un paciente o un no miembro cambiaba el RFC. Datos ficticios.
 */
class ConfiguracionOrganizacionSoloAdminTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $asistente;

    private User $medico;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        foreach (['Administrador', 'Médico', 'Asistente', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);
        $this->withoutVite();

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->org->forceFill(['rfc' => 'XAXX010101000'])->save();
        $this->asistente = $this->miembro('Asistente', 'staff');
        $this->medico = $this->miembro('Médico', 'doctor');
    }

    private function miembro(string $rol, string $rolPivote): User
    {
        $u = User::factory()->create(['email' => uniqid('m').'@example.test', 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $this->org->id]);
        $u->assignRole($rol);
        $u->organizations()->attach($this->org->id, ['role' => $rolPivote]);

        return $u;
    }

    private function rolPivote(User $u): ?string
    {
        return DB::table('organization_user')->where('organization_id', $this->org->id)->where('user_id', $u->id)->value('role');
    }

    public function test_un_miembro_sin_administracion_no_cambia_roles_ni_el_suyo(): void
    {
        $this->actingAs($this->asistente)
            ->patch(route('settings.users.role.update', $this->asistente), ['role' => 'admin'])
            ->assertForbidden();
        $this->actingAs($this->asistente)
            ->patch(route('settings.users.role.update', $this->medico), ['role' => 'reception'])
            ->assertForbidden();

        $this->assertSame('staff', $this->rolPivote($this->asistente));
        $this->assertSame('doctor', $this->rolPivote($this->medico));
    }

    public function test_quien_no_es_personal_clinico_miembro_no_cambia_los_datos_de_la_organizacion(): void
    {
        // Con current_organization_id pero sin ser miembro ni tener rol.
        $ajeno = User::factory()->create(['email' => uniqid('x').'@example.test', 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $this->org->id]);
        $this->actingAs($ajeno)
            ->post(route('settings.organization.update'), ['rfc' => 'MAL0101010AA', 'business_name' => 'Otra'])
            ->assertForbidden();

        // Paciente miembro de la organización.
        $paciente = $this->miembro('Paciente', 'member');
        $this->actingAs($paciente)
            ->post(route('settings.organization.update'), ['rfc' => 'MAL0101010AA'])
            ->assertForbidden();

        $this->assertSame('XAXX010101000', $this->org->fresh()->rfc);
    }

    public function test_el_medico_miembro_sigue_editando_los_datos_de_su_consultorio(): void
    {
        // Pivote 'doctor' (no 'admin'): restringir esto al admin de la pivote es la pregunta abierta de M-005 §7.
        $this->actingAs($this->medico)
            ->post(route('settings.organization.update'), ['rfc' => 'CLI0101010AA'])
            ->assertRedirect();

        $this->assertSame('CLI0101010AA', $this->org->fresh()->rfc);
    }

    public function test_la_lista_del_personal_solo_viaja_a_quien_administra(): void
    {
        $this->actingAs($this->asistente)->get(route('v2.settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->where('users', [])->where('doctors', []));

        $admin = $this->miembro('Administrador', 'admin');
        $this->actingAs($admin)->get(route('v2.settings.index'))
            ->assertOk()
            ->assertInertia(fn ($page) => $page->has('users', 3));
    }

    public function test_quien_administra_sigue_cambiando_roles_y_datos(): void
    {
        $admin = $this->miembro('Médico', 'admin');

        $this->actingAs($admin)
            ->patch(route('settings.users.role.update', $this->asistente), ['role' => 'reception'])
            ->assertRedirect();
        $this->assertSame('reception', $this->rolPivote($this->asistente));

        $this->actingAs($admin)
            ->post(route('settings.organization.update'), ['rfc' => 'CLI0101010AA'])
            ->assertRedirect();
        $this->assertSame('CLI0101010AA', $this->org->fresh()->rfc);
    }
}
