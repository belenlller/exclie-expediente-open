<?php

namespace App\Logging;

use Monolog\LogRecord;
use Monolog\Processor\ProcessorInterface;

/**
 * Procesador Monolog que redacta PHI y secretos ANTES de que un registro se
 * escriba a disco (control técnico SGSI de higiene de bitácora).
 *
 * Motivo de cumplimiento: la regla del proyecto fija la línea dura "PHI nunca
 * en logs" (LFPDPPP 2025 — confidencialidad del titular) y NOM-024 exige
 * trazabilidad SIN exponer datos sensibles del paciente. Un `Log::error($e)`
 * con un mensaje de excepción que arrastra un correo, una CURP o un token de
 * sesión deja PHI/credenciales en `storage/logs/*.log`. Este procesador es la
 * red de defensa-en-profundidad: aunque un call-site olvide sanear, el dato
 * sensible no toca el disco.
 *
 * Controles ISO/IEC 27001: A.8.11 (enmascaramiento de datos), A.8.12
 * (prevención de fuga de datos), A.8.15 (registro de eventos). Alcance de
 * certificación de EXCLIE: SGSI + Consulta Externa GIIS-B015
 * (MARCO_NORMATIVO §Anillo 7).
 *
 * Diseño conservador (minimiza falsos positivos y CERO riesgo de tumbar el
 * logging):
 *  · Solo se redactan patrones de ALTA confianza (correo, CURP, RFC, tokens
 *    Bearer) y claves de contexto notoriamente sensibles (password, token,
 *    secret, authorization, curp, rfc, api_key…).
 *  · NO se redactan números de teléfono ni cadenas ambiguas (evita comerse
 *    folios/fechas legítimos que sí ayudan a depurar).
 *  · Nunca lanza: cualquier excepción se traga y se devuelve el registro
 *    intacto — un fallo del saneo jamás debe impedir que se escriba el log.
 */
class PhiRedactionProcessor implements ProcessorInterface
{
    /** Marcador para valores de claves sensibles. */
    private const REDACTED = '[REDACTED]';

    /** Profundidad máxima al recorrer arreglos de contexto anidados. */
    private const MAX_DEPTH = 8;

    /**
     * No se aplican regex a cadenas más largas que esto (p. ej. un dump/HTML
     * gigante): se dejan intactas para no pagar un barrido PCRE patológico. El
     * saneo por-clave sigue aplicando a esos valores.
     */
    private const MAX_SCAN_LENGTH = 50000;

    /**
     * Subcadenas (case-insensitive) que marcan una CLAVE de contexto como
     * sensible: su valor se reemplaza completo por [REDACTED], sea cual sea su
     * tipo. Curadas para no atrapar claves inocuas.
     *
     * @var list<string>
     */
    private const SENSITIVE_KEYS = [
        'password', 'passwd', 'secret', 'api_key', 'apikey', 'token',
        'authorization', 'credentials', 'private_key', 'curp', 'rfc',
    ];

    /**
     * Patrones de VALOR de alta confianza → su reemplazo. Se aplican al mensaje
     * y a los valores string no cubiertos por una clave sensible.
     *
     * @var array<string,string>
     */
    private const VALUE_PATTERNS = [
        // Bearer <token> en cabeceras/mensajes de auth (antes que el token suelto).
        '/Bearer\s+[A-Za-z0-9._\-]+/i' => 'Bearer [TOKEN_REDACTED]',
        // Correo electrónico.
        '/[A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,}/i' => '[EMAIL_REDACTED]',
        // CURP (18): 4 letras + 6 dígitos + sexo H, M o X (RENAPO emite X desde 2022) + 5 letras + [A-Z0-9] + dígito.
        // Para tapar no hace falta validar: también cae un borrador («00» o «XX») o una posición 2 fuera de regla.
        '/\b[A-Z]{4}\d{6}[HMX][A-Z]{5}[A-Z0-9]{2}\b/i' => '[CURP_REDACTED]',
        // RFC persona física (13) y moral (12), con estructura de fecha.
        '/\b[A-ZÑ&]{3,4}\d{6}[A-Z0-9]{3}\b/i' => '[RFC_REDACTED]',
    ];

    public function __invoke(LogRecord $record): LogRecord
    {
        try {
            return $record->with(
                message: $this->redactString($record->message),
                context: $this->redactArray($record->context, 0),
                // 'extra' es la tercera bolsa del LogRecord: la pueblan los
                // processors automáticos de Monolog (WebProcessor → url/ip/
                // referrer, IntrospectionProcessor, etc.), NO el call-site. Una
                // URL con `?email=` o un magic-link token aterriza aquí sin que
                // nadie lo saneara. Se redacta con el mismo criterio que
                // 'context' para que 'extra' no sea una puerta trasera de PHI.
                extra: $this->redactArray($record->extra, 0),
            );
        } catch (\Throwable) {
            // El saneo jamás debe impedir que se escriba el log.
            return $record;
        }
    }

    /**
     * @param  array<mixed>  $data
     * @return array<mixed>
     */
    private function redactArray(array $data, int $depth): array
    {
        if ($depth >= self::MAX_DEPTH) {
            return $data;
        }

        $out = [];
        foreach ($data as $key => $value) {
            if (\is_string($key) && $this->isSensitiveKey($key)) {
                $out[$key] = self::REDACTED;

                continue;
            }

            if (\is_array($value)) {
                $out[$key] = $this->redactArray($value, $depth + 1);
            } elseif (\is_string($value)) {
                $out[$key] = $this->redactString($value);
            } else {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    private function isSensitiveKey(string $key): bool
    {
        $lower = strtolower($key);
        foreach (self::SENSITIVE_KEYS as $needle) {
            if (str_contains($lower, $needle)) {
                return true;
            }
        }

        return false;
    }

    private function redactString(string $value): string
    {
        if ($value === '' || strlen($value) > self::MAX_SCAN_LENGTH) {
            return $value;
        }

        return (string) preg_replace(
            array_keys(self::VALUE_PATTERNS),
            array_values(self::VALUE_PATTERNS),
            $value
        );
    }
}
