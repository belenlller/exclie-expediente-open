<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Mudanza;

/** Disco y tiempo para un servidor del tamaño que diga el visitante. Las mismas cuentas que `sheet` en `mudanza/capacity.py`. */
final class HojaDeCapacidad
{
    /**
     * @param  array{seconds_per_image: float, seconds_per_mb: float}  $velocidad  medida en la corrida grabada
     * @param  array{years: int, years_of_history: int, yearly_growth: float, copies: int, free_share: float, hours_per_night: int}  $supuestos
     */
    public function __construct(private readonly array $velocidad, private readonly array $supuestos) {}

    /** @return array{hoy_gb: float, despues_gb: float, comprar_gb: float, horas: float, noches: int} */
    public function calcular(int $imagenes, float $mbPorImagen, float $mbDeBase): array
    {
        $s = $this->supuestos;
        $hoy = ($imagenes * $mbPorImagen + $mbDeBase) / 1000;
        $crecimiento = array_sum(array_map(fn (int $a): float => (1 + $s['yearly_growth']) ** $a, range(1, $s['years'])));
        $despues = $hoy + $hoy / $s['years_of_history'] * $crecimiento;
        $horas = $imagenes * ($this->velocidad['seconds_per_image'] + $mbPorImagen * $this->velocidad['seconds_per_mb']) / 3600;

        return [
            'hoy_gb' => round($hoy, 3), 'despues_gb' => round($despues, 3), 'comprar_gb' => round($despues * $s['copies'] / (1 - $s['free_share']), 3),
            'horas' => round($horas, 3), 'noches' => max(1, (int) ceil($horas / $s['hours_per_night'])),
        ];
    }
}
