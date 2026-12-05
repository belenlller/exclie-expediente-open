<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Socialite\Contracts\User as SocialiteUser;
use RuntimeException;

/**
 * Guarda los tokens OAuth de Google Calendar de un médico que conectó su agenda
 * (autorización incremental desde su perfil). El login con Google ya NO pide ni
 * guarda tokens de Calendar.
 *
 * Nota: hasta 2026-10-02 estos campos no estaban en $fillable de User y el
 * `update()` los descartaba en silencio — en PROD ningún usuario tenía token.
 * Por eso se escriben con forceFill.
 */
final class StoreGoogleCalendarTokensAction
{
    public function execute(User $user, SocialiteUser $googleUser): User
    {
        return DB::transaction(function () use ($user, $googleUser) {
            $googleId = (string) $googleUser->getId();

            if ($user->google_id && $user->google_id !== $googleId) {
                throw new RuntimeException('Conecta la misma cuenta de Google con la que inicias sesión en Exclie.');
            }

            if (User::withTrashed()->where('google_id', $googleId)->whereKeyNot($user->id)->exists()) {
                throw new RuntimeException('Esta cuenta de Google ya está vinculada a otro usuario de Exclie.');
            }

            $data = [
                'google_id' => $googleId,
                'google_email' => $googleUser->getEmail(),
                'google_token' => $googleUser->token ?? null,
                'google_calendar_enabled' => true,
                'google_granted_scopes' => implode(' ', (array) ($googleUser->approvedScopes ?? [])) ?: null,
            ];

            // Google solo devuelve refresh_token la primera vez (o con prompt=consent):
            // no borrar uno existente si esta vez no vino.
            if (! empty($googleUser->refreshToken)) {
                $data['google_refresh_token'] = $googleUser->refreshToken;
            }

            if (! empty($googleUser->expiresIn)) {
                $data['google_token_expires_at'] = Carbon::now()->addSeconds((int) $googleUser->expiresIn);
            }

            if (! $user->avatar && $googleUser->getAvatar()) {
                $data['avatar'] = $googleUser->getAvatar();
            }

            $user->forceFill($data)->save();

            Log::info('Google Calendar conectado', ['user_id' => $user->id]);

            return $user;
        }, attempts: 3);
    }
}
