<?php

namespace App\Http\Requests\Privacy\Concerns;

use Carbon\Carbon;
use Closure;

/**
 * Reglas compartidas del registro de vulneraciones. Un incidente lleva cuentas y categorías, no datos de una persona:
 * los textos libres rechazan lo que parece una CURP o un número de teléfono o de seguridad social. No es un filtro
 * completo (un nombre no se puede detectar), por eso la pantalla también lo pide en palabras.
 */
trait ValidatesSecurityIncidentText
{
    /** CURP, 10 dígitos o más seguidos (teléfono, NSS) o un teléfono escrito en grupos (614 555 0000, 55-5555-0000). */
    public const PERSONAL_IDENTIFIER_PATTERNS = [
        '/\b[A-Z][AEIOUX][A-Z]{2}\d{6}[HMX][A-Z]{5}[A-Z0-9]\d\b/i',
        '/(?<!\d)\d{10,}(?!\d)/',
        '/(?<!\d)\(?\d{2,3}\)?[\s\-.]\d{3,4}[\s\-.]\d{4}(?!\d)/',
    ];

    protected function withoutPersonalIdentifiers(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! is_string($value)) {
                return;
            }
            foreach (self::PERSONAL_IDENTIFIER_PATTERNS as $pattern) {
                if (preg_match($pattern, $value)) {
                    $fail('Quita la CURP, el teléfono o el número de la persona: el registro solo lleva cuentas y categorías, no datos de alguien en particular.');

                    return;
                }
            }
        };
    }

    /** Fecha y hora capturadas en la zona de la organización (campo datetime-local), nunca en el futuro. */
    protected function localDateTimeNotInFuture(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            $at = self::parseLocal($value);
            if (! $at) {
                $fail('Escribe una fecha y hora válidas.');

                return;
            }
            if ($at->gt(now()->addMinutes(5))) {
                $fail('La fecha no puede estar en el futuro.');
            }
        };
    }

    public static function parseLocal(mixed $value): ?Carbon
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }
        try {
            return Carbon::parse($value, orgTimezone())->utc();
        } catch (\Throwable) {
            return null;
        }
    }
}
