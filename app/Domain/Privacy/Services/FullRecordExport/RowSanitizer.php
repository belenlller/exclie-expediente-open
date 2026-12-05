<?php

namespace App\Domain\Privacy\Services\FullRecordExport;

/**
 * Última red antes de escribir una fila en la copia: quita secretos y deja el dato legible.
 *
 *  - Quita las direcciones IP y el dispositivo de cualquier fila (copia-completa.drop_columns, por nombre exacto).
 *  - Quita toda columna (o clave dentro de un JSON) cuyo nombre contenga una clave de data-export.redact o
 *    copia-completa.redact: contraseñas, tokens de acceso, llaves, y el enlace a un PACS externo (lleva usuario y
 *    contraseña del PACS). Se quita completa, no se deja en null: la copia no promete un dato que no trae.
 *  - Un texto que es JSON (especialidad, versiones, estudios) se entrega como objeto, no como cadena escapada.
 *  - Un valor binario (constancia NOM-151) se entrega en base64, marcado como tal.
 */
final class RowSanitizer
{
    /** @var list<string> */
    private array $keys;

    /** @var list<string> columnas que se quitan por nombre exacto (IP y dispositivo) */
    private array $drop;

    public function __construct()
    {
        $this->keys = array_values(array_unique(array_map(
            static fn ($k) => strtolower((string) $k),
            array_merge((array) config('data-export.redact', []), (array) config('copia-completa.redact', [])),
        )));
        $this->drop = array_values(array_map(static fn ($k) => strtolower((string) $k), (array) config('copia-completa.drop_columns', [])));
    }

    /**
     * @param  array<int, string>  $drop  columnas que no salen en esta sección
     * @return array<string, mixed>
     */
    public function row(object|array $row, array $drop = []): array
    {
        $out = [];
        foreach ((array) $row as $key => $value) {
            $key = (string) $key;
            if (in_array($key, $drop, true) || $this->isSecret($key) || in_array(strtolower($key), $this->drop, true)) {
                continue;
            }
            $out[$key] = $this->value($value);
        }

        return $out;
    }

    /** Aplica la misma limpieza a una estructura ya decodificada. */
    public function deep(mixed $value): mixed
    {
        if (! is_array($value)) {
            return $value;
        }
        $out = [];
        foreach ($value as $key => $item) {
            if (is_string($key) && ($this->isSecret($key) || in_array(strtolower($key), $this->drop, true))) {
                continue;
            }
            $out[$key] = $this->deep($item);
        }

        return $out;
    }

    public function isSecret(string $key): bool
    {
        $key = strtolower($key);
        foreach ($this->keys as $secret) {
            if ($secret !== '' && str_contains($key, $secret)) {
                return true;
            }
        }

        return false;
    }

    private function value(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }
        if (! mb_check_encoding($value, 'UTF-8')) {
            return ['codificacion' => 'base64', 'datos' => base64_encode($value)];
        }
        $first = $value[0] ?? '';
        if (($first === '{' || $first === '[') && strlen($value) > 1) {
            $decoded = json_decode($value, true);
            if (is_array($decoded) && json_last_error() === JSON_ERROR_NONE) {
                return $this->deep($decoded);
            }
        }

        return $value;
    }
}
