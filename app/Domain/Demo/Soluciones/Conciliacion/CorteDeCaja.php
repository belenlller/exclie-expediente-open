<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Conciliacion;

/**
 * Corte de caja: caja, banco y no cobrado. Reglas tomadas de un sistema de radiología del mismo autor:
 *  - el desglose sale de las formas de pago reales, netas del cambio;
 *  - cobrado = caja + banco, y «cuadra» si pagado = cobrado + no cobrado;
 *  - los cobros cancelados no cuentan en ningún total: van aparte, y su estudio vuelve a pendientes;
 *  - pendientes: estudios sin cobro vigente, sin cancelados ni agendados, a precio de catálogo con impuesto;
 *  - revisar: cobros y cortes que no cuadran, y cortes cerrados cuyos totales cambiaron después del cierre.
 *
 * Cobro: el de ConciliacionPorDependencia más array{cajero: string, fecha: string (Y-m-d)}.
 */
final readonly class CorteDeCaja
{
    /** Totales que se fotografían al cerrar un corte y se comparan después. */
    public const FOTO = ['cobros', 'pagado', 'caja', 'banco', 'no_cobrado'];

    public function __construct(private Moneda $moneda, private DesgloseDeFormas $desglose) {}

    /**
     * @param  list<array<string, mixed>>  $estudios
     * @param  list<array<string, mixed>>  $cobros
     * @param  array<string, array<string, float|int>>  $cierres  «cajero|fecha» => foto() de cuando se cerró
     * @return array<string, mixed>
     */
    public function calcular(array $estudios, array $cobros, array $cierres = []): array
    {
        $vacio = ['cobros' => 0, 'pagado' => 0.0, 'caja' => 0.0, 'banco' => 0.0, 'no_cobrado' => 0.0];
        $totales = $vacio;
        $dias = $formas = $cancelados = $revisar = $conCobro = [];

        foreach ($cobros as $cobro) {
            if ($cobro['cancelado'] ?? false) {
                $cancelados[] = $cobro;

                continue;
            }
            $conCobro += array_flip($cobro['estudios']);
            $suma = ['cobros' => 1, 'pagado' => $this->moneda->redondear((float) $cobro['total'])] + $vacio;
            foreach ($this->desglose->renglones($cobro) as $renglon) {
                $clase = FormaDePago::from($renglon['forma'])->clase();
                $suma[$clase] += $renglon['importe'];
                $formas[$renglon['forma']] ??= ['forma' => $renglon['forma'], 'clase' => $clase, 'cobros' => 0, 'total' => 0.0];
                $formas[$renglon['forma']]['cobros']++;
                $formas[$renglon['forma']]['total'] += $renglon['importe'];
            }
            $dia = $cobro['cajero'].'|'.$cobro['fecha'];
            $dias[$dia] ??= $vacio;
            foreach ($suma as $k => $v) {
                $totales[$k] += $v;
                $dias[$dia][$k] += $v;
            }

            $diferencia = $this->desglose->diferencia($cobro);
            if (Moneda::hayDiferencia($diferencia)) {
                $revisar[] = ['tipo' => 'cobro_no_cuadra', 'referencia' => $cobro['id'], 'diferencia' => $diferencia, 'campos' => []];
            }
        }

        foreach ($dias as $dia => $suma) {
            $revisar = [...$revisar, ...$this->revisarDia((string) $dia, $this->cerrar($suma), $cierres[$dia] ?? null)];
        }

        $totales = $this->cerrar($totales);
        $pendientes = [];
        foreach ($estudios as $e) {
            if (! isset($conCobro[$e['id']]) && ! in_array($e['estado'], ConciliacionPorDependencia::ESTADOS_FUERA, true)) {
                $pendientes[] = ['id' => $e['id'], 'dependencia' => $e['dependencia'], 'total' => $this->moneda->conImpuesto((float) array_sum(array_column($e['servicios'], 'precio')))];
            }
        }
        $totales['pendientes'] = $this->moneda->redondear(array_sum(array_column($pendientes, 'total')));
        $totales['venta'] = $this->moneda->redondear($totales['pagado'] + $totales['pendientes']);
        $totales['cancelados'] = count($cancelados);
        $totales['cancelado'] = $this->moneda->redondear(array_sum(array_column($cancelados, 'total')));

        return ['totales' => $totales, 'formas' => array_values($formas), 'dias' => array_map($this->cerrar(...), $dias),
            'cancelados' => $cancelados, 'pendientes' => $pendientes, 'revisar' => $revisar];
    }

    /** Totales de un corte que se guardan al cerrarlo. */
    public static function foto(array $totales): array
    {
        return array_intersect_key($totales, array_flip(self::FOTO));
    }

    private function revisarDia(string $dia, array $hoy, ?array $cierre): array
    {
        $avisos = [];
        if (! $hoy['cuadra']) {
            $avisos[] = ['tipo' => 'corte_no_cuadra', 'referencia' => $dia, 'diferencia' => $hoy['diferencia'], 'campos' => []];
        }
        $cambiaron = $cierre === null ? [] : array_values(array_filter(self::FOTO, fn (string $k): bool => Moneda::hayDiferencia((float) ($cierre[$k] ?? 0) - (float) $hoy[$k])));
        if ($cambiaron !== []) {
            $avisos[] = ['tipo' => 'corte_cambio', 'referencia' => $dia, 'diferencia' => null, 'campos' => $cambiaron];
        }

        return $avisos;
    }

    private function cerrar(array $suma): array
    {
        foreach (['pagado', 'caja', 'banco', 'no_cobrado'] as $k) {
            $suma[$k] = $this->moneda->redondear($suma[$k]);
        }
        $suma['cobrado'] = $this->moneda->redondear($suma['caja'] + $suma['banco']);
        $suma['diferencia'] = $this->moneda->redondear($suma['pagado'] - ($suma['cobrado'] + $suma['no_cobrado']));
        $suma['cuadra'] = ! Moneda::hayDiferencia($suma['diferencia']);

        return $suma;
    }
}
