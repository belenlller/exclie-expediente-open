<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

/**
 * SGSI A.8.5 / A.5.17 (información de autenticación): la contraseña temporal que el médico le da al
 * paciente (assignAccount, reset desde el expediente) se cambia en el primer uso. Lo impone
 * `EnsurePasswordChanged` en el grupo `web` (`bootstrap/app.php`). Hasta el 2026-11-15 no tenía prueba
 * propia y el anexo SGSI lo daba por ausente en `main`.
 *
 * Alcance real, documentado aquí para que un cambio de alcance sea visible: solo rol Paciente y solo
 * la sesión web. La app móvil (API Sanctum) recibe `must_change_password` en el login y no se le
 * bloquea nada del lado del servidor (ver la última prueba).
 */
class CambioContrasenaForzadoTest extends TestCase
{
    use RefreshDatabase;

    private const TEMPORAL = 'Temporal-Whats-2026';

    private const NUEVA = 'NuevaClave-Segura-2026!';

    protected function setUp(): void
    {
        parent::setUp();
        Role::findOrCreate('Paciente', 'web');
        Role::findOrCreate('Médico', 'web');
    }

    private function pacienteConTemporal(): User
    {
        $user = User::factory()->create([
            'password' => Hash::make(self::TEMPORAL),
            'password_changed_at' => null,
            'is_active' => true,
            'is_onboarding_complete' => true,
            'account_type' => User::ACCOUNT_PATIENT,
        ]);
        $user->assignRole('Paciente');

        return $user;
    }

    public function test_paciente_con_contrasena_temporal_es_enviado_al_cambio_desde_cualquier_pagina(): void
    {
        $paciente = $this->pacienteConTemporal();

        foreach (['v2.portal.index', 'dashboard', 'profile.edit'] as $ruta) {
            $this->actingAs($paciente)->get(route($ruta))
                ->assertRedirect(route('password.first-change'));
        }
    }

    public function test_la_pagina_de_cambio_y_la_salida_no_se_bloquean(): void
    {
        $paciente = $this->pacienteConTemporal();

        // Sin bucle: la página de cambio responde (el aviso de privacidad también la exenta, prefijo `password.`).
        $this->actingAs($paciente)->get(route('password.first-change'))->assertOk();

        // Cerrar sesión siempre funciona, aunque no haya cambiado la contraseña.
        $this->actingAs($paciente)->post(route('logout'))
            ->assertRedirect()
            ->assertSessionMissing('url.intended');
        $this->assertGuest();
    }

    public function test_el_cambio_guarda_la_fecha_reemplaza_la_temporal_y_libera_el_portal(): void
    {
        $paciente = $this->pacienteConTemporal();

        $this->actingAs($paciente)->post(route('password.first-change.update'), [
            'password' => self::NUEVA,
            'password_confirmation' => self::NUEVA,
        ])->assertRedirect(route('v2.portal.index'));

        $paciente->refresh();
        $this->assertNotNull($paciente->password_changed_at);
        $this->assertTrue(Hash::check(self::NUEVA, $paciente->password));
        $this->assertFalse(Hash::check(self::TEMPORAL, $paciente->password), 'la temporal ya no debe servir');

        $respuesta = $this->actingAs($paciente)->get(route('v2.portal.index'));
        $this->assertNotSame(route('password.first-change'), $respuesta->headers->get('Location'));
    }

    public function test_una_contrasena_debil_o_sin_confirmar_no_libera_la_cuenta(): void
    {
        $paciente = $this->pacienteConTemporal();

        $this->actingAs($paciente)->post(route('password.first-change.update'), [
            'password' => self::NUEVA,
            'password_confirmation' => 'otra-cosa',
        ])->assertSessionHasErrors('password');

        $this->actingAs($paciente)->post(route('password.first-change.update'), [
            'password' => '',
            'password_confirmation' => '',
        ])->assertSessionHasErrors('password');

        $paciente->refresh();
        $this->assertNull($paciente->password_changed_at);
        $this->assertTrue(Hash::check(self::TEMPORAL, $paciente->password));
        $this->actingAs($paciente)->get(route('v2.portal.index'))
            ->assertRedirect(route('password.first-change'));
    }

    public function test_sin_sesion_no_se_puede_fijar_contrasena(): void
    {
        $this->post(route('password.first-change.update'), [
            'password' => self::NUEVA,
            'password_confirmation' => self::NUEVA,
        ])->assertRedirect(route('login'));
    }

    public function test_alcance_actual_el_personal_clinico_no_pasa_por_el_cambio_forzado(): void
    {
        // Documenta el alcance vigente (comentario del middleware: «staff clínico tiene flujos manuales»).
        // Si el responsable del producto decide extenderlo al personal, esta prueba es la que hay que cambiar.
        $medico = User::factory()->create([
            'password_changed_at' => null,
            'is_active' => true,
            'is_onboarding_complete' => true,
        ]);
        $medico->assignRole('Médico');

        $respuesta = $this->actingAs($medico)->get(route('dashboard'));
        $this->assertNotSame(route('password.first-change'), $respuesta->headers->get('Location'));
    }

    public function test_alcance_actual_la_api_del_paciente_solo_avisa_must_change_password(): void
    {
        $paciente = $this->pacienteConTemporal();

        $login = $this->postJson('/api/patient/login', [
            'email' => $paciente->email,
            'password' => self::TEMPORAL,
            'device_name' => 'prueba',
        ])->assertOk()->assertJsonPath('must_change_password', true);

        // Hoy la API no bloquea con la temporal: la app es la que debe llevar al cambio.
        $this->withToken($login->json('token'))->getJson('/api/patient/me')->assertOk();
    }
}
