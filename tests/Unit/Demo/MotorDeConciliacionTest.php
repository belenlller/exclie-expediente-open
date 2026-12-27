<?php

declare(strict_types=1);

namespace Tests\Unit\Demo;

use App\Domain\Demo\Soluciones\Conciliacion\ConciliacionPorDependencia;
use App\Domain\Demo\Soluciones\Conciliacion\CorteDeCaja;
use App\Domain\Demo\Soluciones\Conciliacion\DesgloseDeFormas;
use App\Domain\Demo\Soluciones\Conciliacion\HonorariosPorRegla;
use App\Domain\Demo\Soluciones\Conciliacion\Moneda;
use App\Domain\Demo\Soluciones\Conciliacion\SolucionConciliacion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Motor de conciliación de la demostración, portado del sistema de radiología del mismo autor. Los resultados esperados están
 * escritos a mano a partir de las reglas de la fuente. Sin Laravel ni base de datos. Todo dato es ficticio.
 */
final class MotorDeConciliacionTest extends TestCase
{
    private static function cobro(array $cambios): array
    {
        return $cambios + ['id' => 'N', 'estudios' => ['A'], 'total' => 0, 'cambio' => 0, 'formas' => [], 'forma' => 'efectivo', 'cajero' => 'C', 'fecha' => '2026-12-01'];
    }

    private static function estudio(string $id, array $precios, string $estado = 'terminado', string $dependencia = 'd'): array
    {
        return ['id' => $id, 'dependencia' => $dependencia, 'estado' => $estado, 'servicios' => array_map(fn ($p, $i) => ['servicio' => "s{$i}", 'precio' => $p], $precios, array_keys($precios))];
    }

    private static function conciliar(Moneda $m, array $estudios, array $cobros): array
    {
        return (new ConciliacionPorDependencia($m, new DesgloseDeFormas($m)))->calcular($estudios, $cobros);
    }

    public static function desgloses(): array
    {
        return [
            'el cambio sale del efectivo' => [['total' => 4620, 'cambio' => 380, 'formas' => [['forma' => 'efectivo', 'importe' => 5000]]], [4620.0], 0.0],
            'cambio mayor que el primer efectivo' => [['total' => 250, 'cambio' => 150, 'formas' => [['forma' => 'efectivo', 'importe' => 100], ['forma' => 'efectivo', 'importe' => 300]]], [0.0, 250.0], 0.0],
            'el cambio no sale de la tarjeta: no cuadra' => [['total' => 450, 'cambio' => 50, 'formas' => [['forma' => 'debito', 'importe' => 500]]], [500.0], 50.0],
            'sin renglones: la forma dominante por el total, sin descontar cambio' => [['total' => 100, 'cambio' => 20], [100.0], 0.0],
            'de menos: la diferencia no se esconde' => [['total' => 3960, 'formas' => [['forma' => 'debito', 'importe' => 3690]]], [3690.0], -270.0],
        ];
    }

    #[DataProvider('desgloses')]
    public function test_desglose_neto_del_cambio(array $cobro, array $importes, float $diferencia): void
    {
        $d = new DesgloseDeFormas(new Moneda(10));
        $this->assertSame($importes, array_column($d->renglones(self::cobro($cobro)), 'importe'));
        $this->assertSame($diferencia, $d->diferencia(self::cobro($cobro)));
    }

    public function test_reparto_por_servicio_con_ajuste_en_el_ultimo_renglon_a_dos_decimales(): void
    {
        // Precio 166.67 + 16 % = 193.34: 50.00 en efectivo y 143.34 a la dependencia. Por peso, el tercero daría 28.67; el ajuste da 28.68.
        $r = self::conciliar(new Moneda(16, 2), [self::estudio('A', [100, 33.33, 33.34])], [self::cobro(['total' => 193.34, 'formas' => [
            ['forma' => 'efectivo', 'importe' => 50], ['forma' => 'convenio', 'importe' => 143.34],
        ]])])['estudios'][0];
        $this->assertSame([86.0, 28.66, 28.68], array_column($r['renglones'], 'por_cobrar'));
        $this->assertSame([30.0, 10.0, 10.0], array_column($r['renglones'], 'del_paciente'));
        $this->assertSame([116.0, 38.66, 38.67], array_column($r['renglones'], 'precio'));
        $this->assertSame([143.34, 50.0, 'convenio'], [$r['por_cobrar'], $r['cobrado'], $r['regla']]);
        // Como en la fuente, el precio se redondea por servicio (193.33) y el reparto por estudio (193.34).
        $this->assertSame(-0.01, $r['diferencia']);
    }

