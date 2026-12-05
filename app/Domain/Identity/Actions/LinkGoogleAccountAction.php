<?php

declare(strict_types=1);

namespace App\Domain\Identity\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Liga una cuenta de Google a un usuario de Exclie que YA demostró ser dueño
 * de la cuenta (con su contraseña o con el enlace firmado enviado a su correo).
 * H-006: antes, el callback ligaba y entraba directo solo porque el correo
 * coincidía.
 *
 * Solo guarda la identidad (google_id, correo, foto). Los tokens de Calendar
 * se piden aparte, al conectar la agenda.
 */
final class LinkGoogleAccountAction
{
    /**
     * @param  array{google_id:string,email:string,avatar:?string}  $google
     */
    public function execute(User $user, array $google): User
    {
        return DB::transaction(function () use ($user, $google) {
            $takenBy = User::withTrashed()
                ->where('google_id', $google['google_id'])
                ->whereKeyNot($user->id)
                ->exists();

            if ($takenBy) {
                throw new RuntimeException('Esta cuenta de Google ya está vinculada a otro usuario de Exclie.');
            }

            if ($user->google_id && $user->google_id !== $google['google_id']) {
                throw new RuntimeException('Tu cuenta de Exclie ya está vinculada a otra cuenta de Google.');
            }

            $user->forceFill([
                'google_id' => $google['google_id'],
                'google_email' => $google['email'],
                'avatar' => $user->avatar ?: ($google['avatar'] ?? null),
                // Probó control del correo (Google verificado + contraseña o enlace).
                'email_verified_at' => $user->email_verified_at ?? now(),
            ])->save();

            Log::info('Cuenta de Google vinculada', ['user_id' => $user->id]);

            return $user;
        }, attempts: 3);
    }
}
