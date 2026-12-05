<?php

namespace Tests\Feature\Bitacora;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * Concurrencia real de la bitácora, con procesos aparte contra la misma base de pruebas (al final otro proceso quita lo
 * que dejaron confirmado). Esta prueba no escribe en su propia transacción para no retener nada. Solo MariaDB/MySQL.
 *
 * - 1,000 renglones de 8 procesos a la vez: ninguno se pierde y la cadena queda íntegra (el índice único por cadena y
 *   número impide dos renglones con el mismo número).
 * - M2: una transacción larga que registra (como un comando de datos) no frena a las peticiones que registran ni les
 *   hace perder renglones.
 * - M1: 16 procesos editando consultas de 16 establecimientos; una edición atorada 3 s no frena a los demás. Con
 *   BITACORA_MEDIR=1 imprime la mediana por transacción.
 */
class BitacoraCadenaConcurrenteTest extends TestCase
{
    use RefreshDatabase;

    private array $entorno = [];

    protected function setUp(): void
    {
        parent::setUp();
        $conexion = config('database.default');
        $cfg = config("database.connections.{$conexion}");
        if (! in_array($cfg['driver'] ?? '', ['mysql', 'mariadb'], true)) {
            $this->markTestSkipped('La concurrencia real necesita MariaDB/MySQL.');
        }
        $this->entorno = [
            'APP_ENV' => 'testing', 'DB_CONNECTION' => $conexion, 'DB_HOST' => (string) $cfg['host'], 'DB_PORT' => (string) $cfg['port'],
            'DB_DATABASE' => (string) $cfg['database'], 'DB_USERNAME' => (string) $cfg['username'], 'DB_PASSWORD' => (string) $cfg['password'],
            'CACHE_STORE' => 'array', 'SCOUT_DRIVER' => 'null', 'QUEUE_CONNECTION' => 'sync',
        ];
    }

    protected function tearDown(): void
    {
        if ($this->entorno !== []) {
            $this->proceso(['limpiar'])->run();
        }
        parent::tearDown();
    }

    private function proceso(array $args): Process
    {
        $p = new Process(array_merge([PHP_BINARY, __DIR__.'/Soporte/escritor_concurrente.php'], $args), base_path(), $this->entorno);
        $p->setTimeout(240);

        return $p;
    }

    /** @param list<Process> $procesos @return list<array> */
    private function esperarTodos(array $procesos): array
    {
        $salidas = [];
        foreach ($procesos as $p) {
            $p->wait();
            $this->assertTrue($p->isSuccessful(), $p->getOutput().$p->getErrorOutput());
            $salidas[] = json_decode(trim(last(explode("\n", trim($p->getOutput())))), true);
        }

        return $salidas;
    }

    /** @return array{codigo: int, salida: string, sellados: int, pendientes: int} */
    private function sellarYVerificar(string $tabla): array
    {
        (new Process([PHP_BINARY, 'artisan', 'exclie:bitacora:sellar'], base_path(), $this->entorno))->mustRun();
        $v = new Process([PHP_BINARY, 'artisan', 'exclie:bitacora:verificar', '--tabla='.$tabla], base_path(), $this->entorno);
        $v->setTimeout(120);
        $v->run();
        $salida = $v->getOutput().$v->getErrorOutput();
        preg_match('/renglones sellados: (\d+)/', $salida, $s);
        preg_match('/pendientes de sellar recientes: (\d+)/', $salida, $p);

        return ['codigo' => (int) $v->getExitCode(), 'salida' => $salida, 'sellados' => (int) ($s[1] ?? -1), 'pendientes' => (int) ($p[1] ?? -1)];
    }

    private function salida(): string
    {
        return (string) (microtime(true) + 4);
    }

