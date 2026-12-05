<?php

namespace Tests\Unit\Http\Controllers\Security;

use App\Http\Controllers\Security\CspReportController;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use Psr\Log\AbstractLogger;

/**
 * Test puro (sin BD, sin boot de app, sin red) del colector de violaciones CSP.
 * Inyecta un logger espía y construye Requests sintéticos con Request::create().
 */
class CspReportControllerTest extends TestCase
{
    private function spyLogger(): AbstractLogger
    {
        return new class extends AbstractLogger {
            /** @var array<int, array{level: mixed, message: string, context: array}> */
            public array $records = [];

            public function log($level, string|\Stringable $message, array $context = []): void
            {
                $this->records[] = ['level' => $level, 'message' => (string) $message, 'context' => $context];
            }
        };
    }

    private function post(string $body, string $type = 'application/csp-report'): Request
    {
        return Request::create('/api/csp-report', 'POST', [], [], [], ['CONTENT_TYPE' => $type], $body);
    }

    public function test_registra_violacion_legacy_report_uri_y_responde_204(): void
    {
        $spy = $this->spyLogger();
        $controller = new CspReportController($spy);

        $body = json_encode(['csp-report' => [
            'document-uri' => 'https://emr.ejemplo.test/v2/dashboard',
            'violated-directive' => 'connect-src',
            'blocked-uri' => 'https://voz.ejemplo.test/ws',
        ]]);

        $resp = $controller->__invoke($this->post($body));

        $this->assertSame(204, $resp->getStatusCode());
        $this->assertSame('', $resp->getContent());
        $this->assertCount(1, $spy->records);

        $rec = $spy->records[0];
        $this->assertStringContainsString('CSP violation', $rec['message']);
        // URLs reducidas a su origen (sin path) — ver origin().
        $this->assertSame('https://emr.ejemplo.test', $rec['context']['document_uri']);
        $this->assertSame('connect-src', $rec['context']['directive']);
        $this->assertSame('https://voz.ejemplo.test', $rec['context']['blocked_uri']);
        $this->assertSame('report-only', $rec['context']['mode']);
        $this->assertArrayHasKey('ip', $rec['context']);
    }

    public function test_registra_violacion_reporting_api_report_to(): void
    {
        $spy = $this->spyLogger();
        $controller = new CspReportController($spy);

        $body = json_encode([[
            'type' => 'csp-violation',
            'body' => [
                'documentURL' => 'https://emr.ejemplo.test/portal',
                'effectiveDirective' => 'img-src',
                'blockedURL' => 'https://evil.example/x.png',
            ],
        ]]);

        $resp = $controller->__invoke($this->post($body, 'application/reports+json'));

        $this->assertSame(204, $resp->getStatusCode());
        $this->assertCount(1, $spy->records);
        $this->assertSame('img-src', $spy->records[0]['context']['directive']);
        // URLs reducidas a su origen (sin path) — ver origin().
        $this->assertSame('https://evil.example', $spy->records[0]['context']['blocked_uri']);
        $this->assertSame('https://emr.ejemplo.test', $spy->records[0]['context']['document_uri']);
    }

    public function test_ignora_cuerpo_vacio_o_no_json(): void
    {
        $spy = $this->spyLogger();
        $controller = new CspReportController($spy);

        $this->assertSame(204, $controller->__invoke($this->post(''))->getStatusCode());
        $this->assertSame(204, $controller->__invoke($this->post('not json {['))->getStatusCode());
        // Un escalar JSON válido tampoco es un reporte → nada que registrar.
        $this->assertSame(204, $controller->__invoke($this->post('"solo-string"'))->getStatusCode());

        $this->assertCount(0, $spy->records, 'Cuerpos vacíos/no-array no deben ensuciar la bitácora');
    }

    public function test_sanitiza_saltos_de_linea_en_directiva_y_trunca_valores_no_url(): void
    {
        $spy = $this->spyLogger();
        $controller = new CspReportController($spy);

        $body = json_encode(['csp-report' => [
            'document-uri' => 'https://emr.ejemplo.test/x',
            // Intento de inyección de log con CRLF en la directiva.
            'violated-directive' => "connect-src\r\nFAKE 2026-01-01 injected line",
            // Valor no-URL desmesuradamente largo (palabra clave rota) → truncado.
            'blocked-uri' => str_repeat('a', 600),
        ]]);

        $controller->__invoke($this->post($body));
        $rec = $spy->records[0]['context'];

        $this->assertStringNotContainsString("\n", $rec['directive'], 'No debe conservar saltos de línea (anti log-injection)');
        $this->assertStringNotContainsString("\r", $rec['directive']);
        // document-uri reducido a su origen (sin path).
        $this->assertSame('https://emr.ejemplo.test', $rec['document_uri']);
        // Un valor no-URL largo se trunca a 500 chars (clean()).
        $this->assertLessThanOrEqual(500, mb_strlen($rec['blocked_uri']), 'El campo debe truncarse a 500 chars');
    }

