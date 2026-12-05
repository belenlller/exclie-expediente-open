<?php

namespace Tests\Feature\Security;

use Tests\TestCase;

/**
 * El nonce que autoriza la CSP debe ser el MISMO que lleva el `<script>` inline
 * de Ziggy (`@routes`) en la vista raíz `app-v2`: si difieren, el navegador
 * reporta (y con CSP enforcing bloquearía) el script de rutas de toda la app.
 */
class CspNonceRenderTest extends TestCase
{
    public function test_el_script_de_ziggy_lleva_el_nonce_de_la_cabecera(): void
    {
        $this->withoutVite();

        $resp = $this->get('/login');
        $resp->assertOk();

        $csp = (string) $resp->headers->get('Content-Security-Policy-Report-Only');
        $this->assertMatchesRegularExpression("/script-src [^;]*'nonce-([A-Za-z0-9]{40})'/", $csp);
        preg_match("/'nonce-([A-Za-z0-9]{40})'/", $csp, $m);

        $this->assertStringContainsString(
            '<script type="text/javascript" nonce="'.$m[1].'">',
            $resp->getContent(),
            'El script inline de Ziggy debe llevar el nonce del request'
        );
    }
}
