<?php

namespace Tests\Unit;

use App\Domain\Clinical\Services\PacsIntegrationService;
use PHPUnit\Framework\TestCase;

class PacsIntegrationServiceTest extends TestCase
{
    /**
     * Enlace ficticio con la forma del visor del proveedor: host de ejemplo, studyId inventado y `ac` = base64 de
     * «user=usuario.ficticio@pacs.example.test&password=Contrasena-Ficticia-2026&extra_validation=valor-ficticio».
     */
    private const ENLACE = 'https://pacs.example.test/v2/mobile_viewer/?studyId=0f1e2d3c-4b5a-4697-8a8b-9c0d1e2f3a4b&tab=images'
        .'&ac=dXNlcj11c3VhcmlvLmZpY3RpY2lvQHBhY3MuZXhhbXBsZS50ZXN0JnBhc3N3b3JkPUNvbnRyYXNlbmEtRmljdGljaWEtMjAyNiZleHRyYV92YWxpZGF0aW9uPXZhbG9yLWZpY3RpY2lv'
        .'&md=1';

    public function test_parse_link_extracts_credentials()
    {
        $service = new PacsIntegrationService;

        $info = $service->parseLink(self::ENLACE);

        $this->assertEquals('0f1e2d3c-4b5a-4697-8a8b-9c0d1e2f3a4b', $info['study_id']);
        $this->assertEquals('https://pacs.example.test', $info['base_url']);
        $this->assertEquals('usuario.ficticio@pacs.example.test', $info['username']);
        $this->assertEquals('Contrasena-Ficticia-2026', $info['password']);
        $this->assertEquals('valor-ficticio', $info['extra_validation']);
    }
}