    public function test_mil_renglones_concurrentes_dejan_la_cadena_integra(): void
    {
        $antes = $this->sellarYVerificar('audit_logs');
        $salida = $this->salida();
        $procesos = [];
        for ($w = 0; $w < 8; $w++) {
            $p = $this->proceso(['escribir', '125', $salida, $w % 2 === 0 ? 'diferido' : 'transaccion', (string) $w]);
            $p->start();
            $procesos[] = $p;
        }
        $this->esperarTodos($procesos);

        $despues = $this->sellarYVerificar('audit_logs');
        $this->assertSame(0, $despues['codigo'], $despues['salida']);
        $this->assertStringContainsString('cadena íntegra', $despues['salida']);
        $this->assertSame(1000, $despues['sellados'] - $antes['sellados'], $despues['salida']);
        $this->assertSame(0, $despues['pendientes'], $despues['salida']);
    }

    public function test_una_transaccion_larga_que_registra_no_frena_ni_hace_perder_renglones_a_las_demas(): void
    {
        $salida = $this->salida();
        $larga = $this->proceso(['larga', '4', $salida, '0']);
        $larga->start();
        $escritores = [];
        $salidaEscritores = (string) ((float) $salida + 0.5);
        for ($w = 0; $w < 4; $w++) {
            $p = $this->proceso(['escribir', '20', $salidaEscritores, 'diferido', (string) $w]);
            $p->start();
            $escritores[] = $p;
        }
        $tiempos = array_column($this->esperarTodos($escritores), 'ms');
        $this->assertTrue($larga->isRunning(), 'La transacción larga todavía no termina cuando los demás ya acabaron.');
        $this->esperarTodos([$larga]);

        $this->assertLessThan(2000, max($tiempos), 'Ningún escritor esperó a la transacción larga: '.json_encode($tiempos));
        $this->assertSame(81, \Illuminate\Support\Facades\DB::table('audit_logs')->where('action', 'prueba.concurrencia')->count(),
            'Ningún renglón se perdió (4 × 20 + 1 de la transacción larga).');
        $v = $this->sellarYVerificar('audit_logs');
        $this->assertSame(0, $v['codigo'], $v['salida']);
        $this->assertSame(0, $v['pendientes'], $v['salida']);
    }

    public function test_dieciseis_establecimientos_editando_a_la_vez_no_se_esperan_entre_si(): void
    {
        $prep = $this->proceso(['preparar', '16']);
        $prep->mustRun();
        $fixtures = json_decode(trim($prep->getOutput()), true);
        $this->assertCount(16, $fixtures);

        $salida = $this->salida();
        $procesos = [];
        foreach ($fixtures as $i => $f) {
            // El primero se atora 3 s con su consulta tomada.
            $p = $this->proceso(['editar', '10', $salida, (string) $f['org'], (string) $f['usuario'], (string) $f['consulta'], $i === 0 ? '3' : '0']);
            $p->start();
            $procesos[] = $p;
        }
        $res = $this->esperarTodos($procesos);

        $atorado = array_shift($res);
        $ms = array_merge(...array_column($res, 'ms'));
        sort($ms);
        $mediana = $ms[intdiv(count($ms), 2)];
        if (getenv('BITACORA_MEDIR')) {
            fwrite(STDERR, sprintf("\n[bitácora] 16 procesos × 10 ediciones: mediana %.1f ms, p90 %.1f ms, máx %.1f ms (el atorado: %.1f ms)\n",
                $mediana, $ms[(int) floor(count($ms) * 0.9)], max($ms), $atorado['ms'][0]));
        }
        $this->assertGreaterThan(2900, $atorado['ms'][0]);
        $this->assertLessThan(1000, max($ms), 'Nadie esperó al establecimiento atorado: '.json_encode($ms));

        foreach (['consultation_versions', 'audit_logs'] as $tabla) {
            $v = $this->sellarYVerificar($tabla);
            $this->assertSame(0, $v['codigo'], $v['salida']);
            $this->assertSame(0, $v['pendientes'], $v['salida']);
        }
        $this->assertSame(160, \Illuminate\Support\Facades\DB::table('consultation_versions')
            ->whereIn('consultation_id', array_column($fixtures, 'consulta'))->whereNotNull('chain_seq')->count());
    }
}
