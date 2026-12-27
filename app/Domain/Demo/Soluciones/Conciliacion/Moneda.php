<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Conciliacion;

/**
 * Redondeo e impuesto de la demostración. En la fuente (sistema de radiología del mismo autor) son constantes: 2 decimales y
 * una tasa fija. Aquí son datos, porque el yen no lleva decimales y la tasa es solo un ejemplo, no una regla de Japón.
 */
final readonly class Moneda
{
    /** Diferencia desde la que algo «no cuadra» (la misma de la fuente). Sin decimales equivale a 1 yen. */
    public const TOLERANCIA = 0.01;

    public function __construct(public int $tasa, public int $decimales = 0)
    {
        if ($tasa < 0 || $tasa > 100 || $decimales < 0 || $decimales > 2) {
            throw new \InvalidArgumentException('Tasa o decimales fuera de rango.');
        }
    }

    public function redondear(float $importe): float
    {
        return round($importe, $this->decimales) + 0.0;
    }

    public function conImpuesto(float $precio): float
    {
        return $this->redondear($precio * (100 + $this->tasa) / 100);
    }

    public static function hayDiferencia(float $importe): bool
    {
        return abs($importe) >= self::TOLERANCIA;
    }
}
