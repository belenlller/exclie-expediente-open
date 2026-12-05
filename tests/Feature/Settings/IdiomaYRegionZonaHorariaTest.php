<?php

namespace Tests\Feature\Settings;

use App\Http\Middleware\EnsureLegalDocumentsAccepted;
use App\Models\Organization;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Pantalla de Idioma y Región (2026-11-25). El idioma y la región son del usuario; la zona horaria es de toda la
 * organización. Antes, cambiar el idioma movía la región y, con ella, la zona de la organización (un médico que pasaba
 * su interfaz a inglés dejaba su consultorio en America/New_York). Ahora:
 *  - la pantalla recibe canChangeTimezone con el criterio canConfigureOrganization, para deshabilitar el selector;
 *  - la zona es opcional en la petición: sin ella se guarda lo personal y la organización no se toca.
 * Lo que ya cubre AjustesHermanosDeOrganizacionTest (zona distinta sin permiso → aviso de error) no se repite.
 * Datos ficticios.
 */
class IdiomaYRegionZonaHorariaTest extends TestCase
{
    use RefreshDatabase;

    private Organization $org;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null']);
        foreach (['Administrador', 'Médico', 'Asistente', 'Paciente'] as $r) {
            Role::findOrCreate($r, 'web');
        }
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->withoutMiddleware(EnsureLegalDocumentsAccepted::class);

        $this->org = Organization::create(['name' => 'Org', 'slug' => 'org-'.uniqid(), 'status' => 'active']);
        $this->org->forceFill(['timezone' => 'America/Chihuahua'])->save();
    }

    private function usuario(?string $rol, ?string $rolPivote, bool $conOrganizacion = true): User
    {
        $u = User::factory()->create(['email' => uniqid('z').'@example.test', 'is_onboarding_complete' => true,
            'is_active' => true, 'current_organization_id' => $conOrganizacion ? $this->org->id : null,
            'preferred_language' => 'es', 'preferred_region' => 'MX']);
        if ($rol !== null) {
            $u->assignRole($rol);
        }
        if ($rolPivote !== null) {
            $u->organizations()->attach($this->org->id, ['role' => $rolPivote]);
        }

        return $u;
    }

    private function pantalla(User $u, bool $puede, string $zona = 'America/Chihuahua'): void
    {
        $this->actingAs($u)->get(route('v2.settings.locale'))
            ->assertOk()
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->component('V2/Settings/Locale')
                ->where('canChangeTimezone', $puede)
                ->where('currentTimezone', $zona));
    }

    public function test_la_pantalla_habilita_la_zona_horaria_al_personal_clinico_miembro_y_a_quien_administra(): void
    {
        // Pivote 'member', como el médico que se registra solo (CreateDoctorOrganizationAction).
        $this->pantalla($this->usuario('Médico', 'member'), true);
        $this->pantalla($this->usuario('Asistente', 'staff'), true);
        $this->pantalla($this->usuario('Administrador', null), true);
        $this->pantalla($this->usuario(null, 'admin'), true);
    }

    public function test_la_pantalla_deshabilita_la_zona_horaria_a_quien_no_puede_cambiarla(): void
    {
        // Con current_organization_id pero sin ser miembro ni tener rol, y un paciente miembro.
        $this->pantalla($this->usuario(null, null), false);
        $this->pantalla($this->usuario('Paciente', 'member'), false);
    }

    public function test_sin_organizacion_la_zona_horaria_queda_deshabilitada(): void
    {
        // Sin organización no hay zona que guardar: la pantalla muestra la de omisión y no deja cambiarla.
        $this->pantalla($this->usuario('Médico', null, conOrganizacion: false), false);
    }

    public function test_guardar_idioma_y_region_sin_zona_no_toca_la_de_la_organizacion(): void
    {
        foreach (['médico miembro' => $this->usuario('Médico', 'member'),
            'paciente miembro' => $this->usuario('Paciente', 'member')] as $quien => $u) {
            // Lo que manda la pantalla cuando alguien solo cambia su idioma a inglés (y con él, su región a US).
            $this->actingAs($u)->patch(route('settings.locale.update'), ['preferred_language' => 'en', 'preferred_region' => 'US'])
                ->assertRedirect()
                ->assertSessionHasNoErrors()
                ->assertSessionHas('success')
                ->assertSessionMissing('error');

            $u->refresh();
            $this->assertSame('en', $u->preferred_language, $quien);
            $this->assertSame('US', $u->preferred_region, $quien);
            $this->assertSame('America/Chihuahua', $this->org->fresh()->timezone, "{$quien}: la zona de la organización no se mueve");
        }
    }

    public function test_la_zona_que_si_llega_se_sigue_validando(): void
    {
        $medico = $this->usuario('Médico', 'member');

        foreach (['Marte/Olimpo', ''] as $zona) {
            $this->actingAs($medico)->patch(route('settings.locale.update'),
                ['preferred_language' => 'en', 'preferred_region' => 'US', 'organization_timezone' => $zona])
                ->assertRedirect()
                ->assertSessionHasErrors('organization_timezone');
        }

        // La validación corre antes de guardar: ni la organización ni el usuario cambian.
        $this->assertSame('America/Chihuahua', $this->org->fresh()->timezone);
        $this->assertSame('es', $medico->fresh()->preferred_language);
    }

    public function test_quien_puede_sigue_cambiando_la_zona_cuando_la_manda(): void
    {
        $medico = $this->usuario('Médico', 'member');

        $this->actingAs($medico)->patch(route('settings.locale.update'),
            ['preferred_language' => 'es', 'preferred_region' => 'MX', 'organization_timezone' => 'America/Tijuana'])
            ->assertRedirect()
            ->assertSessionHasNoErrors()
            ->assertSessionMissing('error');

        $this->assertSame('America/Tijuana', $this->org->fresh()->timezone);
        $this->pantalla($medico, true, 'America/Tijuana');
    }
}
