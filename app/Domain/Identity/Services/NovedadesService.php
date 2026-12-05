<?php

namespace App\Domain\Identity\Services;

use App\Domain\Signing\Services\ComplianceRollout;
use App\Models\AnnouncementRead;
use App\Models\User;

/**
 * Publicación vigente de config/novedades.php filtrada para el usuario, y su marca de "ya la vi".
 */
final class NovedadesService
{
    public function paraUsuario(?User $user): ?array
    {
        $clave = config('novedades.actual');
        $publicacion = config("novedades.publicaciones.$clave");
        if (! $user || ! $publicacion || $user->hasRole('Paciente') || ! $user->hasAnyRole($publicacion['roles'])) {
            return null;
        }

        $firma = ComplianceRollout::enabledFor($user);
        $diapositivas = array_values(array_filter(
            $publicacion['diapositivas'],
            fn (array $d) => match ($d['audiencia']) {
                'firma' => $firma,
                'sin_firma' => ! $firma,
                default => true,
            },
        ));

        return [
            'clave' => $clave,
            'titulo' => $publicacion['titulo'],
            'fecha' => $publicacion['fecha'],
            'diapositivas' => $diapositivas,
            'pendiente' => ! AnnouncementRead::where('user_id', $user->id)->where('announcement_key', $clave)->exists(),
        ];
    }

    public function marcarVista(User $user, string $clave): void
    {
        abort_unless(config("novedades.publicaciones.$clave"), 404);

        AnnouncementRead::firstOrCreate(
            ['user_id' => $user->id, 'announcement_key' => $clave],
            ['seen_at' => now()],
        );
    }
}
