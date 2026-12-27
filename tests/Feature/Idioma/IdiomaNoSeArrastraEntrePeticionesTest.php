<?php

namespace Tests\Feature\Idioma;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * ApplyUserLocale regresa el idioma de la aplicación y `app.locale` al
 * terminar cada petición. En un proceso que atiende varias peticiones (Octane, pruebas) la de un usuario en francés o sin
 * idioma que llega después de una en japonés sale en el idioma de la aplicación, no en japonés. Datos ficticios.
 */
class IdiomaNoSeArrastraEntrePeticionesTest extends TestCase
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

    private function cambioDeContrasenaInvalido(string $idioma): array
    {
        $usuario = User::factory()->create(['email' => uniqid('arrastre').'@example.test', 'preferred_language' => $idioma]);
        $this->actingAs($usuario)->from('/profile')->put('/password', ['current_password' => 'no-es', 'password' => '', 'password_confirmation' => ''])
            ->assertRedirect('/profile');

        return session('errors')?->getBag('default')->get('password') ?? [];
    }

    public function test_despues_de_una_peticion_en_japones_la_siguiente_no_sale_en_japones(): void
    {
        $this->assertSame(['パスワードは必須です。'], $this->cambioDeContrasenaInvalido('ja'));
        $this->assertSame('es', app()->getLocale(), 'el idioma de la aplicación regresó al terminar');
        $this->assertSame('es', config('app.locale'));
        $this->assertSame('es', Carbon::getLocale());

        foreach (['fr', 'ko', ''] as $idioma) {
            $this->assertSame(['El campo contraseña es obligatorio.'], $this->cambioDeContrasenaInvalido($idioma), "idioma «{$idioma}» tras japonés");
        }

        $this->assertSame(['The password field is required.'], $this->cambioDeContrasenaInvalido('en'));
        $this->assertSame(['El campo contraseña es obligatorio.'], $this->cambioDeContrasenaInvalido('es'), 'español tras inglés');
        $this->assertSame('es', config('app.locale'));
    }

    public function test_respeta_el_idioma_de_la_aplicacion_que_hubiera_antes(): void
    {
        config(['app.locale' => 'en']);
        app()->setLocale('en');

        $this->assertSame(['パスワードは必須です。'], $this->cambioDeContrasenaInvalido('ja'));
        $this->assertSame('en', app()->getLocale());
        $this->assertSame('en', config('app.locale'));
    }
}
