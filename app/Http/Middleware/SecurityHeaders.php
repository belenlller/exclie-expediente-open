<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Foundation\Vite;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Cabeceras de seguridad HTTP de línea base (control técnico SGSI).
 *
 * Cumple el hueco §D-2 del Playbook de Seguridad: hoy EXCLIE no emite ninguna
 * cabecera de endurecimiento. Este middleware añade el conjunto SIN riesgo de
 * romper el frontend (Vite + Inertia + Vuetify).
 *
 * Content-Security-Policy: se emite SOLO en modo `Content-Security-Policy-
 * Report-Only` sobre documentos HTML. Report-Only NO bloquea absolutamente
 * nada — el navegador se limita a REPORTAR violaciones en la consola (y a un
 * `report-to`/`report-uri` si se configura), de modo que jamás puede romper
 * scripts/estilos de Vite/Inertia/Vuetify. Es el primer paso deliberado para
 * inventariar los orígenes reales antes de promover a la cabecera `Content-
 * Security-Policy` restrictiva (enforcing), que se hará en un ciclo aparte.
 * La cabecera enforcing NUNCA se emite desde aquí.
 *
 * Anti-caché de PHI: en respuestas AUTENTICADAS (las únicas que pueden llevar
 * expediente) se fuerza `Cache-Control: no-store` para que ni el navegador ni
 * un proxy intermedio almacenen la respuesta. Evita que el expediente quede en
 * la caché de disco del navegador o se restaure vía bfcache (botón «Atrás»)
 * tras el logout en una PC de consultorio compartida. Las páginas públicas
 * (login, landing, registro) quedan intactas. Control LFPDPPP (confidencialidad
 * del titular) e ISO/IEC 27001 A.8.12 (prevención de fuga de datos).
 *
 * Contexto certificación: ISO/IEC 27001 A.8.20/A.8.23 (seguridad de redes /
 * filtrado web) — el alcance de certificación de EXCLIE es SGSI + Consulta
 * Externa GIIS-B015 (MARCO_NORMATIVO §Anillo 7).
 */
class SecurityHeaders
{
    /**
     * Singleton `Vite` del contenedor: guarda el nonce CSP del request para
     * que `@vite` y `@routes(nonce: Vite::cspNonce())` lo estampen en sus
     * `<script>`. Opcional para que los tests puros (sin boot de app) sigan
     * instanciando el middleware sin argumentos; sin Vite no hay nonce.
     */
    public function __construct(private readonly ?Vite $vite = null)
    {
    }

    /**
     * Ruta del colector server-side de violaciones CSP
     * ({@see \App\Http\Controllers\Security\CspReportController}). Mismo origen,
     * referenciada por `report-uri` (legado) y por el grupo `report-to`
     * (Reporting API moderno vía la cabecera `Reporting-Endpoints`).
     */
    private const CSP_REPORT_PATH = '/api/csp-report';

    /** Nombre del grupo de reporte para la directiva `report-to` / cabecera `Reporting-Endpoints`. */
    private const CSP_REPORT_GROUP = 'csp-endpoint';