    public function test_document_uri_se_reduce_a_origen_descartando_path_query_y_fragmento(): void
    {
        // El path lleva UUID de paciente; el query, CURP y término de búsqueda; el
        // blocked-uri, un token en el query. Nada de eso debe llegar a la bitácora.
        $spy = $this->spyLogger();
        $controller = new CspReportController($spy);

        $body = json_encode(['csp-report' => [
            'document-uri' => 'https://emr.ejemplo.test/v2/patients/9b7c2e10-uuid/consultations?curp=XAXX010101HDFXXX09&q=Juan%20Perez#soap',
            'violated-directive' => 'img-src',
            'blocked-uri' => 'https://cdn.tercero.example/x.png?token=SECRETO123',
        ]]);

        $controller->__invoke($this->post($body));
        $rec = $spy->records[0]['context'];

        $this->assertSame('https://emr.ejemplo.test', $rec['document_uri']);
        $this->assertSame('https://cdn.tercero.example', $rec['blocked_uri']);

        $joined = $rec['document_uri'].'|'.$rec['blocked_uri'];
        foreach (['9b7c2e10-uuid', 'curp', 'XAXX010101', 'Juan', 'token', 'SECRETO123', '?', '#'] as $leak) {
            $this->assertStringNotContainsString($leak, $joined, "No debe filtrar al log: {$leak}");
        }
    }

    public function test_token_de_magic_link_en_el_path_no_llega_a_la_bitacora(): void
    {
        // La página pública de cuestionarios vive en /q/{token}: el token ES una
        // credencial. Reducir a origen lo elimina aunque viaje en el PATH (el
        // redactor de patrones no lo reconocería como secreto).
        $spy = $this->spyLogger();
        $controller = new CspReportController($spy);

        $token = 'Zx9K2p7Q4mVn8LrT6bWyE1sD3fH5gJ0a';
        $body = json_encode([[
            'type' => 'csp-violation',
            'body' => [
                'documentURL' => "https://emr.ejemplo.test/q/{$token}",
                'effectiveDirective' => 'connect-src',
                'blockedURL' => 'https://voz.ejemplo.test/ws',
            ],
        ]]);

        $controller->__invoke($this->post($body, 'application/reports+json'));
        $rec = $spy->records[0]['context'];

        $this->assertSame('https://emr.ejemplo.test', $rec['document_uri']);
        $this->assertStringNotContainsString($token, $rec['document_uri']);
    }

    public function test_credenciales_basic_auth_embebidas_no_se_registran(): void
    {
        $spy = $this->spyLogger();
        $controller = new CspReportController($spy);

        $body = json_encode(['csp-report' => [
            'document-uri' => 'https://admin:s3cr3t@emr.ejemplo.test/v2/dashboard',
            'violated-directive' => 'script-src',
            'blocked-uri' => 'inline',
        ]]);

        $controller->__invoke($this->post($body));
        $rec = $spy->records[0]['context'];

        $this->assertSame('https://emr.ejemplo.test', $rec['document_uri']);
        $this->assertStringNotContainsString('s3cr3t', $rec['document_uri']);
        $this->assertStringNotContainsString('admin', $rec['document_uri']);
        // La palabra clave CSP del blocked-uri ("inline") se conserva tal cual.
        $this->assertSame('inline', $rec['blocked_uri']);
    }

    public function test_esquema_opaco_data_se_reduce_al_esquema(): void
    {
        $spy = $this->spyLogger();
        $controller = new CspReportController($spy);

        $body = json_encode(['csp-report' => [
            'document-uri' => 'https://emr.ejemplo.test/v2/x',
            'violated-directive' => 'img-src',
            'blocked-uri' => 'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAAB',
        ]]);

        $controller->__invoke($this->post($body));
        $rec = $spy->records[0]['context'];

        $this->assertSame('data', $rec['blocked_uri']);
        $this->assertStringNotContainsString('base64', $rec['blocked_uri']);
    }

    public function test_descarta_cuerpo_gigante(): void
    {
        $spy = $this->spyLogger();
        $controller = new CspReportController($spy);

        // Cuerpo > 16 KB: se descarta sin decodificar (anti-flooding).
        $huge = json_encode(['csp-report' => ['document-uri' => str_repeat('x', 20000)]]);
        $this->assertGreaterThan(16384, strlen($huge));

        $resp = $controller->__invoke($this->post($huge));

        $this->assertSame(204, $resp->getStatusCode());
        $this->assertCount(0, $spy->records);
    }

    public function test_cap_de_reportes_por_peticion(): void
    {
        $spy = $this->spyLogger();
        $controller = new CspReportController($spy);

        $reports = [];
        for ($i = 0; $i < 15; $i++) {
            $reports[] = ['type' => 'csp-violation', 'body' => [
                'documentURL' => "https://emr.ejemplo.test/p{$i}",
                'effectiveDirective' => 'script-src',
                'blockedURL' => "https://evil.example/{$i}.js",
            ]];
        }

        $controller->__invoke($this->post(json_encode($reports), 'application/reports+json'));

        $this->assertCount(10, $spy->records, 'Máximo 10 reportes registrados por petición');
    }
}
