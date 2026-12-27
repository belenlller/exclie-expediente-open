<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Conciliacion;

/**
 * Renglones NETOS de las formas de pago de un cobro. Reglas:
 *  - cada renglón guarda lo recibido y el cambio se descuenta del efectivo;
 *  - un cobro sin renglones es uno solo, con su forma dominante y por el total;
 *  - nada se ajusta para que cuadre: si los renglones no suman el total, la diferencia se enseña.
 *
 * Cobro: array{id: string, total: float, cambio?: float, forma?: string, formas: list<array{forma: string, importe: float}>, …}.
 */
final readonly class DesgloseDeFormas
{
    public function __construct(private Moneda $moneda) {}

    /** @return list<array{forma: string, importe: float}> */
    public function renglones(array $cobro): array
    {
        $conFormas = $cobro['formas'] !== [];
        $renglones = $conFormas
            ? array_map(fn (array $f): array => ['forma' => $f['forma'], 'importe' => $this->moneda->redondear((float) $f['importe'])], $cobro['formas'])
            : [['forma' => $cobro['forma'], 'importe' => $this->moneda->redondear((float) $cobro['total'])]];

        // Solo hay cambio que descontar si los renglones guardan lo recibido.
        $cambio = $conFormas ? $this->moneda->redondear((float) ($cobro['cambio'] ?? 0)) : 0.0;
        foreach ($renglones as $i => $renglon) {
            if ($cambio <= 0) {
                break;
            }
            if ($renglon['forma'] !== FormaDePago::Efectivo->value) {
                continue;
            }
            $quita = min($renglon['importe'], $cambio);
            $renglones[$i]['importe'] = $this->moneda->redondear($renglon['importe'] - $quita);
            $cambio = $this->moneda->redondear($cambio - $quita);
        }

        return $renglones;
    }

    /** Suma de los renglones netos menos el total del cobro (0 = cuadra). */
    public function diferencia(array $cobro): float
    {
        return $this->moneda->redondear(array_sum(array_column($this->renglones($cobro), 'importe')) - (float) $cobro['total']);
    }
}
