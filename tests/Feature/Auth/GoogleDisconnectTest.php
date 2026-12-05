<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * H-013: «Desconectar Google» debe borrar de verdad la identidad y los tokens.
 * Antes el update() los descartaba en silencio (no son mass-assignable).
 */
class GoogleDisconnectTest extends TestCase
{
    use RefreshDatabase;

    public function test_disconnect_google_clears_identity_and_tokens(): void
    {
        $user = User::factory()->create();
        $user->forceFill([
            'google_id' => 'g-123',
            'google_email' => 'medico@example.com',
            'google_token' => '{"access_token":"tok"}',
            'google_refresh_token' => 'refresh-tok',
            'google_token_expires_at' => now()->addHour(),
            'google_calendar_enabled' => true,
            'google_granted_scopes' => 'openid email',
        ])->save();

        $this->actingAs($user)
            ->deleteJson(route('integrations.google.disconnect'))
            ->assertOk()
            ->assertJson(['success' => true]);

        $fresh = $user->fresh();
        $this->assertNull($fresh->google_id);
        $this->assertNull($fresh->google_email);
        $this->assertNull($fresh->getRawOriginal('google_token'));
        $this->assertNull($fresh->getRawOriginal('google_refresh_token'));
        $this->assertNull($fresh->google_token_expires_at);
        $this->assertFalse((bool) $fresh->google_calendar_enabled);
        $this->assertNull($fresh->google_granted_scopes);
    }

    public function test_disconnect_does_not_touch_other_users(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $other->forceFill(['google_id' => 'g-other', 'google_refresh_token' => 'keep'])->save();

        $this->actingAs($user)->deleteJson(route('integrations.google.disconnect'))->assertOk();

        $this->assertSame('g-other', $other->fresh()->google_id);
        $this->assertSame('keep', $other->fresh()->google_refresh_token);
    }
}
