<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Conciliacion;

/**
 * Por cobrar contra cobrado, por dependencia. Reparto de los cobros vigentes de un estudio (los cancelados no cuentan):
 *  - sin cobro: todo el precio con impuesto queda por cobrar;
 *  - cobro de una factura concentradora: todo el cobro ya se le cobró a la dependencia;
 *  - cobro en caja: lo pagado como «convenio» queda por cobrar; efectivo, tarjeta y transferencia los pagó el
 *    paciente; cortesía y puntos, nadie.
 * Un cobro de varios estudios se reparte por su precio de catálogo (o en partes iguales si no tienen precio); dentro del
 * estudio, por servicio, con el ajuste de redondeo en el último renglón.
 *
 * Las partes siempre suman el cobro (100 entre tres no da 99): lo que sobra va, de una unidad en una, a los mayores restos. La
 * `diferencia` es precio menos cobrado menos por cobrar.
 *
 * Estudio: array{id: string, dependencia: string, estado: string, servicios: list<array{servicio: string, precio: float}>, …}.
 * Cobro: el de DesgloseDeFormas más array{estudios: list<string>, concentradora?: bool, cancelado?: bool}.
 */
final readonly class ConciliacionPorDependencia
{
    /** Estados de estudio que no se cobran. */
    public const ESTADOS_FUERA = ['cancelado', 'agendado'];

    private const SUMAS = ['subtotal', 'impuesto', 'precio', 'por_cobrar', 'sin_cobro', 'convenio', 'del_paciente', 'de_la_dependencia', 'cobrado'];

    public function __construct(private Moneda $moneda, private DesgloseDeFormas $desglose) {}

    /**
     * @param  list<array<string, mixed>>  $estudios
     * @param  list<array<string, mixed>>  $cobros
     * @return array{estudios: list<array<string, mixed>>, dependencias: list<array<string, mixed>>, totales: array<string, float|int>}
     */
    public function calcular(array $estudios, array $cobros): array
    {
        $catalogo = [];
        foreach ($estudios as $e) {
            $catalogo[$e['id']] = (float) array_sum(array_column($e['servicios'], 'precio'));
        }

        $filas = [];
        $dependencias = [];
        foreach ($estudios as $e) {
            if (in_array($e['estado'], self::ESTADOS_FUERA, true)) {
                continue;
            }
            $vigentes = array_values(array_filter($cobros, fn (array $c): bool => ! ($c['cancelado'] ?? false) && in_array($e['id'], $c['estudios'], true)));
            $fila = $this->estudio($e, $vigentes, $catalogo);
            $filas[] = $fila;

            $suma = &$dependencias[$e['dependencia']];
            $suma ??= ['dependencia' => $e['dependencia'], 'estudios' => 0, 'servicios' => 0] + array_fill_keys(self::SUMAS, 0.0);
            $suma['estudios']++;
            $suma['servicios'] += count($fila['renglones']);
            foreach (self::SUMAS as $k) {
                $suma[$k] += $fila[$k];
            }
            unset($suma);
        }

        $totales = ['estudios' => count($filas), 'servicios' => array_sum(array_column($dependencias, 'servicios'))];
        foreach (self::SUMAS as $k) {
            $totales[$k] = array_sum(array_column($dependencias, $k));
        }

        return ['estudios' => $filas, 'dependencias' => array_map($this->cerrar(...), array_values($dependencias)), 'totales' => $this->cerrar($totales)];
    }

    private function estudio(array $estudio, array $cobros, array $catalogo): array
    {
        $deCatalogo = $catalogo[$estudio['id']];
        $partes = $this->partes($estudio['id'], $cobros, $catalogo);
        $dado = ['por_cobrar' => 0.0, 'del_paciente' => 0.0, 'de_la_dependencia' => 0.0];
        $ultimo = count($estudio['servicios']) - 1;

        $renglones = [];
        foreach ($estudio['servicios'] as $i => $s) {
            $peso = $deCatalogo > 0 ? $s['precio'] / $deCatalogo : 1 / count($estudio['servicios']);
            $renglon = ['servicio' => $s['servicio'], 'subtotal' => (float) $s['precio'], 'precio' => $this->moneda->conImpuesto((float) $s['precio'])];
            $renglon['impuesto'] = $this->moneda->redondear($renglon['precio'] - $renglon['subtotal']);
            foreach (array_keys($dado) as $k) {
                $renglon[$k] = $this->moneda->redondear($i === $ultimo ? $partes[$k] - $dado[$k] : $partes[$k] * $peso);
                $dado[$k] += $renglon[$k];
            }
            $renglon['cobrado'] = $this->moneda->redondear($renglon['del_paciente'] + $renglon['de_la_dependencia']);
            $renglones[] = $renglon;
        }

        $fila = ['id' => $estudio['id'], 'dependencia' => $estudio['dependencia'], 'paciente' => $estudio['paciente'] ?? null, 'regla' => $partes['regla'],
            'cobros' => array_column($cobros, 'id'), 'parte' => $partes['parte'], 'renglones' => $renglones];
        foreach (['subtotal', 'impuesto', 'precio', 'por_cobrar', 'del_paciente', 'de_la_dependencia', 'cobrado'] as $k) {
            $fila[$k] = array_sum(array_column($renglones, $k));
        }
        $fila['sin_cobro'] = $partes['regla'] === 'pendiente' ? $fila['por_cobrar'] : 0.0;
        $fila['convenio'] = $partes['regla'] === 'convenio' ? $fila['por_cobrar'] : 0.0;

        return $this->cerrar($fila);
    }

    /**
     * Reparto con impuesto de un estudio según sus cobros vigentes.
     *
     * @return array{por_cobrar: float, del_paciente: float, de_la_dependencia: float, regla: string, parte: float|null}
     */
    private function partes(string $id, array $cobros, array $catalogo): array
    {
        if ($cobros === []) {
            return ['por_cobrar' => $this->moneda->conImpuesto($catalogo[$id]), 'del_paciente' => 0.0, 'de_la_dependencia' => 0.0, 'regla' => 'pendiente', 'parte' => null];
        }

        $convenio = $paciente = $dependencia = 0.0;
        $concentradora = false;
        $parte = null;
        foreach ($cobros as $cobro) {
            $factor = $this->factor($cobro, $id, $catalogo);
            $parte = count($cobro['estudios']) > 1 ? $factor : $parte;
            if ($cobro['concentradora'] ?? false) {
                $concentradora = true;
                $dependencia += $this->porcion((float) $cobro['total'], $cobro, $id, $catalogo);

                continue;
            }
            foreach ($this->desglose->renglones($cobro) as $renglon) {
                $forma = FormaDePago::from($renglon['forma']);
                if ($forma === FormaDePago::Convenio) {
                    $convenio += $this->porcion($renglon['importe'], $cobro, $id, $catalogo);
                } elseif ($forma->clase() !== 'no_cobrado') {
                    $paciente += $this->porcion($renglon['importe'], $cobro, $id, $catalogo);
                }
            }
        }

        return [
            'por_cobrar' => $this->moneda->redondear($convenio),
            'del_paciente' => $this->moneda->redondear($paciente),
            'de_la_dependencia' => $this->moneda->redondear($dependencia),
            'regla' => $concentradora ? 'concentradora' : ($convenio > 0.004 ? 'convenio' : 'pagado'),
            'parte' => $parte,
        ];
    }

    /** Lo que le toca a un estudio de un importe del cobro. Las porciones de todos sus estudios suman exactamente el importe. */
    private function porcion(float $importe, array $cobro, string $id, array $catalogo): float
    {
        $unidades = 10 ** $this->moneda->decimales;
        $total = (int) round($importe * $unidades);
        $partes = $restos = [];
        foreach ($cobro['estudios'] as $estudio) {
            $exacta = $total * $this->factor($cobro, $estudio, $catalogo);
            $partes[$estudio] = (int) floor($exacta + 1e-9);
            $restos[$estudio] = $exacta - $partes[$estudio];
        }
        arsort($restos);
        foreach (array_slice(array_keys($restos), 0, max(0, $total - array_sum($partes))) as $estudio) {
            $partes[$estudio]++;
        }

        return $partes[$id] / $unidades;
    }

    /** Parte de un cobro que le toca a un estudio: por precio de catálogo, o partes iguales si nada tiene precio. */
    private function factor(array $cobro, string $id, array $catalogo): float
    {
        $cuantos = count($cobro['estudios']);
        if ($cuantos <= 1) {
            return 1.0;
        }
        $suma = array_sum(array_intersect_key($catalogo, array_flip($cobro['estudios'])));

        return $suma > 0 ? ($catalogo[$id] ?? 0) / $suma : 1 / $cuantos;
    }

    private function cerrar(array $fila): array
    {
        foreach (self::SUMAS as $k) {
            $fila[$k] = $this->moneda->redondear((float) $fila[$k]);
        }
        $fila['diferencia'] = $this->moneda->redondear($fila['precio'] - $fila['cobrado'] - $fila['por_cobrar']);

        return $fila;
    }
}
