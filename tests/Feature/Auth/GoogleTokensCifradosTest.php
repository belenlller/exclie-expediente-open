<?php

namespace Tests\Feature\Auth;

use App\Casts\EncryptedWithPlaintextFallback;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * SGSI A.8.24: los tokens OAuth de Google del médico (acceso a su calendario)
 * se guardan cifrados en `users`, y las filas viejas en claro se siguen leyendo.
 */
class GoogleTokensCifradosTest extends TestCase
{
    use RefreshDatabase;

    public function test_los_tokens_se_guardan_cifrados_y_se_leen_en_claro(): void
    {
        $user = User::factory()->create();
        $user->forceFill([
            'google_token' => '{"access_token":"ya29.tok-de-prueba"}',
            'google_refresh_token' => '1//refresh-de-prueba',
        ])->save();

        $raw = DB::table('users')->where('id', $user->id)->first(['google_token', 'google_refresh_token']);
        $this->assertStringNotContainsString('ya29.tok-de-prueba', $raw->google_token);
        $this->assertStringNotContainsString('refresh-de-prueba', $raw->google_refresh_token);
        $this->assertSame('{"access_token":"ya29.tok-de-prueba"}', Crypt::decryptString($raw->google_token));
        $this->assertSame('1//refresh-de-prueba', Crypt::decryptString($raw->google_refresh_token));

        $fresh = $user->fresh();
        $this->assertSame('{"access_token":"ya29.tok-de-prueba"}', $fresh->google_token);
        $this->assertSame('1//refresh-de-prueba', $fresh->google_refresh_token);
    }

    public function test_fila_vieja_en_claro_se_sigue_leyendo_y_se_cifra_al_reescribirse(): void
    {
        $user = User::factory()->create();
        DB::table('users')->where('id', $user->id)->update([
            'google_token' => '{"access_token":"viejo-en-claro"}',
            'google_refresh_token' => 'refresh-viejo-en-claro',
        ]);

        $fresh = $user->fresh();
        $this->assertSame('{"access_token":"viejo-en-claro"}', $fresh->google_token);
        $this->assertSame('refresh-viejo-en-claro', $fresh->google_refresh_token);

        // Lo que hace GoogleCalendarService al renovar el token de acceso.
        $fresh->forceFill(['google_token' => json_encode(['access_token' => 'renovado'])])->save();

        $raw = DB::table('users')->where('id', $user->id)->value('google_token');
        $this->assertStringNotContainsString('renovado', $raw);
        $this->assertSame('{"access_token":"renovado"}', $user->fresh()->google_token);
    }

    public function test_nulos_y_vacios_no_se_cifran(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['google_token' => null, 'google_refresh_token' => ''])->save();

        $raw = DB::table('users')->where('id', $user->id)->first(['google_token', 'google_refresh_token']);
        $this->assertNull($raw->google_token);
        $this->assertSame('', $raw->google_refresh_token);
        $this->assertNull($user->fresh()->google_token);
    }

    public function test_user_declara_el_cast_en_los_dos_tokens(): void
    {
        $casts = (new User)->getCasts();
        $this->assertSame(EncryptedWithPlaintextFallback::class, $casts['google_token'] ?? null);
        $this->assertSame(EncryptedWithPlaintextFallback::class, $casts['google_refresh_token'] ?? null);
    }
}
