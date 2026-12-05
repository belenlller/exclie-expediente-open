<?php

namespace Tests\Feature\Demo;

use App\Domain\Demo\Actions\EnsureDemoTenantAction;
use App\Models\AiWallet;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;

class DemoCreditsMessageTest extends DemoTestCase
{
    use RefreshDatabase;

    public function test_demo_sin_saldo_recibe_mensaje_de_reset_diario(): void
    {
        $demoUser = app(EnsureDemoTenantAction::class)->execute();
        AiWallet::where('user_id', $demoUser->id)->update(['balance' => 0, 'grace_limit' => 0]);

        $response = $this->actingAs($demoUser)->postJson('/api/v2/ai/diagnostico', []);

        $response->assertStatus(402)
            ->assertJsonPath('message', config('demo.exhausted_message'))
            ->assertJsonPath('demo', true);
    }

    public function test_usuario_normal_sin_saldo_recibe_mensaje_de_recarga(): void
    {
        $user = User::factory()->create([
            'is_active' => true,
            'is_onboarding_complete' => true,
        ]);
        $user->assignRole('Médico');
        AiWallet::create(['user_id' => $user->id, 'balance' => -600, 'grace_limit' => -500]);

        $response = $this->actingAs($user)->postJson('/api/v2/ai/diagnostico', []);

        $response->assertStatus(402)
            ->assertJsonPath('demo', false);
        $this->assertStringContainsString('Recarga', $response->json('message'));
    }

    public function test_chat_residente_demo_sin_saldo_regresa_402(): void
    {
        $demoUser = app(EnsureDemoTenantAction::class)->execute();
        AiWallet::where('user_id', $demoUser->id)->update(['balance' => 0, 'grace_limit' => 0]);

        $response = $this->actingAs($demoUser)->postJson(route('v2.residente.chat', absolute: false), [
            'message' => 'Hola',
            'scope' => 'consultorio',
        ]);

        $response->assertStatus(402)
            ->assertJsonPath('message', config('demo.exhausted_message'));
    }
}
