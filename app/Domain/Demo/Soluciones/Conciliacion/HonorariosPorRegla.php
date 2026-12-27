<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Conciliacion;

/**
 * Honorario del médico y del técnico por la regla más específica. Reglas:
 *  - por separado para cada uno: estudio + dependencia, luego estudio, luego dependencia, luego la general;
 *  - entre dos igual de específicas gana la primera de la lista;
 *  - porcentaje sobre el precio sin impuesto, o monto fijo; sin regla, 0.
 *
 * El importe sale redondeado a la moneda y acompañado de la regla que ganó.
 *
 * Regla: array{id: string, para: 'medico'|'tecnico', servicio: ?string, dependencia: ?string, tipo: 'porcentaje'|'fijo', valor: float}.
 */
final readonly class HonorariosPorRegla
{
    public const PARA = ['medico', 'tecnico'];

    private const NIVELES = ['general', 'dependencia', 'servicio', 'servicio_y_dependencia'];

    /** @param list<array<string, mixed>> $reglas solo las activas */
    public function __construct(private Moneda $moneda, private array $reglas) {}

    /** @return array<string, array{importe: float, regla: ?array<string, mixed>, nivel: ?string}> por cada uno de PARA */
    public function de(string $servicio, string $dependencia, float $precio): array
    {
        $gana = [];
        foreach ($this->reglas as $regla) {
            if (($regla['servicio'] !== null && $regla['servicio'] !== $servicio) || ($regla['dependencia'] !== null && $regla['dependencia'] !== $dependencia)) {
                continue;
            }
            $puntos = ($regla['servicio'] !== null ? 2 : 0) + ($regla['dependencia'] !== null ? 1 : 0);
            if (! isset($gana[$regla['para']]) || $puntos > $gana[$regla['para']][0]) {
                $gana[$regla['para']] = [$puntos, $regla];
            }
        }

        $salida = [];
        foreach (self::PARA as $quien) {
            [$puntos, $regla] = $gana[$quien] ?? [null, null];
            $importe = match ($regla['tipo'] ?? null) {
                null => 0.0,
                'porcentaje' => $precio * $regla['valor'] / 100,
                default => (float) $regla['valor'],
            };
            $salida[$quien] = ['importe' => $this->moneda->redondear($importe), 'regla' => $regla, 'nivel' => $puntos === null ? null : self::NIVELES[$puntos]];
        }

        return $salida;
    }
}