    public function test_reglas_por_tipo_de_cobro(): void
    {
        $m = new Moneda(10);
        $casos = [
            'pendiente' => [[], [1100.0, 0.0, 0.0]],
            'convenio' => [[self::cobro(['total' => 1100, 'forma' => 'convenio'])], [1100.0, 0.0, 0.0]],
            'pagado' => [[self::cobro(['total' => 1100, 'forma' => 'transferencia'])], [0.0, 1100.0, 0.0]],
            'concentradora' => [[self::cobro(['total' => 1100, 'forma' => 'convenio', 'concentradora' => true])], [0.0, 0.0, 1100.0]],
        ];
        foreach ($casos as $regla => [$cobros, $esperado]) {
            $e = self::conciliar($m, [self::estudio('A', [1000])], $cobros)['estudios'][0];
            $this->assertSame([$regla, ...$esperado, 0.0], [$e['regla'], $e['por_cobrar'], $e['del_paciente'], $e['de_la_dependencia'], $e['diferencia']], $regla);
        }
        // Cortesía y puntos no los pagó nadie: ni cobrado ni por cobrar. La fuente no lo compara con el precio; aquí se ve en la diferencia.
        foreach (['cortesia', 'puntos'] as $forma) {
            $e = self::conciliar($m, [self::estudio('A', [1000])], [self::cobro(['total' => 1100, 'forma' => $forma])])['estudios'][0];
            $this->assertSame(['pagado', 0.0, 0.0, 1100.0], [$e['regla'], $e['por_cobrar'], $e['cobrado'], $e['diferencia']]);
        }
    }

    public function test_un_cobro_de_varios_estudios_se_reparte_por_precio(): void
    {
        $m = new Moneda(10);
        $cobro = self::cobro(['estudios' => ['A', 'B'], 'total' => 4000, 'forma' => 'transferencia']);
        $r = self::conciliar($m, [self::estudio('A', [3000]), self::estudio('B', [1000])], [$cobro]);
        $this->assertSame([3000.0, 1000.0], array_column($r['estudios'], 'cobrado'));
        $this->assertSame([0.75, 0.25], array_column($r['estudios'], 'parte'));
        // Sin precio, partes iguales. Entre estudios no se pierde un yen: 100 entre tres da 34 + 33 + 33.
        $r = self::conciliar($m, [self::estudio('A', [0]), self::estudio('B', [0])], [$cobro]);
        $this->assertSame([2000.0, 2000.0], array_column($r['estudios'], 'cobrado'));
        $tres = self::cobro(['estudios' => ['A', 'B', 'C'], 'total' => 100, 'forma' => 'efectivo']);
        $r = self::conciliar($m, [self::estudio('A', [500]), self::estudio('B', [500]), self::estudio('C', [500])], [$tres]);
        $this->assertSame([34.0, 33.0, 33.0], array_column($r['estudios'], 'cobrado'));
    }

    public function test_cancelados_y_agendados_no_cuentan(): void
    {
        $m = new Moneda(10);
        $estudios = [self::estudio('A', [1000]), self::estudio('X', [500], 'cancelado'), self::estudio('Y', [500], 'agendado')];
        $cobros = [self::cobro(['total' => 1100, 'cancelado' => true])];
        $r = self::conciliar($m, $estudios, $cobros);
        $this->assertSame([1, 1100.0, 0.0, 'pendiente'], [$r['totales']['estudios'], $r['totales']['por_cobrar'], $r['totales']['cobrado'], $r['estudios'][0]['regla']]);
        $c = (new CorteDeCaja($m, new DesgloseDeFormas($m)))->calcular($estudios, $cobros);
        $this->assertSame([0, 0.0, 1100.0, 1, 1100.0, true], [$c['totales']['cobros'], $c['totales']['pagado'], $c['totales']['pendientes'], $c['totales']['cancelados'], $c['totales']['cancelado'], $c['totales']['cuadra']]);
        $this->assertSame(['A'], array_column($c['pendientes'], 'id'));
    }