    public function handle(Request $request, Closure $next): Response
    {
        // Nonce CSP nuevo por request, ANTES de renderizar la vista: el script
        // inline de Ziggy (`@routes`) y el de analítica lo llevan, y la política
        // lo autoriza. Así el único script inline legítimo deja de reportarse
        // sin abrir `'unsafe-inline'` (inventario PROD 2026-10-26: 814 reportes
        // `script-src-elem inline`).
        $nonce = $this->vite?->useCspNonce();

        $response = $next($request);

        // Evita MIME-sniffing (XSS por content-type adivinado).
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // Anti-clickjacking. SAMEORIGIN (no DENY) porque no se embebe en terceros
        // pero sí puede haber iframes internos.
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // No filtrar la URL completa (con IDs/tokens en query) a orígenes cruzados.
        $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');

        // APIs sensibles del navegador con mínimo privilegio, según lo que el
        // frontend usa de verdad (inventario en PermissionsPolicyInventoryTest):
        // micrófono (dictado, Residente) y cámara (captura de INE) solo al propio
        // origen; geolocalización bloqueada porque nadie la usa.
        $response->headers->set('Permissions-Policy', 'geolocation=(), microphone=(self), camera=(self)');

        // Bloquea políticas cross-domain de plugins legados (Flash/PDF).
        $response->headers->set('X-Permitted-Cross-Domain-Policies', 'none');

        // HSTS SOLO sobre HTTPS (prod). Nunca en http de desarrollo, para no
        // forzar https en localhost.
        if ($request->secure()) {
            $response->headers->set(
                'Strict-Transport-Security',
                'max-age=31536000; includeSubDomains'
            );
        }

        // CSP en modo Report-Only (NO bloquea) y SOLO sobre documentos HTML: es
        // en el documento navegable donde el navegador evalúa la política y
        // reporta violaciones. En JSON/API/health-plano la CSP es inerte para el
        // navegador y solo abultaría la respuesta, así que se omite.
        if ($this->isHtmlDocument($response)) {
            $response->headers->set(
                'Content-Security-Policy-Report-Only',
                $this->contentSecurityPolicyReportOnly($nonce)
            );

            // Reporting API moderno: define el grupo `report-to` referenciado por
            // la CSP. Same-origin ⇒ no exige HTTPS ni cabecera Report-To legada.
            // Los navegadores viejos usan `report-uri` (ya en la política).
            $response->headers->set(
                'Reporting-Endpoints',
                sprintf('%s="%s"', self::CSP_REPORT_GROUP, self::CSP_REPORT_PATH)
            );
        }

        // Anti-caché de PHI: SOLO en respuestas con usuario autenticado (guard
        // web / SPA de primera parte por cookie), que son las únicas que pueden
        // transportar expediente. Las respuestas de invitado (login, landing,
        // registro) no se tocan y siguen siendo cacheables. Si un endpoint
        // autenticado declaró EXPRESAMENTE `Cache-Control: public` (opt-in
        // deliberado a caché compartida), se respeta su decisión.
        if ($request->user() !== null && ! $this->hasExplicitPublicCache($response)) {
            $response->headers->set(
                'Cache-Control',
                'no-store, no-cache, must-revalidate, private, max-age=0'
            );
            $response->headers->set('Pragma', 'no-cache');
            $response->headers->set('Expires', '0');
        }

        return $response;
    }

    /**
     * ¿El endpoint pidió caché compartida a propósito?
     *
     * `ResponseHeaderBag` calcula `no-cache, private` por defecto cuando nadie
     * fijó `Cache-Control`, de modo que el token `public` solo aparece si el
     * endpoint lo declaró explícitamente. En ese caso respetamos su decisión y
     * NO forzamos `no-store` (regla: no romper comportamiento deliberado).
     */
    private function hasExplicitPublicCache(Response $response): bool
    {
        return str_contains(
            strtolower((string) $response->headers->get('Cache-Control')),
            'public'
        );
    }

    /**
     * ¿La respuesta es un documento HTML navegable?
     *
     * En la capa donde corre este middleware global, las respuestas HTML
     * (Inertia/Blade) traen `Content-Type: text/html` tras el `prepare()` del
     * router; las respuestas de API traen `application/json`. Un Content-Type
     * aún sin resolver (null) se trata como HTML: preferimos EMITIR la cabecera
     * Report-Only (que es inofensiva) antes que omitirla por duda.
     */
    private function isHtmlDocument(Response $response): bool
    {
        $contentType = $response->headers->get('Content-Type');

        return $contentType === null
            || str_contains(strtolower($contentType), 'text/html');
    }

