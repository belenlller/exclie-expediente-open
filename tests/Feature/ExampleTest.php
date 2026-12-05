<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * La raíz no renderiza nada: el visitante anónimo va al inicio de sesión
     * y el usuario autenticado a su dashboard V2.
     */
    public function test_la_raiz_manda_al_visitante_al_login(): void
    {
        $this->get('/')
            ->assertRedirect(route('login'));
    }

    public function test_la_raiz_manda_al_usuario_autenticado_al_dashboard(): void
    {
        $this->actingAs(User::factory()->create())
            ->get('/')
            ->assertRedirect(route('v2.dashboard'));
    }
}
