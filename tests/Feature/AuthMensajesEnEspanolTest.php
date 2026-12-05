<?php

namespace Tests\Feature;

use Tests\TestCase;

class AuthMensajesEnEspanolTest extends TestCase
{
    public function test_los_mensajes_de_login_salen_en_espanol(): void
    {
        app()->setLocale('es');

        $this->assertSame('Estas credenciales no coinciden con nuestros registros.', __('auth.failed'));
        $this->assertStringContainsString('30 segundos', __('auth.throttle', ['seconds' => 30]));
    }
}