    /**
     * Política CSP de línea base en modo Report-Only.
     *
     * Refleja la arquitectura real conocida (Laravel + Vite build hasheado en
     * mismo origen + Inertia + Vuetify + GCS + Stripe) para que las violaciones
     * reportadas sean señal útil, no ruido. Puntos deliberados:
     *  · `style-src 'unsafe-inline'`: Vuetify 3 inyecta estilos inline
     *    (atributos style + <style> de tema dinámico). Sin esto, cada pintado
     *    de tema generaría un reporte. Limitación conocida a documentar.
     *  · `img-src data: blob: storage.googleapis.com`: previews DICOM/canvas y
     *    archivos servidos desde GCS.
     *  · `worker-src blob:`: Cornerstone/ECharts pueden generar workers blob.
     *  · `connect-src 'self'`: DELIBERADAMENTE estrecho. Cualquier XHR/WS a
     *    orígenes cruzados (microservicio de voz, biosignal, AiProxy directo)
     *    aparecerá como violación reportada → sirve para inventariar antes de
     *    promover a enforcing. Esa es la función del modo Report-Only.
     *  · `frame-ancestors 'self'`: equivalente CSP de X-Frame-Options.
     *  · `report-uri`/`report-to`: envían cada violación al colector server-side
     *    ({@see \App\Http\Controllers\Security\CspReportController}) para
     *    inventariarlas antes de promover a enforcing. `report-uri` cubre
     *    navegadores legados; `report-to` (grupo definido en `Reporting-Endpoints`)
     *    es el mecanismo moderno. Ambos apuntan a la misma ruta same-origin.
     *  · Orígenes de terceros añadidos por INVENTARIO de PROD (2026-10-26,
     *    `storage/logs/csp-report-*.log`, 05→24 oct, 9,278 reportes, todos con
     *    documento de la app): Google Fonts (`fonts.googleapis.com`
     *    estilos, `fonts.gstatic.com` fuentes — 8,262), Google Maps/Places del
     *    autocompletado de domicilio (`useGooglePlaces.js` — 185), GA4 de las
     *    páginas públicas (`partials/analytics.blade.php` — 8), Font Awesome kit
     *    de las páginas legales/públicas (2) y avatares de Google
     *    (`lh3.googleusercontent.com` — 6). Solo se autoriza lo observado: lo
     *    nuevo seguirá apareciendo como reporte, que es la función de este modo.
     *  · `'nonce-…'` en `script-src`: autoriza los scripts inline que llevan el
     *    nonce del request (Ziggy `@routes`, analítica). Sin `'unsafe-inline'`.
     */
    private function contentSecurityPolicyReportOnly(?string $nonce = null): string
    {
        $scriptSrc = "script-src 'self'"
            .($nonce !== null ? " 'nonce-{$nonce}'" : '')
            .' https://js.stripe.com https://maps.googleapis.com'
            .' https://www.googletagmanager.com https://kit.fontawesome.com';

        // El dictado de la consulta habla directo con el microservicio de voz desde el navegador (2026-11-09: el
        // reporte CSP de producción lo registraba como violación; si la política pasa a bloquear, el dictado se rompe).
        $voice = '';
        if (app()->bound('config')) {   // en pruebas unitarias puras no hay contenedor con config
            $voice = (string) config('services.exclie_voice.url', $voice);
        }
        $voice = rtrim($voice, '/');
        $voiceOrigin = preg_match('#^https://[^/]+#', $voice, $m) ? ' '.$m[0] : '';

        return implode('; ', [
            "default-src 'self'",
            "base-uri 'self'",
            "object-src 'none'",
            "frame-ancestors 'self'",
            "form-action 'self'",
            $scriptSrc,
            "style-src 'self' 'unsafe-inline' https://fonts.googleapis.com",
            "img-src 'self' data: blob: https://storage.googleapis.com https://lh3.googleusercontent.com",
            "font-src 'self' data: https://fonts.gstatic.com",
            "connect-src 'self' https://maps.googleapis.com https://places.googleapis.com https://www.google-analytics.com{$voiceOrigin}",
            "worker-src 'self' blob:",
            "frame-src 'self' https://js.stripe.com",
            'report-uri '.self::CSP_REPORT_PATH,
            'report-to '.self::CSP_REPORT_GROUP,
        ]);
    }
}
