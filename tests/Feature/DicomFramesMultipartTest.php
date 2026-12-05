<?php

namespace Tests\Feature;

use App\Domain\Clinical\Services\GoogleHealthcareService;
use App\Domain\Clinical\Services\LocalDicomService;
use App\Http\Controllers\Api\DicomWebController;
use Mockery;
use Tests\TestCase;

/**
 * 2026-11-02: con cuadros sin comprimir entregados como application/octet-stream suelto, cornerstone tomaba un
 * fragmento como cuadro completo y el visor quedaba en negro (ultrasonido del caso del video). DICOMweb (PS3.18 §8.7.3.5)
 * pide multipart/related, como Orthanc.
 */
class DicomFramesMultipartTest extends TestCase
{
    public function test_cuadro_sin_comprimir_se_entrega_en_multipart_related_completo(): void
    {
        $file = tempnam(sys_get_temp_dir(), 'dcm');
        file_put_contents($file, 'DICM');
        $pixels = str_repeat("\x10\x20\x30", 1280 * 4);

        $local = Mockery::mock(LocalDicomService::class);
        $local->shouldReceive('getInstanceFilePath')->andReturn($file);
        $local->shouldReceive('extractFramePixelData')->andReturn(['data' => $pixels, 'compressed' => false]);
        $local->shouldReceive('getTransferSyntaxFromFile')->andReturn('1.2.840.10008.1.2.1');

        $controller = new DicomWebController(Mockery::mock(GoogleHealthcareService::class), $local);
        $method = new \ReflectionMethod($controller, 'streamLocalFrames');
        $response = $method->invoke($controller, '1.2.3', '1.2.3.4', '1.2.3.4.5');

        ob_start();
        $response->sendContent();
        $body = (string) ob_get_clean();
        @unlink($file);

        $ct = (string) $response->headers->get('Content-Type');
        $this->assertStringStartsWith('multipart/related', $ct);
        preg_match('/boundary="([^"]+)"/', $ct, $m);
        $this->assertNotEmpty($m[1] ?? null);
        $this->assertStringContainsString('--'.$m[1]."\r\n", $body);
        $this->assertStringContainsString('transfer-syntax=1.2.840.10008.1.2.1', $body);
        $this->assertStringContainsString("\r\n\r\n".$pixels."\r\n--".$m[1].'--', $body, 'el cuadro completo va dentro de una sola parte');
        $this->assertSame((string) strlen($body), $response->headers->get('Content-Length'));
    }
}