    public function test_dos_errores_que_se_compensan_no_pasan_inadvertidos(): void
    {
        $m = new Moneda(10);
        $c = (new CorteDeCaja($m, new DesgloseDeFormas($m)))->calcular([self::estudio('A', [100]), self::estudio('B', [100])], [
            self::cobro(['id' => 'N1', 'total' => 110, 'formas' => [['forma' => 'efectivo', 'importe' => 120]]]),
            self::cobro(['id' => 'N2', 'estudios' => ['B'], 'total' => 110, 'cajero' => 'D', 'formas' => [['forma' => 'debito', 'importe' => 100]]]),
        ]);
        $this->assertTrue($c['totales']['cuadra']);
        $this->assertSame(['cobro_no_cuadra', 'cobro_no_cuadra', 'corte_no_cuadra', 'corte_no_cuadra'], array_column($c['revisar'], 'tipo'));
    }

    public function test_honorario_por_la_regla_mas_especifica(): void
    {
        $regla = fn (string $id, string $para, ?string $s, ?string $d, string $tipo, float $valor): array => ['id' => $id, 'para' => $para, 'servicio' => $s, 'dependencia' => $d, 'tipo' => $tipo, 'valor' => $valor];
        $motor = new HonorariosPorRegla(new Moneda(10), [
            $regla('g', 'medico', null, null, 'porcentaje', 11), $regla('g2', 'medico', null, null, 'porcentaje', 99), $regla('d', 'medico', null, 'D', 'porcentaje', 13),
            $regla('s', 'medico', 'S', null, 'porcentaje', 17), $regla('sd', 'medico', 'S', 'D', 'fijo', 321), $regla('td', 'tecnico', null, 'D', 'porcentaje', 3),
        ]);
        $ver = fn (string $s, string $d): array => [($h = $motor->de($s, $d, 1000))['medico']['regla']['id'], $h['medico']['nivel'], $h['medico']['importe'], $h['tecnico']['importe']];
        $this->assertSame(['sd', 'servicio_y_dependencia', 321.0, 30.0], $ver('S', 'D'));
        $this->assertSame(['s', 'servicio', 170.0, 0.0], $ver('S', 'otra'));
        $this->assertSame(['d', 'dependencia', 130.0, 30.0], $ver('otro', 'D'));
        $this->assertSame(['g', 'general', 110.0, 0.0], $ver('otro', 'otra')); // entre dos generales, la primera
        $this->assertSame(['importe' => 0.0, 'regla' => null, 'nivel' => null], $motor->de('otro', 'otra', 1000)['tecnico']);
    }

    /** Totales del corte [pagado, caja, banco, no cobrado, pendientes, cuadra] y avisos, con tasa 10. */
    public static function escenarios(): array
    {
        return [
            'nada' => [[], [45540.0, 4620.0, 24970.0, 15950.0, 46310.0, true], []],
            'parcial' => [['parcial' => '1'], [45540.0, 8320.0, 12650.0, 24570.0, 46310.0, true], []],
            'cancelado' => [['cancelado' => '1'], [36850.0, 4620.0, 16280.0, 15950.0, 55000.0, true], []],
            'conjunto' => [['conjunto' => '1'], [71390.0, 4620.0, 50820.0, 15950.0, 20460.0, true], []],
            'alterado' => [['alterado' => '1'], [45540.0, 4620.0, 24700.0, 15950.0, 46310.0, false], ['cobro_no_cuadra' => -270.0, 'corte_no_cuadra' => 270.0, 'precio_difiere' => 270.0]],
            'alterado con el importe correcto' => [['alterado' => '1', 'importe_alterado' => '3960'], [45540.0, 4620.0, 24970.0, 15950.0, 46310.0, true], []],
            'cierre' => [['cierre' => '1'], [45540.0, 0.0, 29590.0, 15950.0, 46310.0, true], ['corte_cambio' => null]],
        ];
    }

