<?php

namespace Tests\Unit\Logging;

use App\Logging\PhiRedactionProcessor;
use Monolog\Level;
use Monolog\LogRecord;
use PHPUnit\Framework\TestCase;

/**
 * Pruebas 100% en memoria del procesador de redacción de bitácora.
 * No tocan BD, ni bootean la app, ni usan red — construyen LogRecord a mano.
 */
class PhiRedactionProcessorTest extends TestCase
{
    private function record(string $message, array $context = [], array $extra = []): LogRecord
    {
        return new LogRecord(
            datetime: new \DateTimeImmutable('2026-09-04T01:00:00+00:00'),
            channel: 'single',
            level: Level::Error,
            message: $message,
            context: $context,
            extra: $extra,
        );
    }

    private function process(LogRecord $r): LogRecord
    {
        return (new PhiRedactionProcessor())($r);
    }

    public function test_redacta_correo_en_el_mensaje(): void
    {
        $out = $this->process($this->record('No se encontró al usuario juan.perez@gmail.com'));

        $this->assertStringNotContainsString('juan.perez@gmail.com', $out->message);
        $this->assertStringContainsString('[EMAIL_REDACTED]', $out->message);
    }

    public function test_redacta_curp_en_valor_de_contexto(): void
    {
        $out = $this->process($this->record('alta', ['identificador' => 'PEGJ850315HDFRRN08']));

        $this->assertSame('[CURP_REDACTED]', $out->context['identificador']);
    }

    /** Revisión del 28-nov-2026, punto 7: una CURP con X en el sexo (ficticia) también se tapa. */
    public function test_redacta_curp_con_x_en_el_sexo(): void
    {
        $out = $this->process($this->record('alta de XAXX100707XCHXXX04', ['identificador' => 'XAXX100707XCHXXX04']));

        $this->assertSame('[CURP_REDACTED]', $out->context['identificador']);
        $this->assertStringNotContainsString('XAXX100707XCHXXX04', $out->message);
    }

    public function test_redacta_un_borrador_de_curp(): void
    {
        $out = $this->process($this->record('alta', ['a' => 'FIDP900101HDFCMRXX', 'b' => 'FIDP900101HDFCMR00']));

        $this->assertSame('[CURP_REDACTED]', $out->context['a']);
        $this->assertSame('[CURP_REDACTED]', $out->context['b']);
    }

    public function test_redacta_rfc(): void
    {
        $out = $this->process($this->record('factura', ['nota' => 'contribuyente PEGJ850315AB1']));

        $this->assertStringContainsString('[RFC_REDACTED]', $out->context['nota']);
        $this->assertStringNotContainsString('PEGJ850315AB1', $out->context['nota']);
    }

    public function test_redacta_bearer_token_en_mensaje(): void
    {
        $out = $this->process($this->record('header Authorization: Bearer eyJhbGciOiJIUzI1NiJ9.abc.def'));

        $this->assertStringContainsString('Bearer [TOKEN_REDACTED]', $out->message);
        $this->assertStringNotContainsString('eyJhbGciOiJIUzI1NiJ9', $out->message);
    }

    public function test_clave_sensible_se_reemplaza_completa_sin_importar_tipo(): void
    {
        $out = $this->process($this->record('login', [
            'password' => 'SuperSecreta123',
            'api_token' => 'tok_live_9f8a7',
            'authorization_header' => 'Basic xyz',
            'curp' => 'PEGJ850315HDFRRN08',
            'reintentos' => 3,          // clave inocua: se preserva
        ]));

        $this->assertSame('[REDACTED]', $out->context['password']);
        $this->assertSame('[REDACTED]', $out->context['api_token']);
        $this->assertSame('[REDACTED]', $out->context['authorization_header']);
        $this->assertSame('[REDACTED]', $out->context['curp']);
        $this->assertSame(3, $out->context['reintentos']);
    }

    public function test_arreglos_anidados_se_redactan_en_profundidad(): void
    {
        $out = $this->process($this->record('sync', [
            'paciente' => [
                'contacto' => ['email' => 'ana@correo.mx'],
                'secret' => 'abc123',
            ],
        ]));

        // 'email' no es clave sensible, pero su VALOR sí matchea el patrón de correo.
        $this->assertSame('[EMAIL_REDACTED]', $out->context['paciente']['contacto']['email']);
        // 'secret' sí es clave sensible → valor completo redactado.
        $this->assertSame('[REDACTED]', $out->context['paciente']['secret']);
    }

