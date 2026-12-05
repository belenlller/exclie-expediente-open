<?php

namespace Tests\Feature\Security;

use App\Domain\Privacy\Actions\SummarizeHttpErrorsAction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * SGSI A.8.16: el resumen de 403/429/5xx lee la bitácora del nginx frontal,
 * filtra por host y ventana, agrupa por IP y por ruta sin ids ni query string,
 * y avisa sobre el umbral. Sin BD ni red: bitácora sintética en un temporal,
 * IPs de documentación (RFC 5737).
 */
class HttpErrorSummaryCommandTest extends TestCase
{
    private string $file;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.url' => 'https://emr.ejemplo.test']);
        $this->file = sys_get_temp_dir().'/errores-http-'.bin2hex(random_bytes(4)).'.log';
        $this->travelTo(CarbonImmutable::parse('2026-11-27T10:00:00-06:00'));
    }

    protected function tearDown(): void
    {
        @unlink($this->file);
        parent::tearDown();
    }

    private function line(string $time, string $ip, string $request, int $status, string $host = 'emr.ejemplo.test'): string
    {
        return "{$time} {$ip} https {$host} \"{$request}\" {$status} 512 0.031 \"Mozilla/5.0 (prueba)\"\n";
    }

    private function writeSample(): void
    {
        file_put_contents($this->file, implode('', [
            $this->line('2026-11-27T09:00:00-06:00', '203.0.113.7', 'GET /v2/patients/123 HTTP/2.0', 403),
            $this->line('2026-11-27T09:01:00-06:00', '203.0.113.7', 'GET /v2/patients/456 HTTP/2.0', 403),
            $this->line('2026-11-27T09:02:00-06:00', '203.0.113.7', 'POST /login HTTP/2.0', 429),
            $this->line('2026-11-27T09:03:00-06:00', '198.51.100.9', 'POST /login HTTP/2.0', 429),
            $this->line('2026-11-27T09:04:00-06:00', '198.51.100.9', 'GET /v2/patients/789/consultations?q=nombre HTTP/2.0', 500),
            $this->line('2026-11-27T09:05:00-06:00', '198.51.100.9', 'GET /v2/patients/1/consultations HTTP/2.0', 502),
            $this->line('2026-11-27T09:06:00-06:00', '198.51.100.9', 'GET /v2/buscar/Juan%20Perez HTTP/2.0', 500),
            $this->line('2026-11-27T09:07:00-06:00', '198.51.100.9', 'GET /v2/dashboard HTTP/2.0', 200),
            $this->line('2026-11-27T09:08:00-06:00', '198.51.100.9', 'GET /v2/dashboard HTTP/2.0', 404),
            // Otro host del frontal: no cuenta.
            $this->line('2026-11-27T09:09:00-06:00', '192.0.2.1', 'GET / HTTP/1.1', 500, 'otro-sitio.ejemplo.test'),
            // Fuera de la ventana de 24 h: no cuenta.
            $this->line('2026-11-26T08:00:00-06:00', '192.0.2.2', 'GET / HTTP/1.1', 500),
            // Formato anterior al 26-nov (sin hora): ilegible.
            "203.0.113.7 emr.ejemplo.test \"GET / HTTP/1.1\" 500 10 0.01 \"x\"\n",
        ]));
    }

    public function test_agrupa_por_estado_ip_y_ruta_dentro_de_la_ventana_y_el_host(): void
    {
        $this->writeSample();

        $r = (new SummarizeHttpErrorsAction)->execute($this->file, 'emr.ejemplo.test', 24);

        $this->assertSame(9, $r['lineas_del_host']);
        $this->assertSame(1, $r['ilegibles']);
        $this->assertSame(['403' => 2, '429' => 2, '500' => 2, '502' => 1], $r['por_estado']);
        $this->assertSame(3, $r['total_5xx']);
        $this->assertSame(['ip' => '203.0.113.7', 'respuestas' => 3, 'r403' => 2, 'r429' => 1], $r['ips_403_429'][0]);
        $this->assertSame(['ip' => '198.51.100.9', 'respuestas' => 1, 'r403' => 0, 'r429' => 1], $r['ips_403_429'][1]);
        $this->assertSame(
            ['metodo' => 'GET', 'ruta' => '/v2/patients/{id}/consultations', 'respuestas' => 2],
            $r['rutas_5xx'][0]
        );
    }

    public function test_la_ruta_no_lleva_ids_query_string_ni_texto_codificado(): void
    {
        $this->writeSample();

        $json = json_encode((new SummarizeHttpErrorsAction)->execute($this->file, 'emr.ejemplo.test', 24), JSON_UNESCAPED_SLASHES);

        $this->assertStringNotContainsString('789', $json);
        $this->assertStringNotContainsString('nombre', $json);
        $this->assertStringNotContainsString('Juan', $json);
        $this->assertStringContainsString('/v2/buscar/{texto}', $json);
    }

    public function test_con_segmentos_conocidos_un_slug_con_nombre_sale_como_texto(): void
    {
        file_put_contents($this->file, implode('', [
            $this->line('2026-11-27T09:00:00-06:00', '198.51.100.9', 'GET /v2/patients/maria-lopez-ficticia/consultations HTTP/2.0', 500),
            $this->line('2026-11-27T09:01:00-06:00', '198.51.100.9', 'GET /V2/Patients/7/consultations HTTP/2.0', 500),
        ]));

        $r = (new SummarizeHttpErrorsAction)->execute(
            $this->file, 'emr.ejemplo.test', 24, null,
            SummarizeHttpErrorsAction::knownSegmentsFrom(['v2/patients/{patient}/consultations', 'login'])
        );

        $this->assertSame(
            [
                ['metodo' => 'GET', 'ruta' => '/V2/Patients/{id}/consultations', 'respuestas' => 1],
                ['metodo' => 'GET', 'ruta' => '/v2/patients/{texto}/consultations', 'respuestas' => 1],
            ],
            $r['rutas_5xx']
        );
        $this->assertStringNotContainsString('maria', json_encode($r));
    }

    public function test_el_comando_usa_las_rutas_registradas_de_la_app(): void
    {
        file_put_contents($this->file, implode('', [
            $this->line('2026-11-27T09:00:00-06:00', '198.51.100.9', 'POST /login/maria-lopez-ficticia HTTP/2.0', 500),
        ]));

        $code = Artisan::call('exclie:seguridad:errores-http', ['--archivo' => $this->file, '--json' => true]);
        $out = Artisan::output();

        $this->assertSame(0, $code);
        $this->assertStringContainsString('"ruta": "/login/{texto}"', $out);
        $this->assertStringNotContainsString('maria', $out);
    }

    public function test_ventana_mas_amplia_incluye_lo_de_ayer(): void
    {
        $this->writeSample();

        $r = (new SummarizeHttpErrorsAction)->execute($this->file, 'emr.ejemplo.test', 48);

        $this->assertSame(4, $r['total_5xx']);
    }

    public function test_sin_umbral_sale_con_cero(): void
    {
        $this->writeSample();

        $this->artisan('exclie:seguridad:errores-http', ['--archivo' => $this->file])
            ->expectsOutputToContain('403: 2, 429: 2, 5xx: 3')
            ->assertExitCode(0);
    }

    public function test_umbral_de_5xx_avisa_sin_ips_ni_rutas(): void
    {
        $this->writeSample();
        Log::spy();

        $this->artisan('exclie:seguridad:errores-http', ['--archivo' => $this->file, '--umbral-5xx' => 2])
            ->assertExitCode(1);

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $msg, array $ctx) {
            $flat = json_encode($ctx);

            return $msg === 'Errores HTTP sobre el umbral'
                && $ctx['total_5xx'] === 3
                && ! str_contains($flat, '203.0.113')
                && ! str_contains($flat, '/v2/');
        });
    }

    public function test_umbral_por_ip_y_limite_exacto(): void
    {
        $this->writeSample();

        $this->artisan('exclie:seguridad:errores-http', ['--archivo' => $this->file, '--umbral-ip' => 2])
            ->assertExitCode(1);
        $this->artisan('exclie:seguridad:errores-http', ['--archivo' => $this->file, '--umbral-ip' => 3, '--umbral-5xx' => 3])
            ->assertExitCode(0);
    }

    public function test_opciones_invalidas_y_archivo_inexistente(): void
    {
        $this->writeSample();

        $this->artisan('exclie:seguridad:errores-http', ['--archivo' => $this->file, '--horas' => 0])->assertExitCode(2);
        $this->artisan('exclie:seguridad:errores-http', ['--archivo' => $this->file, '--umbral-ip' => 'x'])->assertExitCode(2);
        $this->artisan('exclie:seguridad:errores-http', ['--archivo' => $this->file.'.no'])->assertExitCode(2);
    }
}
