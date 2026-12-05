<?php

namespace App\Http\Controllers\Security;

use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Psr\Log\LoggerInterface;

/**
 * Colector server-side de violaciones de la CSP (control técnico SGSI).
 *
 * La CSP viaja en modo `Content-Security-Policy-Report-Only` (ver
 * {@see \App\Http\Middleware\SecurityHeaders}). Hasta ahora las violaciones
 * solo se veían en la consola del navegador; este endpoint las **colecta en la
 * bitácora del servidor** para poder inventariarlas antes de promover la CSP a
 * enforcing (seguimiento #1 del anexo SGSI, ciclo 2026-08-31).
 *
 * Contexto certificación: ISO/IEC 27001 A.8.15 (registro) / A.8.16 (monitoreo
 * de actividades) — alcance SGSI + Consulta Externa GIIS-B015
 * (NOM-024 y guía GIIS-B015).
 *
 * Diseño defensivo (endpoint PÚBLICO sin cookies/CSRF — el navegador hace POST
 * anónimo con `report-uri`/`report-to`):
 *  · NO toca la base de datos (cero PHI, cero migración) — solo escribe log.
 *  · Cuerpos vacíos o no-JSON se ignoran (204) sin registrar ruido.
 *  · Cada campo se **sanitiza** (sin CR/LF → anti-log-injection) y se **trunca**.
 *  · Las URLs (`document-uri`/`blocked-uri`) se reducen a su **ORIGEN**
 *    (`esquema://host[:puerto]`) — sin path, query, fragmento ni userinfo — para
 *    no registrar UUIDs de paciente, TOKEN de magic-link ni credenciales de URL
 *    (defensa en profundidad SGSI; ver {@see self::origin()}).
 *  · Se registran como máximo {@see self::MAX_REPORTS} reportes por petición.
 *  · Cuerpos > {@see self::MAX_BYTES} se descartan (anti-flooding); el throttle
 *    de la ruta (`throttle:60,1`) limita la tasa por IP.
 *  · SIEMPRE responde 204 No Content (no filtra estado al cliente).
 *
 * El `LoggerInterface` se resuelve al canal `csp` por binding contextual en
 * {@see \App\Providers\AppServiceProvider::register()}.
 */
class CspReportController
{
    /** Tamaño máximo del cuerpo aceptado (bytes). Un reporte CSP real es pequeño. */
    private const MAX_BYTES = 16384;

    /** Máximo de violaciones a registrar por petición (el batch del Reporting API puede traer varias). */
    private const MAX_REPORTS = 10;

    /** Longitud máxima por campo textual registrado. */
    private const MAX_FIELD_LEN = 500;

    public function __construct(private readonly LoggerInterface $logger)
    {
    }

    public function __invoke(Request $request): Response
    {
        $raw = (string) $request->getContent();

        if ($raw === '' || strlen($raw) > self::MAX_BYTES) {
            return $this->noContent();
        }

        $decoded = json_decode($raw, true);
        if (! is_array($decoded)) {
            return $this->noContent();
        }

        $ip = $request->ip();

        foreach (array_slice($this->normalize($decoded), 0, self::MAX_REPORTS) as $violation) {
            $this->logger->warning('CSP violation reported (report-only)', $violation + [
                'ip' => $ip,
                'mode' => 'report-only',
            ]);
        }

        return $this->noContent();
    }

    /**
     * Normaliza los dos formatos posibles a una lista de violaciones con las
     * mismas claves (`document_uri`, `directive`, `blocked_uri`).
     *
     *  · Legacy `report-uri`  → objeto `{"csp-report": {document-uri, violated-directive, blocked-uri, ...}}`
     *    (Content-Type `application/csp-report`).
     *  · Reporting API `report-to` → lista `[{"type":"csp-violation","body":{documentURL, effectiveDirective, blockedURL, ...}}]`
     *    (Content-Type `application/reports+json`).
     *
     * @return array<int, array{document_uri: ?string, directive: ?string, blocked_uri: ?string}>
     */
    private function normalize(array $decoded): array
    {
        // Formato legacy report-uri: {"csp-report": {...}}
        if (isset($decoded['csp-report']) && is_array($decoded['csp-report'])) {
            return [$this->fromLegacy($decoded['csp-report'])];
        }

        // Reporting API: lista de reportes con `body`.
        if (array_is_list($decoded) && $decoded !== []) {
            $out = [];
            foreach ($decoded as $report) {
                if (is_array($report) && isset($report['body']) && is_array($report['body'])) {
                    $out[] = $this->fromReportingApi($report['body']);
                }
            }

            return $out;
        }

        // Un único objeto del Reporting API con `body`.
        if (isset($decoded['body']) && is_array($decoded['body'])) {
            return [$this->fromReportingApi($decoded['body'])];
        }

        return [];
    }