    public function test_datos_inocuos_se_preservan(): void
    {
        $out = $this->process($this->record('Consulta guardada', [
            'consultation_id' => 508459,
            'cie10' => 'J45.0',
            'folio' => 'A-2026-0912',
        ]));

        $this->assertSame('Consulta guardada', $out->message);
        $this->assertSame(508459, $out->context['consultation_id']);
        $this->assertSame('J45.0', $out->context['cie10']);
        $this->assertSame('A-2026-0912', $out->context['folio']);
    }

    public function test_preserva_metadata_del_registro(): void
    {
        $out = $this->process($this->record('x', ['email' => 'z@z.mx']));

        $this->assertSame('single', $out->channel);
        $this->assertSame(Level::Error, $out->level);
        $this->assertEquals(new \DateTimeImmutable('2026-09-04T01:00:00+00:00'), $out->datetime);
    }

    public function test_valores_no_string_no_sensibles_intactos(): void
    {
        $obj = new \stdClass();
        $obj->x = 1;
        $out = $this->process($this->record('m', [
            'flag' => true,
            'monto' => 12.5,
            'objeto' => $obj,
        ]));

        $this->assertTrue($out->context['flag']);
        $this->assertSame(12.5, $out->context['monto']);
        $this->assertSame($obj, $out->context['objeto']);
    }

    public function test_no_lanza_con_anidamiento_profundo(): void
    {
        // 30 niveles de profundidad (supera MAX_DEPTH): no debe reventar, y el
        // corte por profundidad devuelve el subárbol intacto sin error.
        $deep = ['fondo' => 'ana@correo.mx'];
        for ($i = 0; $i < 30; $i++) {
            $deep = ['nivel' => $deep];
        }

        $out = $this->process($this->record('profundo', [
            'email' => 'top@correo.mx',   // depth 0 → sí se redacta
            'anidado' => $deep,           // más allá de MAX_DEPTH → se preserva sin reventar
        ]));

        $this->assertIsArray($out->context);
        $this->assertSame('[EMAIL_REDACTED]', $out->context['email']);
        $this->assertIsArray($out->context['anidado']);
    }

    public function test_cadena_gigante_no_se_escanea_pero_no_rompe(): void
    {
        $huge = str_repeat('a', 60000).' ana@correo.mx';
        $out = $this->process($this->record('big', ['blob' => $huge]));

        // > MAX_SCAN_LENGTH ⇒ se deja intacta (correo no redactado) sin error.
        $this->assertSame($huge, $out->context['blob']);
    }

    // ---- Bolsa 'extra' (la pueblan los processors automáticos, no el call-site) ----

    public function test_redacta_patron_de_valor_en_extra(): void
    {
        // Simula lo que un WebProcessor de Monolog deja en 'extra': una URL de
        // request con PHI en el query string (magic-link con correo del titular).
        $out = $this->process($this->record('request', [], [
            'url' => '/portal/invitacion?email=paciente@correo.mx&token=abc',
        ]));

        $this->assertStringContainsString('[EMAIL_REDACTED]', $out->extra['url']);
        $this->assertStringNotContainsString('paciente@correo.mx', $out->extra['url']);
    }

    public function test_redacta_clave_sensible_en_extra(): void
    {
        $out = $this->process($this->record('auth', [], [
            'authorization' => 'Bearer eyJhbGciOiJIUzI1NiJ9.abc.def',
            'http_method' => 'GET',   // clave inocua de WebProcessor: se preserva
        ]));

        $this->assertSame('[REDACTED]', $out->extra['authorization']);
        $this->assertSame('GET', $out->extra['http_method']);
    }

    public function test_redacta_curp_anidada_en_extra(): void
    {
        $out = $this->process($this->record('web', [], [
            'server' => ['QUERY_STRING' => 'curp=PEGJ850315HDFRRN08'],
        ]));

        $this->assertStringContainsString('[CURP_REDACTED]', $out->extra['server']['QUERY_STRING']);
        $this->assertStringNotContainsString('PEGJ850315HDFRRN08', $out->extra['server']['QUERY_STRING']);
    }

    public function test_extra_inocuo_se_preserva(): void
    {
        $out = $this->process($this->record('ok', [], [
            'memory_usage' => '12 MB',
            'process_id' => 4821,
        ]));

        $this->assertSame('12 MB', $out->extra['memory_usage']);
        $this->assertSame(4821, $out->extra['process_id']);
    }
}
