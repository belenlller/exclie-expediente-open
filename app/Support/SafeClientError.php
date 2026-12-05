<?php

declare(strict_types=1);

namespace App\Support;

use App\Ai\Privacy\PatientAiOptOutException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Qué se le dice al cliente cuando algo falla y qué se deja en el registro del servidor (revisión de acceso a la IA,
 * B5, 2026-11-29). El texto de una excepción puede llevar el SQL con sus valores (datos del paciente) o la dirección y
 * el proyecto del proveedor de IA: al cliente solo llegan los mensajes que escribimos para el usuario (validación,
 * autorización, abort() y la oposición del paciente); todo lo demás recibe el mensaje genérico.
 *
 * Al registro va la clase, el código y el lugar; el texto, recortado, salvo el de base de datos, que se reescribe sin
 * los valores (QueryExceptionWithoutBindings).
 */
final class SafeClientError
{
    public const GENERIC = 'Ocurrió un error interno; quedó registrado para revisión.';

    public static function message(Throwable $e, string $generic = self::GENERIC): string
    {
        return match (true) {
            $e instanceof ValidationException => implode(' ', Arr::flatten($e->errors())),
            $e instanceof AuthorizationException, $e instanceof PatientAiOptOutException => $e->getMessage() !== '' ? $e->getMessage() : $generic,
            $e instanceof HttpExceptionInterface => $e->getMessage() !== '' ? $e->getMessage() : $generic,
            default => $generic,
        };
    }

    /** @return array{exception: string, code: int|string, at: string, detail: ?string} */
    public static function logContext(Throwable $e): array
    {
        $detail = match (true) {
            $e instanceof QueryException => QueryExceptionWithoutBindings::from($e)->getMessage(),
            $e instanceof \PDOException => null,
            default => $e->getMessage(),
        };

        return [
            'exception' => $e::class,
            'code' => $e->getCode(),
            'at' => basename($e->getFile()).':'.$e->getLine(),
            'detail' => $detail !== null ? mb_substr($detail, 0, 300) : null,
        ];
    }

    /** Resumen de una línea para bitácoras propias (p. ej. mcp_audit_logs.error_message). */
    public static function summary(Throwable $e): string
    {
        $c = self::logContext($e);

        return mb_substr("{$c['exception']} ({$c['code']}) en {$c['at']}".($c['detail'] !== null ? ": {$c['detail']}" : ''), 0, 500);
    }

    public static function log(string $where, Throwable $e, array $context = []): void
    {
        Log::warning($where, $context + self::logContext($e));
    }
}
