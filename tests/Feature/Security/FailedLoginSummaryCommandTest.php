<?php

namespace Tests\Feature\Security;

use App\Models\User;
use App\Models\UserLoginLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

/**
 * SGSI A.8.16: exclie:seguridad:accesos-fallidos agrega los fallos de user_login_logs por IP y por cuenta, sin
 * devolver correos, y avisa con código 1 cuando una IP o una cuenta pasa del umbral. Datos ficticios (IPs de
 * documentación, RFC 5737).
 */
class FailedLoginSummaryCommandTest extends TestCase
{
    use RefreshDatabase;

    private function fallo(?int $userId, ?string $email, string $ip, $when = null, string $status = 'failed'): void
    {
        UserLoginLog::create([
            'user_id' => $userId,
            'email_attempted' => $email,
            'status' => $status,
            'ip_address' => $ip,
            'occurred_at' => $when ?? now()->subMinutes(10),
        ]);
    }

    private function escenario(): User
    {
        config(['scout.driver' => 'null']);
        $u = User::factory()->create(['email' => 'medico-ficticio@example.test']);

        // 203.0.113.9 prueba 4 cuentas distintas (3 inexistentes + la real): relleno de credenciales.
        $this->fallo(null, 'no-existe-1@example.test', '203.0.113.9');
        $this->fallo(null, 'no-existe-2@example.test', '203.0.113.9');
        $this->fallo(null, 'NO-EXISTE-2@example.test', '203.0.113.9'); // mismo correo en mayúsculas: misma cuenta
        $this->fallo(null, 'no-existe-3@example.test', '203.0.113.9');
        $this->fallo($u->id, 'medico-ficticio@example.test', '203.0.113.9');
        // La cuenta real también recibe fallos desde otra IP.
        $this->fallo($u->id, 'medico-ficticio@example.test', '198.51.100.7');
        $this->fallo($u->id, 'medico-ficticio@example.test', '198.51.100.7');
        // Fuera de la ventana, y filas que no son fallos: no cuentan.
        $this->fallo($u->id, 'medico-ficticio@example.test', '192.0.2.1', now()->subHours(30));
        $this->fallo($u->id, null, '192.0.2.1', null, 'success');
        $this->fallo($u->id, null, '192.0.2.1', null, 'logout');

        return $u;
    }

    public function test_agrupa_por_ip_y_por_cuenta_en_la_ventana(): void
    {
        $u = $this->escenario();

        Artisan::call('exclie:seguridad:accesos-fallidos', ['--json' => true]);
        $r = json_decode(Artisan::output(), true);

        $this->assertSame(7, $r['total']);
        $this->assertSame(4, $r['cuentas_inexistentes']);
        $this->assertSame(24, $r['horas']);

        $this->assertSame('203.0.113.9', $r['por_ip'][0]['ip']);
        $this->assertSame(5, $r['por_ip'][0]['intentos']);
        $this->assertSame(4, $r['por_ip'][0]['cuentas']);
        $this->assertSame('198.51.100.7', $r['por_ip'][1]['ip']);
        $this->assertSame(2, $r['por_ip'][1]['intentos']);
        $this->assertCount(2, $r['por_ip'], '192.0.2.1 solo tiene filas fuera de la ventana o que no son fallos');

        $this->assertSame([['user_id' => $u->id, 'intentos' => 3, 'ips' => 2, 'ultimo' => $r['por_cuenta'][0]['ultimo']]], $r['por_cuenta']);
    }

    public function test_la_ventana_de_horas_se_puede_ampliar(): void
    {
        $this->escenario();

        Artisan::call('exclie:seguridad:accesos-fallidos', ['--json' => true, '--horas' => 48]);
        $r = json_decode(Artisan::output(), true);

        $this->assertSame(8, $r['total']);
        $this->assertContains('192.0.2.1', array_column($r['por_ip'], 'ip'));
    }

    public function test_los_correos_tecleados_no_salen_ni_en_tabla_ni_en_json(): void
    {
        $this->escenario();

        Artisan::call('exclie:seguridad:accesos-fallidos');
        $tabla = Artisan::output();
        Artisan::call('exclie:seguridad:accesos-fallidos', ['--json' => true]);
        $json = Artisan::output();

        foreach ([$tabla, $json] as $salida) {
            $this->assertStringNotContainsString('@example.test', $salida);
            $this->assertStringNotContainsStringIgnoringCase('no-existe', $salida);
        }
        $this->assertStringContainsString('203.0.113.9', $tabla);
    }

    public function test_umbral_por_ip_avisa_sin_ips_ni_correos_y_sale_con_1(): void
    {
        $this->escenario();
        Log::spy();

        $this->assertSame(1, Artisan::call('exclie:seguridad:accesos-fallidos', ['--umbral-ip' => 4]));

        Log::shouldHaveReceived('warning')->once()->withArgs(function (string $msg, array $ctx) {
            $plano = json_encode($ctx);

            return $msg === 'Accesos fallidos sobre el umbral'
                && $ctx['ips_sobre_umbral'] === 1 && $ctx['cuentas_sobre_umbral'] === 0 && $ctx['total'] === 7
                && ! str_contains($plano, '203.0.113.9') && ! str_contains($plano, '@');
        });
    }

    public function test_umbral_en_el_limite_exacto_no_avisa(): void
    {
        $this->escenario();
        Log::spy();

        $this->assertSame(0, Artisan::call('exclie:seguridad:accesos-fallidos', ['--umbral-ip' => 5, '--umbral-cuenta' => 3]));
        Log::shouldNotHaveReceived('warning');
    }

    public function test_umbral_por_cuenta_detecta_ataque_repartido(): void
    {
        $this->escenario();
        Log::spy();

        $this->assertSame(1, Artisan::call('exclie:seguridad:accesos-fallidos', ['--umbral-cuenta' => 2]));
        Log::shouldHaveReceived('warning')->once()->withArgs(
            fn (string $msg, array $ctx) => $ctx['cuentas_sobre_umbral'] === 1 && $ctx['ips_sobre_umbral'] === 0
        );
    }

    public function test_opciones_invalidas_salen_con_2(): void
    {
        $this->assertSame(2, Artisan::call('exclie:seguridad:accesos-fallidos', ['--horas' => 0]));
        $this->assertSame(2, Artisan::call('exclie:seguridad:accesos-fallidos', ['--umbral-ip' => 'x']));
        $this->assertSame(2, Artisan::call('exclie:seguridad:accesos-fallidos', ['--umbral-cuenta' => '-1']));
    }
}
