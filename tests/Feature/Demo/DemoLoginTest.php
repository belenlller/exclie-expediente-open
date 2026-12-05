<?php

namespace Tests\Feature\Demo;

use App\Jobs\ResetDemoEnvironmentJob;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;

class DemoLoginTest extends DemoTestCase
{
    use RefreshDatabase;

    public function test_boton_demo_autentica_como_medico_demo(): void
    {
        Queue::fake();

        $response = $this->post(route('demo.login'));

        $response->assertRedirect(route('v2.dashboard'));
        $this->assertAuthenticated();

        $user = User::where('email', config('demo.user_email'))->first();
        $this->assertNotNull($user);
        $this->assertSame($user->id, auth()->id());
        $this->assertTrue($user->hasRole('Médico'));

        // Sin marker previo el reset está vencido → se despacha el fallback lazy
        Queue::assertPushed(ResetDemoEnvironmentJob::class);
    }

    public function test_demo_desactivado_regresa_404(): void
    {
        config(['demo.enabled' => false]);

        $this->post(route('demo.login'))->assertNotFound();
        $this->assertGuest();
    }
}
