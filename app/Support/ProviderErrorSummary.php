<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Http\Client\Response;

/**
 * Resumen de una respuesta de error de un proveedor externo (Gemini, Anthropic, Google Healthcare) que se puede
 * escribir en el log: código HTTP, tipo de error y el id de petición si lo hay. El cuerpo no: puede repetir texto
 * clínico de la petición o identificadores del paciente (seguimiento de la revisión de seguridad 2026-11-25).
 */
final class ProviderErrorSummary
{
    /** Solo códigos cortos (INVALID_ARGUMENT, overloaded_error); un texto libre nunca pasa. */
    private const CODE_PATTERN = '/^[A-Za-z][A-Za-z0-9_.\-]{0,63}$/';

    private const REQUEST_ID_PATTERN = '/^[A-Za-z0-9_\-:.]{1,128}$/';

    private const REQUEST_ID_HEADERS = ['request-id', 'x-request-id', 'x-goog-request-id', 'x-cloud-trace-context'];

    /**
     * @return array{status: int, error_type: ?string, request_id: ?string}
     */
    public static function fromResponse(Response $response): array
    {
        $json = rescue(fn () => $response->json(), null, false);
        $json = is_array($json) ? $json : [];

        // Anthropic: error.type. Google (Gemini, Vertex, Healthcare): error.status. FHIR OperationOutcome: issue[0].code.
        $errorType = self::code(data_get($json, 'error.type'))
            ?? self::code(data_get($json, 'error.status'))
            ?? self::code(data_get($json, 'issue.0.code'));

        $requestId = self::requestId(data_get($json, 'request_id'));
        foreach (self::REQUEST_ID_HEADERS as $header) {
            $requestId ??= self::requestId($response->header($header));
        }

        return [
            'status' => $response->status(),
            'error_type' => $errorType,
            'request_id' => $requestId,
        ];
    }

    /** Texto corto para el mensaje de una excepción: «HTTP 429 (RESOURCE_EXHAUSTED)». */
    public static function describe(Response $response): string
    {
        $summary = self::fromResponse($response);

        return 'HTTP '.$summary['status']
            .($summary['error_type'] !== null ? " ({$summary['error_type']})" : '')
            .($summary['request_id'] !== null ? " [request_id {$summary['request_id']}]" : '');
    }

    private static function code(mixed $value): ?string
    {
        return is_string($value) && preg_match(self::CODE_PATTERN, $value) === 1 ? $value : null;
    }

    private static function requestId(mixed $value): ?string
    {
        if (! is_string($value) || $value === '') {
            return null;
        }

        // x-cloud-trace-context trae "TRACE_ID/SPAN_ID;o=1": basta el trace id.
        $value = explode('/', $value, 2)[0];

        return preg_match(self::REQUEST_ID_PATTERN, $value) === 1 ? $value : null;
    }
}
