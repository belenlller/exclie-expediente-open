<?php

namespace App\Domain\Privacy\Services\FullRecordExport;

use App\Models\FullRecordExport;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

/**
 * La contraseña que eligió el médico para su copia. Nunca va a una tabla, a la carga útil de un job (que queda en
 * `jobs` y, si falla, en `failed_jobs`), a la bitácora ni a los registros: vive cifrada con la llave de la app en la
 * caché, con caducidad de copia-completa.idle_hours que cada bloque de pacientes renueva, y se borra en cuanto el
 * paquete queda cifrado o falla.
 */
final class PackagePassword
{
    public static function put(FullRecordExport $export, #[\SensitiveParameter] string $password): void
    {
        Cache::put(
            self::key($export),
            Crypt::encryptString($password),
            now()->addHours((int) config('copia-completa.idle_hours', 3)),
        );
    }

    /** ¿Sigue viva? Si sí, la renueva por otras idle_hours (la copia está avanzando). */
    public static function touch(FullRecordExport $export): bool
    {
        $password = self::get($export);
        if ($password === null) {
            return false;
        }
        self::put($export, $password);

        return true;
    }

    public static function get(FullRecordExport $export): ?string
    {
        $sealed = Cache::get(self::key($export));
        if (! is_string($sealed) || $sealed === '') {
            return null;
        }
        try {
            return Crypt::decryptString($sealed);
        } catch (DecryptException) {
            return null;
        }
    }

    public static function has(FullRecordExport $export): bool
    {
        return self::get($export) !== null;
    }

    public static function forget(FullRecordExport $export): void
    {
        Cache::forget(self::key($export));
    }

    private static function key(FullRecordExport $export): string
    {
        return 'copia-completa:clave:'.$export->uuid;
    }
}