    #[DataProvider('escenarios')]
    public function test_cada_escenario_recalcula(array $entrada, array $totales, array $avisos): void
    {
        $d = (new SolucionConciliacion)->datos($entrada, 'es');
        $t = $d['corte']['totales'];
        $this->assertSame($totales, [$t['pagado'], $t['caja'], $t['banco'], $t['no_cobrado'], $t['pendientes'], $t['cuadra']]);
        $this->assertSame($avisos, array_column($d['revisar'], 'diferencia', 'tipo'));
        $this->assertSame(91850.0, $d['conciliacion']['totales']['precio']);
        if (isset($entrada['cierre'])) {
            $this->assertSame(['caja', 'banco'], $d['revisar'][0]['campos']);
        }
    }

    public function test_resumen_por_dependencia_y_reparto_del_cobro_parcial(): void
    {
        $ver = fn (array $d): array => array_map(fn (array $f): array => [$f['dependencia'], $f['estudios'], $f['precio'], $f['cobrado'], $f['por_cobrar'], $f['diferencia']], $d['conciliacion']['dependencias']);
        $this->assertSame([
            ['publico', 2, 13310.0, 13310.0, 0.0, 0.0], ['aseguradora_a', 2, 32780.0, 12320.0, 20460.0, 0.0],
            ['empresa_b', 2, 19910.0, 3960.0, 15950.0, 0.0], ['institucion_c', 3, 25850.0, 0.0, 25850.0, 0.0],
        ], $ver((new SolucionConciliacion)->datos([], 'es')));

        $d = (new SolucionConciliacion)->datos(['parcial' => '1', 'conjunto' => '1'], 'es');
        $this->assertSame(['aseguradora_a', 2, 32780.0, 3700.0, 29080.0, 0.0], $ver($d)[1]);
        $this->assertSame(['institucion_c', 3, 25850.0, 25850.0, 0.0, 0.0], $ver($d)[3]);
        $this->assertSame([[5618.0, 2412.0], [3002.0, 1288.0]], array_map(fn ($r) => [$r['por_cobrar'], $r['del_paciente']], $d['conciliacion']['estudios'][2]['renglones']));
        $this->assertSame([3740.0, 7480.0, 14630.0], array_column(array_slice($d['conciliacion']['estudios'], 6), 'de_la_dependencia'));
    }

    public function test_honorarios_de_los_casos(): void
    {
        $h = array_map(fn (array $f): array => [$f['medico']['regla']['id'], $f['medico']['importe'], $f['tecnico']['regla']['id'], $f['tecnico']['importe']], (new SolucionConciliacion)->datos([], 'es')['honorarios']);
        $this->assertSame([
            ['R1', 966.0, 'R5', 252.0], ['R1', 1817.0, 'R5', 474.0], ['R4', 1900.0, 'R5', 438.0], ['R1', 897.0, 'R5', 234.0], ['R3', 5766.0, 'R5', 1116.0],
            ['R2', 3915.0, 'R6', 700.0], ['R2', 972.0, 'R5', 216.0], ['R1', 782.0, 'R7', 238.0], ['R1', 1564.0, 'R7', 476.0], ['R1', 3059.0, 'R6', 700.0],
        ], $h);
    }

    public function test_con_cualquier_tasa_y_tope_los_estudios_cuadran_al_yen(): void
    {
        foreach (range(0, SolucionConciliacion::TASA_MAXIMA) as $tasa) {
            foreach ([0, 1, 3333, SolucionConciliacion::PARCIAL_MAXIMO] as $pago) {
                $d = (new SolucionConciliacion)->datos(['tasa' => $tasa, 'pago_parcial' => $pago, 'parcial' => '1', 'conjunto' => '1', 'cancelado' => '1'], 'es');
                $this->assertSame([], $d['revisar'], "tasa {$tasa}, pago {$pago}");
            }
        }
    }
}
