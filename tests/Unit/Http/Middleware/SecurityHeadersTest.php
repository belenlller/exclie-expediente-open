<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Foundation\Vite;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PHPUnit\Framework\TestCase;

/**
 * Test puro (sin BD, sin boot de app) del middleware de cabeceras de seguridad.
 * Instancia el middleware y pasa un Request/closure sintéticos.
 */
class SecurityHeadersTest extends TestCase
{
    private function pipe(Request $request): Response
    {
        $middleware = new SecurityHeaders();

        return $middleware->handle($request, fn () => new Response('ok'));
    }

    public function test_establece_las_cabeceras_de_linea_base(): void
    {
        $resp = $this->pipe(Request::create('http://localhost/v2/dashboard'));

        $this->assertSame('nosniff', $resp->headers->get('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $resp->headers->get('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $resp->headers->get('Referrer-Policy'));
        $this->assertSame('none', $resp->headers->get('X-Permitted-Cross-Domain-Policies'));
        $this->assertStringContainsString('microphone=(self)', $resp->headers->get('Permissions-Policy'));
        $this->assertStringContainsString('geolocation=()', $resp->headers->get('Permissions-Policy'));
    }

    public function test_hsts_solo_sobre_https(): void
    {
        $http = $this->pipe(Request::create('http://localhost/'));
        $this->assertNull(
            $http->headers->get('Strict-Transport-Security'),
            'HSTS no debe emitirse sobre http (dev)'
        );

        $https = $this->pipe(Request::create('https://emr.ejemplo.test/'));
        $this->assertStringContainsString(
            'max-age=31536000',
            (string) $https->headers->get('Strict-Transport-Security')
        );
        $this->assertStringContainsString(
            'includeSubDomains',
            (string) $https->headers->get('Strict-Transport-Security')
        );
    }

    public function test_no_impone_csp_restrictiva(): void
    {
        // Decisión de diseño: NUNCA emitir la CSP enforcing desde este middleware
        // (rompería Vite/Inertia). Solo entra en modo Report-Only (ver abajo).
        $resp = $this->pipe(Request::create('https://emr.ejemplo.test/'));

        $this->assertNull($resp->headers->get('Content-Security-Policy'));
    }

    public function test_emite_csp_report_only_en_documentos_html(): void
    {
        // Sobre un documento HTML (Response de string ⇒ text/html) se emite la
        // CSP en modo Report-Only: REPORTA violaciones, NO bloquea. Es el primer
        // paso para inventariar orígenes antes de promover a enforcing.
        $resp = $this->pipe(Request::create('https://emr.ejemplo.test/v2/dashboard'));

        $csp = $resp->headers->get('Content-Security-Policy-Report-Only');
        $this->assertNotNull($csp, 'Debe emitirse CSP Report-Only en HTML');

        // Directivas de línea base que reflejan la arquitectura real.
        $this->assertStringContainsString("default-src 'self'", $csp);
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $this->assertStringContainsString("base-uri 'self'", $csp);
        // Vuetify inyecta estilos inline: la política los contempla a propósito.
        $this->assertStringContainsString("style-src 'self' 'unsafe-inline'", $csp);
        // GCS para archivos/imágenes; blob/data para previews DICOM/canvas.
        $this->assertStringContainsString('https://storage.googleapis.com', $csp);

        // GARANTÍA CRÍTICA: la cabecera enforcing sigue AUSENTE ⇒ no puede
        // romper el frontend por más que la política Report-Only sea estricta.
        $this->assertNull(
            $resp->headers->get('Content-Security-Policy'),
            'La CSP enforcing jamás debe emitirse desde este middleware'
        );
    }

    public function test_csp_report_only_apunta_al_colector_server_side(): void
    {
        // La CSP Report-Only debe enrutar cada violación al colector same-origin
        // por ambos mecanismos: `report-uri` (legado) y `report-to` (moderno).
        // La cabecera `Reporting-Endpoints` define el grupo `report-to`.
        $resp = $this->pipe(Request::create('https://emr.ejemplo.test/v2/dashboard'));

        $csp = (string) $resp->headers->get('Content-Security-Policy-Report-Only');
        $this->assertStringContainsString('report-uri /api/csp-report', $csp);
        $this->assertStringContainsString('report-to csp-endpoint', $csp);

        $this->assertSame(
            'csp-endpoint="/api/csp-report"',
            $resp->headers->get('Reporting-Endpoints'),
            'Debe declararse el grupo report-to via Reporting-Endpoints en HTML'
        );

        // La enforcing sigue AUSENTE: reportar no es bloquear.
        $this->assertNull($resp->headers->get('Content-Security-Policy'));
    }

    public function test_json_no_recibe_reporting_endpoints(): void
    {
        // Reporting-Endpoints acompaña a la CSP, que solo se emite en HTML.
        $middleware = new SecurityHeaders();

        $resp = $middleware->handle(
            Request::create('https://emr.ejemplo.test/api/pacientes/1/archivos'),
            fn () => new JsonResponse(['ok' => true])
        );

        $this->assertNull($resp->headers->get('Reporting-Endpoints'));
        $this->assertNull($resp->headers->get('Content-Security-Policy-Report-Only'));
    }

    public function test_no_emite_csp_en_respuestas_json(): void
    {
        // En JSON/API la CSP es inerte para el navegador; se omite para no
        // abultar la respuesta. El resto del endurecimiento SÍ se mantiene.
        $middleware = new SecurityHeaders();

        $resp = $middleware->handle(
            Request::create('https://emr.ejemplo.test/api/pacientes/1/archivos'),
            fn () => new JsonResponse(['ok' => true])
        );

        $this->assertNull($resp->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertNull($resp->headers->get('Content-Security-Policy'));
        // Las cabeceras base siguen presentes sobre JSON.
        $this->assertSame('nosniff', $resp->headers->get('X-Content-Type-Options'));
        $this->assertSame('{"ok":true}', $resp->getContent());
    }

    public function test_cubre_respuestas_json_de_la_api(): void
    {
        // Las rutas de routes/api.php responden JSON (auth:sanctum). El mismo
        // middleware endurece esas respuestas al registrarse en el grupo `api`
        // (bootstrap/app.php). Aquí se prueba que es JSON-safe: emite las
        // cabeceras sobre un JsonResponse igual que sobre un Response HTML.
        $middleware = new SecurityHeaders();

        $resp = $middleware->handle(
            Request::create('https://emr.ejemplo.test/api/pacientes/1/archivos'),
            fn () => new JsonResponse(['ok' => true])
        );

        $this->assertInstanceOf(JsonResponse::class, $resp);
        $this->assertSame('nosniff', $resp->headers->get('X-Content-Type-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $resp->headers->get('Referrer-Policy'));
        $this->assertStringContainsString(
            'max-age=31536000',
            (string) $resp->headers->get('Strict-Transport-Security'),
            'HSTS debe emitirse sobre https también en respuestas de API'
        );
        // No debe corromper el cuerpo JSON.
        $this->assertSame('{"ok":true}', $resp->getContent());
    }

    /**
     * Seguimiento #4 del anexo SGSI (ciclo 2026-08-29): las rutas que viven
     * FUERA de los grupos `web`/`api` — `/up` (health) y `/mcp/{dev,emr,analytics}`
     * de routes/ai.php (cargado en el closure `then:`) — quedaban sin cabeceras.
     * Al pasar el registro a middleware GLOBAL (bootstrap/app.php), el mismo
     * middleware las endurece. Aquí se prueba que produce las cabeceras para
     * peticiones a esas rutas (comportamiento independiente de la ruta).
     */
    public function test_endurece_rutas_fuera_de_web_y_api(): void
    {
        foreach (['https://emr.ejemplo.test/up', 'https://emr.ejemplo.test/mcp/dev'] as $url) {
            $resp = $this->pipe(Request::create($url));

            $this->assertSame('nosniff', $resp->headers->get('X-Content-Type-Options'), $url);
            $this->assertSame('SAMEORIGIN', $resp->headers->get('X-Frame-Options'), $url);
            $this->assertStringContainsString(
                'max-age=31536000',
                (string) $resp->headers->get('Strict-Transport-Security'),
                "HSTS debe emitirse en $url (https)"
            );
        }
    }

    /**
     * El middleware promete ser idempotente (usa headers->set(), no ->add()).
     * Esto respalda el registro global: aunque una respuesta pasara dos veces
     * por el middleware, cada cabecera queda con UN solo valor, sin duplicar.
     */
    public function test_es_idempotente(): void
    {
        $middleware = new SecurityHeaders();
        $request = Request::create('https://emr.ejemplo.test/v2/dashboard');

        // Dos pasadas encadenadas sobre la misma respuesta.
        $resp = $middleware->handle(
            $request,
            fn () => $middleware->handle($request, fn () => new Response('ok'))
        );

        // all() devuelve arrays por nombre de cabecera: un solo valor, no dos.
        $this->assertSame(['nosniff'], $resp->headers->all('X-Content-Type-Options'));
        $this->assertSame(['SAMEORIGIN'], $resp->headers->all('X-Frame-Options'));
        $this->assertCount(1, $resp->headers->all('Strict-Transport-Security'));
        $this->assertSame('ok', $resp->getContent());
    }

    /**
     * Request con usuario autenticado resuelto (guard web / SPA de primera parte
     * por cookie). Puro: el resolver es un closure, no toca BD ni container.
     */
    private function authRequest(string $url): Request
    {
        $request = Request::create($url);
        $request->setUserResolver(fn () => new \stdClass());

        return $request;
    }

    public function test_respuesta_autenticada_fuerza_no_store(): void
    {
        // Un usuario autenticado puede recibir expediente ⇒ la respuesta no debe
        // quedar en la caché de disco del navegador ni restaurarse por bfcache
        // (botón «Atrás») tras el logout en una PC de consultorio compartida.
        $middleware = new SecurityHeaders();
        $resp = $middleware->handle(
            $this->authRequest('https://emr.ejemplo.test/v2/patients/1'),
            fn () => new Response('<html>expediente</html>')
        );

        $cache = strtolower((string) $resp->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $cache);
        $this->assertStringContainsString('private', $cache);
        $this->assertSame('no-cache', $resp->headers->get('Pragma'));
        $this->assertSame('0', $resp->headers->get('Expires'));
    }

    public function test_respuesta_de_invitado_no_se_marca_no_store(): void
    {
        // Sin usuario (login/landing/registro): la caché no se toca ⇒ esas
        // páginas públicas siguen siendo cacheables por el navegador/CDN.
        $resp = $this->pipe(Request::create('https://emr.ejemplo.test/login'));

        $this->assertStringNotContainsString(
            'no-store',
            strtolower((string) $resp->headers->get('Cache-Control')),
            'Las páginas de invitado no deben forzarse a no-store'
        );
        $this->assertNull($resp->headers->get('Pragma'));
    }

    public function test_respeta_cache_publica_declarada_por_el_endpoint(): void
    {
        // Un endpoint autenticado que declara EXPRESAMENTE `public` (opt-in a
        // caché compartida) conserva su decisión: el middleware no la pisa.
        $middleware = new SecurityHeaders();
        $resp = $middleware->handle(
            $this->authRequest('https://emr.ejemplo.test/v2/algo-publico'),
            function () {
                $r = new Response('ok');
                $r->headers->set('Cache-Control', 'public, max-age=600');

                return $r;
            }
        );

        $cache = strtolower((string) $resp->headers->get('Cache-Control'));
        $this->assertStringContainsString('public', $cache);
        $this->assertStringNotContainsString('no-store', $cache);
    }

    /** @return array<string, string> directiva => fuentes */
    private function directives(string $csp): array
    {
        $map = [];
        foreach (array_filter(array_map('trim', explode(';', $csp))) as $part) {
            [$name, $sources] = array_pad(explode(' ', $part, 2), 2, '');
            $map[$name] = $sources;
        }

        return $map;
    }

    public function test_con_vite_el_nonce_existe_antes_de_renderizar_y_va_en_script_src(): void
    {
        $vite = new Vite();
        $nonceAlRenderizar = null;

        $resp = (new SecurityHeaders($vite))->handle(
            Request::create('https://emr.ejemplo.test/v2/dashboard'),
            function () use ($vite, &$nonceAlRenderizar) {
                // La vista (`@routes`, `@vite`) lee el nonce del singleton aquí.
                $nonceAlRenderizar = $vite->cspNonce();

                return new Response('ok');
            }
        );

        $this->assertNotNull($nonceAlRenderizar, 'El nonce debe fijarse ANTES de $next()');
        $this->assertSame(40, strlen($nonceAlRenderizar));

        $d = $this->directives((string) $resp->headers->get('Content-Security-Policy-Report-Only'));
        $this->assertStringContainsString("'nonce-{$nonceAlRenderizar}'", $d['script-src']);
        // El nonce sustituye a 'unsafe-inline'; nunca deben convivir.
        $this->assertStringNotContainsString("'unsafe-inline'", $d['script-src']);
        $this->assertNull($resp->headers->get('Content-Security-Policy'));
    }

    public function test_el_nonce_cambia_en_cada_request(): void
    {
        $vite = new Vite();
        $middleware = new SecurityHeaders($vite);

        $middleware->handle(Request::create('https://emr.ejemplo.test/v2/patients'), fn () => new Response('ok'));
        $primero = $vite->cspNonce();
        $middleware->handle(Request::create('https://emr.ejemplo.test/v2/patients'), fn () => new Response('ok'));

        $this->assertNotSame($primero, $vite->cspNonce());
    }

    public function test_sin_vite_no_hay_nonce_en_la_politica(): void
    {
        $d = $this->directives((string) $this->pipe(Request::create('https://emr.ejemplo.test/v2/dashboard'))
            ->headers->get('Content-Security-Policy-Report-Only'));

        $this->assertStringNotContainsString("'nonce-", $d['script-src']);
    }

    public function test_autoriza_los_origenes_del_inventario_de_prod(): void
    {
        // Inventario PROD 2026-10-26 (csp-report-*.log, 05→24 oct): cada origen
        // legítimo observado queda autorizado en SU directiva, no en otra.
        $d = $this->directives((string) $this->pipe(Request::create('https://emr.ejemplo.test/v2/dashboard'))
            ->headers->get('Content-Security-Policy-Report-Only'));

        $this->assertStringContainsString('https://fonts.googleapis.com', $d['style-src']);
        $this->assertStringContainsString('https://fonts.gstatic.com', $d['font-src']);
        $this->assertStringContainsString('https://maps.googleapis.com', $d['script-src']);
        $this->assertStringContainsString('https://maps.googleapis.com', $d['connect-src']);
        $this->assertStringContainsString('https://places.googleapis.com', $d['connect-src']);
        $this->assertStringContainsString('https://www.googletagmanager.com', $d['script-src']);
        $this->assertStringContainsString('https://www.google-analytics.com', $d['connect-src']);
        // El navegador llama al microservicio de voz (dictado de la consulta).
        // El origen del microservicio de voz sale de EXCLIE_VOICE_URL de cada instalación; sin configurarlo no se
        // autoriza ningún origen de más.
        $this->assertStringNotContainsString('voz', $d['connect-src']);
        $this->assertStringContainsString('https://kit.fontawesome.com', $d['script-src']);
        $this->assertStringContainsString('https://lh3.googleusercontent.com', $d['img-src']);

        // Lo que NO se abrió: inline de script, comodines y el origen de prueba.
        $this->assertStringNotContainsString("'unsafe-inline'", $d['script-src']);
        $this->assertStringNotContainsString("'unsafe-eval'", $d['script-src']);
        $this->assertStringNotContainsString('*', implode(' ', $d));
        $this->assertStringNotContainsString('evil.example', implode(' ', $d));
    }
}
