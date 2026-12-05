<?php

namespace App\Casts;

use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Crypt;

/**
 * Cifrado en reposo para columnas con secretos que ya tienen filas en claro
 * (SGSI A.8.24). Al escribir siempre cifra con la APP_KEY; al leer descifra y,
 * si la fila es anterior al cifrado (texto en claro), la devuelve tal cual.
 * Así no hace falta migración ni se rompe a quien ya tenía el dato guardado:
 * la fila queda cifrada en su siguiente escritura.
 *
 * Diferencia con el cast 'encrypted' de Laravel: ese lanza DecryptException
 * con cualquier fila en claro, y aquí las hay en PROD.
 */
class EncryptedWithPlaintextFallback implements CastsAttributes
{
    public function get(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return $value;
        }
    }

    public function set(Model $model, string $key, mixed $value, array $attributes): ?string
    {
        if ($value === null || $value === '') {
            return $value;
        }

        return Crypt::encryptString((string) $value);
    }
}
