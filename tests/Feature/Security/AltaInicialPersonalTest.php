<?php

namespace Tests\Feature\Security;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * El personal creado desde Usuarios (Asistente, Enfermería, Administrador) nacía con el alta inicial pendiente, el
 * middleware lo mandaba a /v2/onboarding y al terminarla OnboardingController le asignaba el rol Médico, con sus
 * permisos clínicos. Datos ficticios.
 */
class AltaInicialPersonalTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    private User $medica;

    private User $superAdmin;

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

        $this->org = Organization::create(['name' => 'Org Alta', 'slug' => 'org-alta-'.uniqid(), 'status' => 'active']);
        $this->medica = $this->usuario('alta-medica', 'Médico', true);
        $this->superAdmin = $this->usuario('alta-super', 'Super Admin', true);
    }

    private function usuario(string $alias, ?string $rol, bool $altaCompleta): User
    {
        $u = User::factory()->create([
            'email' => "{$alias}@example.test", 'is_active' => true, 'current_organization_id' => $this->org->id,
        ]);
        $u->forceFill(['is_onboarding_complete' => $altaCompleta, 'email_verified_at' => now()])->save();
        if ($rol !== null) {
            $u->assignRole($rol);
        }
        $u->organizations()->syncWithoutDetaching([$this->org->id]);

        return $u->fresh();
    }

    /** Lo que manda el formulario del alta inicial (valores ficticios). */
    private function datosDelAlta(): array
    {
        return [
            'specialty' => 'Medicina General',
            'professional_license' => '0000000',
            'institution' => 'Institución ficticia',
        ];
    }

    private function creadaDesdeUsuarios(User $creador, string $rol): User
    {
        $email = 'alta-nueva-'.uniqid().'@example.test';
        $datos = ['name' => 'Persona Ficticia', 'email' => $email, 'password' => 'Ficticia-12345', 'role' => $rol];
        if (in_array($rol, ['Asistente', 'Enfermería'], true)) {
            $datos['assigned_doctor_user_id'] = $this->medica->id;
        }

        $this->actingAs($creador)->post(route('admin.users.store'), $datos)->assertSessionHasNoErrors();

        return User::where('email', $email)->firstOrFail();
    }

    private function tieneRolMedico(User $u): bool
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return $u->fresh()->hasRole('Médico');
    }

    public static function personal(): array
    {
        return [
            'asistente creada por su médica' => ['medica', 'Asistente'],
            'enfermera creada por su médica' => ['medica', 'Enfermería'],
            'administrador creado por Super Admin' => ['superAdmin', 'Administrador'],
        ];
    }

    // ── El abuso ya no funciona ─────────────────────────────────────────────

    #[DataProvider('personal')]
    public function test_el_personal_creado_desde_usuarios_no_se_vuelve_medico_al_mandar_el_alta(string $creador, string $rol): void
    {
        $nueva = $this->creadaDesdeUsuarios($this->{$creador}, $rol);

        $this->actingAs($nueva)->post(route('v2.onboarding.store'), $this->datosDelAlta());

        $this->assertFalse($this->tieneRolMedico($nueva), "La cuenta de {$rol} terminó con el rol Médico.");
        $this->assertTrue($nueva->fresh()->hasRole($rol));
        $this->assertDatabaseMissing('doctors', ['user_id' => $nueva->id]);
    }

    #[DataProvider('personal')]
    public function test_el_personal_creado_desde_usuarios_no_es_enviado_al_alta_de_medico(string $creador, string $rol): void
    {
        $nueva = $this->creadaDesdeUsuarios($this->{$creador}, $rol);

        $this->assertTrue((bool) $nueva->is_onboarding_complete);
        $r = $this->actingAs($nueva)->get(route('v2.dashboard'));
        $this->assertNotSame(route('v2.onboarding.index'), $r->headers->get('Location'));
    }

    public function test_personal_creado_antes_del_arreglo_con_el_alta_pendiente_tampoco_se_vuelve_medico(): void
    {
        // Así quedó en la base el personal creado antes de este arreglo.
        $asistente = $this->usuario('alta-asistente-vieja', 'Asistente', false);

        $r = $this->actingAs($asistente)->get(route('v2.dashboard'));
        $this->assertNotSame(route('v2.onboarding.index'), $r->headers->get('Location'));

        $this->actingAs($asistente)->post(route('v2.onboarding.store'), $this->datosDelAlta())
            ->assertRedirect(route('v2.dashboard'));

        $this->assertFalse($this->tieneRolMedico($asistente));
        $this->assertDatabaseMissing('doctors', ['user_id' => $asistente->id]);
    }

    public function test_el_formulario_del_alta_no_se_le_muestra_al_personal(): void
    {
        $enfermera = $this->usuario('alta-enfermera-vieja', 'Enfermería', false);

        $this->actingAs($enfermera)->get(route('v2.onboarding.index'))->assertRedirect(route('v2.dashboard'));
    }

    // ── Los usos legítimos siguen funcionando ───────────────────────────────

    public function test_el_medico_creado_desde_usuarios_sigue_pasando_por_el_alta_y_la_termina(): void
    {
        $nuevo = $this->creadaDesdeUsuarios($this->superAdmin, 'Médico');
        $this->assertFalse((bool) $nuevo->is_onboarding_complete);

        $this->actingAs($nuevo)->get(route('v2.dashboard'))->assertRedirect(route('v2.onboarding.index'));

        $this->actingAs($nuevo)->post(route('v2.onboarding.store'), $this->datosDelAlta())
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('v2.dashboard'));

        $nuevo->refresh();
        $this->assertTrue((bool) $nuevo->is_onboarding_complete);
        $this->assertTrue($this->tieneRolMedico($nuevo));
        $this->assertDatabaseHas('doctors', ['user_id' => $nuevo->id, 'professional_license' => '0000000']);
    }

    public function test_una_cuenta_sin_rol_sigue_quedando_como_medico_al_terminar_el_alta(): void
    {
        // Comportamiento de antes que este arreglo no cambia (el registro de médico ya asigna el rol).
        $sinRol = $this->usuario('alta-sin-rol', null, false);

        $this->actingAs($sinRol)->get(route('v2.dashboard'))->assertRedirect(route('v2.onboarding.index'));
        $this->actingAs($sinRol)->post(route('v2.onboarding.store'), $this->datosDelAlta())->assertSessionHasNoErrors();

        $this->assertTrue($this->tieneRolMedico($sinRol));
        $this->assertSame(1, DB::table('doctors')->where('user_id', $sinRol->id)->count());
    }
}
