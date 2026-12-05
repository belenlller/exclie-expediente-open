<?php

namespace Tests\Unit\Seguridad;

use GuzzleHttp\Client;
use GuzzleHttp\Exception\ConnectException;
use PHPUnit\Framework\TestCase;

/**
 * SGSI A.8.31 (separación de entornos): las pruebas no pueden salir a internet
 * aunque un servicio cree su propio cliente HTTP (Guzzle, Google\Client o
 * curl_init) y no pase por Http::fake(). phpunit.xml manda todo libcurl a un
 * proxy cerrado (127.0.0.1:9).
 *
 * El destino es un dominio .invalid (RFC 2606, nunca resuelve): sin el candado
 * el error sería de DNS (errno 6); con el candado es de conexión al proxy
 * (errno 7). Así la prueba no hace tráfico real ni si el candado faltara.
 */
final class SinRedEnPruebasTest extends TestCase
{
    private const DESTINO = 'https://candado-red.invalid/';

    public function test_curl_directo_choca_con_el_proxy_cerrado(): void
    {
        $ch = curl_init(self::DESTINO);
        curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 5]);
        $ok = curl_exec($ch);
        $errno = curl_errno($ch);
        $error = curl_error($ch);

        $this->assertFalse($ok);
        $this->assertSame(CURLE_COULDNT_CONNECT, $errno, "curl no pasó por el proxy cerrado: {$error}");
    }

    public function test_guzzle_propio_choca_con_el_proxy_cerrado(): void
    {
        try {
            (new Client(['connect_timeout' => 5]))->get(self::DESTINO);
            $this->fail('Guzzle salió a la red');
        } catch (ConnectException $e) {
            $this->assertStringContainsString('127.0.0.1', $e->getMessage());
        }
    }

    public function test_lo_local_no_pasa_por_el_proxy(): void
    {
        $this->assertStringContainsString('127.0.0.1', (string) getenv('NO_PROXY'));
        $this->assertStringContainsString('localhost', (string) getenv('no_proxy'));
    }
}