    /** @return array{document_uri: ?string, directive: ?string, blocked_uri: ?string} */
    private function fromLegacy(array $report): array
    {
        return [
            'document_uri' => $this->origin($report['document-uri'] ?? null),
            'directive' => $this->clean($report['violated-directive'] ?? $report['effective-directive'] ?? null),
            'blocked_uri' => $this->origin($report['blocked-uri'] ?? null),
        ];
    }

    /** @return array{document_uri: ?string, directive: ?string, blocked_uri: ?string} */
    private function fromReportingApi(array $body): array
    {
        return [
            'document_uri' => $this->origin($body['documentURL'] ?? null),
            'directive' => $this->clean($body['effectiveDirective'] ?? $body['violatedDirective'] ?? null),
            'blocked_uri' => $this->origin($body['blockedURL'] ?? null),
        ];
    }

    /**
     * Reduce una URL de violación CSP a su ORIGEN (`esquema://host[:puerto]`)
     * antes de registrarla, descartando path, query, fragmento y userinfo.
     *
     * Por qué: para INVENTARIAR violaciones CSP (único fin de este colector, de
     * cara a promover la política a enforcing) basta el ORIGEN — las expresiones
     * de fuente de una CSP (`connect-src https://voz.ejemplo.test`, `img-src
     * https://storage.googleapis.com`) son basadas en origen/esquema, no en path.
     * En cambio el path/query/fragmento/userinfo de las URLs de EXCLIE arrastran
     * PHI y credenciales que el redactor de patrones ({@see \App\Logging\PhiRedactionProcessor})
     * NO puede reconocer: UUID de paciente en `/v2/patients/{uuid}`, TOKEN de
     * magic-link en `/q/{token}` (una credencial), firma de URL firmada
     * (`?signature=&expires=`), tokens de restablecimiento, `?curp=`/`?search=`,
     * o basic-auth embebido (`user:pass@host`). Registrar solo el origen cierra
     * toda esa clase de fuga de un golpe (defensa en profundidad; ISO/IEC 27001
     * A.8.11 enmascaramiento / A.8.12 prevención de fuga, LFPDPPP «PHI/credenciales
     * nunca en logs») SIN perder señal de inventario.
     *
     * Palabras clave CSP (`inline`, `eval`, `self`, …) y esquemas opacos (`data:`,
     * `blob:`, `javascript:`, `filesystem:`) no tienen origen jerárquico: se
     * conserva la palabra o el esquema (el cuerpo opaco no aporta al inventario y
     * puede llevar contenido). Un valor sin host derivable se descarta (`null`)
     * para no arriesgar PHI del path.
     */
    private function origin(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $str = trim((string) $value);
        if ($str === '') {
            return null;
        }

        $parts = parse_url($str);

        // Malformado o sin esquema: palabra clave CSP (inline/eval/self) o valor
        // relativo. No hay query/userinfo que quitar; se sanea y trunca tal cual.
        if ($parts === false || ! isset($parts['scheme'])) {
            return $this->clean($str);
        }

        $scheme = strtolower($parts['scheme']);

        // Esquemas opacos: el "path" es el cuerpo completo (base64, script…). Para
        // inventario CSP solo importa el esquema; el cuerpo puede llevar contenido.
        if (in_array($scheme, ['data', 'blob', 'javascript', 'filesystem'], true)) {
            return $this->clean($scheme);
        }

        // URL jerárquica: conservar SOLO esquema://host[:puerto]. Sin host
        // derivable no reducimos con seguridad → se descarta.
        if (! isset($parts['host']) || $parts['host'] === '') {
            return null;
        }

        $port = isset($parts['port']) ? ':'.$parts['port'] : '';

        return $this->clean($scheme.'://'.$parts['host'].$port);
    }

    /**
     * Sanea un valor para la bitácora: castea a string, elimina saltos de línea
     * y control (anti-log-injection) y trunca. Vacío o no escalar → null.
     */
    private function clean(mixed $value): ?string
    {
        if (! is_scalar($value)) {
            return null;
        }

        $str = preg_replace('/[\x00-\x1F\x7F]+/', ' ', (string) $value);
        $str = trim((string) $str);

        if ($str === '') {
            return null;
        }

        return mb_substr($str, 0, self::MAX_FIELD_LEN);
    }

    private function noContent(): Response
    {
        return new Response('', Response::HTTP_NO_CONTENT);
    }
}
