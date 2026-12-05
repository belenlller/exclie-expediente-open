<?php

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistrationTest extends TestCase
{
    use RefreshDatabase;

    public function test_registration_screen_can_be_rendered(): void
    {
        $this->withoutVite();

        $response = $this->get('/register');

        $response->assertStatus(200);
    }

    public function test_new_users_can_register(): void
    {
        // Desde 2026-10-02 el alta exige perfil + aviso de privacidad
        // (ver SeparatedRegistrationTest para el detalle médico/paciente).
        $response = $this->post('/register', [
            'perfil' => 'medico',
            'name' => 'Test User',
            'email' => 'test@example.com',
            'password' => 'password',
            'password_confirmation' => 'password',
            'acepta_aviso' => '1',
        ]);

        $this->assertAuthenticated();
        $response->assertRedirect(route('v2.onboarding.index', absolute: false));
    }
}
