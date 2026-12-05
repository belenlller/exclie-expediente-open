<?php

namespace Tests\Unit\Http\Middleware;

use App\Http\Middleware\SecurityHeaders;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PHPUnit\Framework\TestCase;

/**
 * SGSI (ISO/IEC 27001):
 * la `Permissions-Policy` debe corresponder a las APIs del navegador que el
 * frontend usa de verdad (mínimo privilegio, ISO 27001 A.8.20/A.8.23).
 *
 * Test puro (sin BD ni boot): inventaría `resources/js` y compara contra la
 * cabecera que emite el middleware. Si alguien agrega geolocalización, o quita
 * el micrófono que usa el dictado, esta prueba lo dice antes de producción.
 */
class PermissionsPolicyInventoryTest extends TestCase
{
    /** @return array<string, string> feature => allowlist, p. ej. ['microphone' => '(self)'] */
    private function policy(): array
    {
        $resp = (new SecurityHeaders())->handle(
            Request::create('https://emr.ejemplo.test/v2/dashboard'),
            fn () => new Response('ok')
        );

        $header = (string) $resp->headers->get('Permissions-Policy');
        $this->assertNotSame('', $header, 'Debe emitirse Permissions-Policy');

        $map = [];
        foreach (array_map('trim', explode(',', $header)) as $directive) {
            [$feature, $allow] = array_pad(explode('=', $directive, 2), 2, '');
            $map[$feature] = $allow;
        }

        return $map;
    }

    /**
     * Archivos del frontend que llaman a cada API sensible.
     *
     * @return array{microphone: list<string>, camera: list<string>, geolocation: list<string>}
     */
    private function inventory(): array
    {
        $root = dirname(__DIR__, 4).'/resources/js';
        $found = ['microphone' => [], 'camera' => [], 'geolocation' => []];

        $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS));
        foreach ($it as $file) {
            if (! preg_match('/\.(vue|js|ts)$/', $file->getFilename())) {
                continue;
            }
            $src = (string) file_get_contents($file->getPathname());
            $rel = substr($file->getPathname(), strlen($root) + 1);

            // getUserMedia({ audio: true | {..}, video: {..} }) — se miran los
            // argumentos de la llamada; `audio: false` no pide micrófono.
            if (preg_match_all('/getUserMedia\s*\((.{0,400}?)\)\s*;/s', $src, $calls)) {
                foreach ($calls[1] as $args) {
                    if (preg_match('/\baudio\s*:\s*(true|\{)/', $args)) {
                        $found['microphone'][] = $rel;
                    }
                    if (preg_match('/\bvideo\s*:\s*(true|\{)/', $args)) {
                        $found['camera'][] = $rel;
                    }
                }
            }
            if (preg_match('/navigator\s*\.\s*geolocation\b/', $src)) {
                $found['geolocation'][] = $rel;
            }
        }

        return array_map(fn ($l) => array_values(array_unique($l)), $found);
    }

    public function test_el_inventario_encuentra_el_dictado_y_la_captura_de_ine(): void
    {
        // Ancla de cordura: si el escáner deja de ver estos componentes, las
        // demás pruebas pasarían en vacío.
        $inv = $this->inventory();

        $this->assertContains('Pages/V2/VoiceDictation/Session.vue', $inv['microphone']);
        $this->assertContains('Components/V2/ResidenteDrawer.vue', $inv['microphone']);
        $this->assertContains('Components/V2/IneCaptureCard.vue', $inv['camera']);
        $this->assertNotContains('Components/V2/IneCaptureCard.vue', $inv['microphone'], 'La INE pide audio: false');
    }

    public function test_microfono_y_camara_solo_al_propio_origen_porque_el_frontend_los_usa(): void
    {
        $policy = $this->policy();
        $inv = $this->inventory();

        foreach (['microphone', 'camera'] as $feature) {
            $this->assertNotEmpty($inv[$feature], "Se esperaba al menos un uso de {$feature}");
            $this->assertSame(
                '(self)',
                $policy[$feature] ?? null,
                "{$feature} lo usan ".implode(', ', $inv[$feature]).': debe quedar en (self), ni bloqueado ni abierto a terceros'
            );
        }
    }

    public function test_geolocalizacion_bloqueada_mientras_ningun_componente_la_use(): void
    {
        $policy = $this->policy();
        $uses = $this->inventory()['geolocation'];

        if ($uses === []) {
            $this->assertSame('()', $policy['geolocation'] ?? null, 'Nadie usa geolocalización: debe ir bloqueada, geolocation=()');
        } else {
            $this->assertSame(
                '(self)',
                $policy['geolocation'] ?? null,
                'Ahora la usan '.implode(', ', $uses).': abrir geolocation=(self) en SecurityHeaders a propósito'
            );
        }
    }

    public function test_cada_directiva_tiene_sintaxis_de_lista_de_origenes(): void
    {
        foreach ($this->policy() as $feature => $allow) {
            $this->assertMatchesRegularExpression('/^[a-z][a-z-]*$/', $feature);
            $this->assertMatchesRegularExpression('/^\((self)?\)$/', $allow, "Directiva {$feature}={$allow}");
        }
    }
}
