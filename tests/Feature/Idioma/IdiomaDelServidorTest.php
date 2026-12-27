<?php

namespace Tests\Feature\Idioma;

use App\Http\Middleware\ApplyUserLocale;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

/**
 * El servidor responde en el idioma guardado del usuario.
 *
 * Formulario usado: cambio de contraseña (PUT /password, PasswordController::update), con contraseña actual
 * incorrecta y contraseña nueva vacía. Da dos mensajes: la regla current_password y required con atributo traducido.
 *
 * Aquí se fija el español como idioma de la aplicación, sin depender del APP_LOCALE del entorno.
 * Datos ficticios.
 */
class IdiomaDelServidorTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scout.driver' => 'null', 'app.locale' => 'es', 'app.fallback_locale' => 'es']);
        app('translator')->setFallback('es');
        app()->setLocale('es');
        Carbon::setLocale('es');
    }

    private function usuario(string $idioma): User
    {
        return User::factory()->create([
            'email' => uniqid('idioma').'@example.test',
            'preferred_language' => $idioma,
        ]);
    }

    private function enviarFormularioInvalido(?User $usuario): TestResponse
    {
        $peticion = $usuario ? $this->actingAs($usuario) : $this;

        return $peticion->from('/profile')->put('/password', [
            'current_password' => 'no-es-la-contrasena',
            'password' => '',
            'password_confirmation' => '',
        ]);
    }

    /** @return array<string, list<string>> */
    private function errores(): array
    {
        return session('errors')?->getBag('default')->toArray() ?? [];
    }

    public function test_usuario_en_japones_recibe_los_mensajes_de_validacion_en_japones(): void
    {
        $this->enviarFormularioInvalido($this->usuario('ja'))
            ->assertRedirect('/profile')
            ->assertSessionHasErrors([
                'current_password' => 'パスワードが正しくありません。',
                'password' => 'パスワードは必須です。',
            ]);

        // Al terminar la petición el idioma de la aplicación regresa al de antes: los
        // mensajes en japonés de arriba prueban que la petición sí corrió en japonés.
        $this->assertSame('es', app()->getLocale());
        $this->assertSame('es', config('app.locale'));
        // Las fechas clínicas siguen en español (AppServiceProvider): el cambio de idioma no mueve Carbon.
        $this->assertSame('es', Carbon::getLocale());
        $this->assertSame('18 agosto 2026', Carbon::parse('2026-08-18')->translatedFormat('d F Y'));
    }

    public function test_usuario_en_ingles_recibe_los_mensajes_en_ingles(): void
    {
        $this->enviarFormularioInvalido($this->usuario('en'))
            ->assertSessionHasErrors([
                'password' => 'The password field is required.',
            ]);
        $this->assertSame('es', Carbon::getLocale());
    }

    public function test_usuario_en_espanol_recibe_lo_mismo_que_hoy(): void
    {
        $usuario = $this->usuario('es');
        $esperado = [
            'current_password' => ['La contraseña es incorrecta.'],
            'password' => ['El campo contraseña es obligatorio.'],
        ];

        $this->enviarFormularioInvalido($usuario)->assertRedirect('/profile');
        $this->assertSame($esperado, $this->errores());
        $this->assertSame('es', app()->getLocale());

        // La misma petición sin el middleware nuevo (el servidor de hoy) da exactamente lo mismo.
        $this->withoutMiddleware(ApplyUserLocale::class);
        $this->enviarFormularioInvalido($usuario)->assertRedirect('/profile');
        $this->assertSame($esperado, $this->errores());
    }

    public function test_idiomas_sin_archivos_del_servidor_y_usuarios_sin_idioma_siguen_en_espanol(): void
    {
        // users.preferred_language no admite NULL; vacío y un código desconocido cubren el «sin idioma».
        foreach (['fr', 'ko', '', 'xx'] as $idioma) {
            app()->setLocale('es');
            $this->enviarFormularioInvalido($this->usuario($idioma))
                ->assertSessionHasErrors(['password' => 'El campo contraseña es obligatorio.']);
            $this->assertSame('es', app()->getLocale(), 'idioma '.var_export($idioma, true));
        }
    }

    public function test_invitado_recibe_lo_mismo_que_hoy_al_iniciar_sesion(): void
    {
        // Inicio de sesión con datos que no existen: mensaje auth.failed, como hoy.
        $this->from('/login')->post('/login', ['email' => 'nadie@example.test', 'password' => 'incorrecta'])
            ->assertRedirect('/login')
            ->assertSessionHasErrors(['email' => 'Estas credenciales no coinciden con nuestros registros.']);
        $this->assertGuest();
        $this->assertSame('es', app()->getLocale());

        // Sin el middleware nuevo, idéntico.
        $conMiddleware = $this->errores();
        $this->withoutMiddleware(ApplyUserLocale::class);
        $this->from('/login')->post('/login', ['email' => 'nadie@example.test', 'password' => 'incorrecta']);
        $this->assertSame($conMiddleware, $this->errores());
    }

    public function test_el_middleware_esta_en_el_grupo_web(): void
    {
        $this->assertContains(ApplyUserLocale::class, app('router')->getMiddlewareGroups()['web']);
    }
}
