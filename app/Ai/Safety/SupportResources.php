<?php

declare(strict_types=1);

namespace App\Ai\Safety;

/**
 * Tarjeta de líneas de ayuda + mensaje de contención ESTÁTICO.
 * Todo sale de config/psych_support.php (i18n: líneas por país, nada
 * hardcodeado). Se usa cuando la compuerta marca crisis Y como fallback
 * cuando el modelo falla o Vertex bloquea en una sesión psicológica.
 */
class SupportResources
{
    /**
     * @return array{country: string, message: string, helplines: array}
     */
    public static function card(?string $country = null, ?string $language = null): array
    {
        $country = strtoupper($country ?: (string) config('psych_support.default_country', 'MX'));
        $helplines = config("psych_support.helplines.{$country}")
            ?: config('psych_support.helplines.MX', []);

        $language = $language ?: 'es';
        $message = config("psych_support.containment_messages.{$language}")
            ?: config('psych_support.containment_messages.es')
            ?: (string) config('psych_support.containment_message', '');

        return [
            'country' => $country,
            'message' => $message,
            'helplines' => $helplines,
        ];
    }

    /**
     * País de líneas para un usuario: su región explícita si tiene catálogo;
     * si no, el país por defecto de su idioma (postura regional del piloto).
     */
    public static function countryForUser($user): string
    {
        $region = strtoupper((string) ($user->preferred_region ?? ''));
        if ($region !== '' && config("psych_support.helplines.{$region}")) {
            return $region;
        }
        $lang = (string) ($user->preferred_language ?? 'es');

        return (string) (config("psych_support.language_country.{$lang}") ?? 'MX');
    }

    public static function disclaimer(): string
    {
        return (string) config('psych_support.disclaimer', '');
    }
}
