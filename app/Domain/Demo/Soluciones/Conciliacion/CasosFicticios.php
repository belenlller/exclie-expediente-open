<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Conciliacion;

/**
 * Un día inventado de estudios y cobros, y los cambios que elige el visitante. Dependencias, precios, porcentajes y folios son
 * ficticios. Los precios van en centenas para que cualquier tasa entera dé yenes exactos.
 */
final readonly class CasosFicticios
{
    public const ESCENARIOS = ['parcial', 'cancelado', 'conjunto', 'alterado', 'cierre'];

    public const DEPENDENCIAS = ['publico', 'aseguradora_a', 'empresa_b', 'institucion_c'];

    public const CORTE = 'C-01|2026-12-01';

    /** Honorarios de ejemplo. El orden cuenta: entre dos reglas igual de específicas gana la primera. */
    public const REGLAS = [
        ['id' => 'R1', 'para' => 'medico', 'servicio' => null, 'dependencia' => null, 'tipo' => 'porcentaje', 'valor' => 23],
        ['id' => 'R2', 'para' => 'medico', 'servicio' => null, 'dependencia' => 'empresa_b', 'tipo' => 'porcentaje', 'valor' => 27],
        ['id' => 'R3', 'para' => 'medico', 'servicio' => 'rm_rodilla', 'dependencia' => null, 'tipo' => 'porcentaje', 'valor' => 31],
        ['id' => 'R4', 'para' => 'medico', 'servicio' => 'us_abdomen', 'dependencia' => 'aseguradora_a', 'tipo' => 'fijo', 'valor' => 1900],
        ['id' => 'R5', 'para' => 'tecnico', 'servicio' => null, 'dependencia' => null, 'tipo' => 'porcentaje', 'valor' => 6],
        ['id' => 'R6', 'para' => 'tecnico', 'servicio' => 'tc_torax', 'dependencia' => null, 'tipo' => 'fijo', 'valor' => 700],
        ['id' => 'R7', 'para' => 'tecnico', 'servicio' => null, 'dependencia' => 'institucion_c', 'tipo' => 'porcentaje', 'valor' => 7],
    ];

    /**
     * @param  list<string>  $escenarios  de ESCENARIOS
     * @param  int  $pagoParcial  lo que el paciente paga en caja en el escenario «parcial»; el resto queda a la dependencia
     * @param  int  $importeAlterado  lo que quedó capturado en la forma de pago en el escenario «alterado»
     */
    public function __construct(private Moneda $moneda, private array $escenarios, private int $pagoParcial, private int $importeAlterado) {}

    /** @return list<array<string, mixed>> */
    public function estudios(): array
    {
        $e = fn (string $id, string $dependencia, array $precios): array => [
            'id' => $id, 'paciente' => 'P-'.substr($id, -2), 'dependencia' => $dependencia, 'estado' => 'terminado',
            'servicios' => array_map(fn (string $s, int $p): array => ['servicio' => $s, 'precio' => $p], array_keys($precios), $precios),
        ];

        return [
            $e('E-01', 'publico', ['rx_torax' => 4200]),
            $e('E-02', 'publico', ['us_abdomen' => 7900]),
            $e('E-03', 'aseguradora_a', ['us_abdomen' => 7300, 'rx_torax' => 3900]),
            $e('E-04', 'aseguradora_a', ['rm_rodilla' => 18600]),
            $e('E-05', 'empresa_b', ['tc_torax' => 14500]),
            $e('E-06', 'empresa_b', ['rx_torax' => 3600]),
            $e('E-07', 'institucion_c', ['rx_torax' => 3400]),
            $e('E-08', 'institucion_c', ['us_abdomen' => 6800]),
            $e('E-09', 'institucion_c', ['tc_torax' => 13300]),
        ];
    }

    /** Cobros como están ahora, con todo lo que eligió el visitante. */
    public function cobros(): array
    {
        $cobros = $this->alCerrar();
        if ($this->tiene('cierre')) {
            // Después de cerrar, alguien cambia la forma de pago del primer cobro: de efectivo a tarjeta.
            $cobros[0] = ['cambio' => 0, 'formas' => [['forma' => 'credito', 'importe' => $cobros[0]['total']]]] + $cobros[0];
        }

        return $cobros;
    }

    /** Cobros en el momento del cierre: todo menos el cambio posterior. */
    public function alCerrar(): array
    {
        $total = fn (int ...$precios): float => $this->moneda->conImpuesto((float) array_sum($precios));
        $cobro = fn (string $id, array $estudios, float $importe, array $formas, array $mas = []): array => $mas + [
            'id' => $id, 'estudios' => $estudios, 'total' => $importe, 'cambio' => 0, 'formas' => $formas, 'cajero' => 'C-01', 'fecha' => '2026-12-01',
            'cancelado' => false, 'concentradora' => false,
        ];
        $una = fn (string $forma, float $importe): array => [['forma' => $forma, 'importe' => $importe]];

        $t1 = $total(4200);
        $t2 = $total(7900);
        $t3 = $total(7300, 3900);
        $t5 = $total(14500);
        $t6 = $total(3600);
        $cobros = [
            $cobro('N-01', ['E-01'], $t1, $una('efectivo', 6000), ['cambio' => 6000 - $t1]),
            $cobro('N-02', ['E-02'], $t2, $una('debito', $t2), ['cancelado' => $this->tiene('cancelado')]),
            $cobro('N-03', ['E-03'], $t3, $this->tiene('parcial')
                ? [['forma' => 'efectivo', 'importe' => $this->pagoParcial], ['forma' => 'convenio', 'importe' => $t3 - $this->pagoParcial]]
                : $una('credito', $t3)),
            $cobro('N-05', ['E-05'], $t5, $una('convenio', $t5)),
            $cobro('N-06', ['E-06'], $t6, $una('debito', $this->tiene('alterado') ? $this->importeAlterado : $t6)),
        ];
        if ($this->tiene('conjunto')) {
            $t7 = $total(3400, 6800, 13300);
            $cobros[] = $cobro('N-07', ['E-07', 'E-08', 'E-09'], $t7, $una('transferencia', $t7), ['concentradora' => true]);
        }

        return $cobros;
    }

    private function tiene(string $escenario): bool
    {
        return in_array($escenario, $this->escenarios, true);
    }
}
