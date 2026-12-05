<?php

namespace Tests\Feature\Demo;

use App\Domain\Demo\Actions\EnsureDemoTenantAction;
use Illuminate\Foundation\Testing\RefreshDatabase;

class DemoRestrictionsTest extends DemoTestCase
{
    use RefreshDatabase;

    public function test_demo_no_puede_cambiar_password(): void
    {
        $demoUser = app(EnsureDemoTenantAction::class)->execute();

        $response = $this->actingAs($demoUser)
            ->from('/profile')
            ->put(route('password.update'), [
                'current_password' => 'x',
                'password' => 'NuevaPassword123!',
                'password_confirmation' => 'NuevaPassword123!',
            ]);

        $response->assertRedirect('/profile');
        $response->assertSessionHas('error', config('demo.restricted_message'));
    }

    public function test_demo_no_puede_invitar_usuarios(): void
    {
        $demoUser = app(EnsureDemoTenantAction::class)->execute();

        $response = $this->actingAs($demoUser)
            ->postJson(route('invitations.store'), ['email' => 'x@x.com']);

        $response->assertStatus(403)
            ->assertJsonPath('message', config('demo.restricted_message'));
    }

    public function test_demo_no_puede_comprar_creditos(): void
    {
        $demoUser = app(EnsureDemoTenantAction::class)->execute();

        $response = $this->actingAs($demoUser)
            ->from('/v2/ai-credits')
            ->get(route('credits.recharge'));

        $response->assertRedirect('/v2/ai-credits');
        $response->assertSessionHas('error', config('demo.restricted_message'));
    }
}
