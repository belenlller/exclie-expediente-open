<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Cobros;

use App\Domain\Demo\Soluciones\SolucionDeMuestra;

/**
 * Pestaña «se captura una sola vez» y «fin de mes, ensayado antes». `corrida.json` es una corrida real grabada del repositorio de
 * la pieza (`php demo.php`, servicio de facturación simulado): se copia tal cual, salvo el nombre del equipo; no se edita. Aquí solo se recalcula la tabla de
 * decisión con lo que elige el visitante.
 */
final class SolucionCobros implements SolucionDeMuestra
{
    public const IMPORTE_MAXIMO = 9_999_999;

    public function vista(): string
    {
        return 'demo-japon.soluciones.cobros';
    }

    public function reglas(): array
    {
        $opciones = self::corrida()['table']['dimensions'];

        return [
            'cliente' => ['nullable', 'in:'.implode(',', $opciones['client_type'])],
            'momento' => ['nullable', 'in:'.implode(',', $opciones['moment'])],
            'paga' => ['nullable', 'in:'.implode(',', $opciones['payer'])],
            'importe' => ['nullable', 'integer', 'between:1,'.self::IMPORTE_MAXIMO],
        ];
    }

    public function datos(array $entrada, string $idioma): array
    {
        $corrida = self::corrida();
        $tabla = new TablaDeDecision($corrida['table']);
        $elegido = array_replace(['cliente' => 'insurer', 'momento' => 'at_visit', 'paga' => 'both'], array_intersect_key($entrada, ['cliente' => 0, 'momento' => 0, 'paga' => 0]));
        $importe = (int) ($entrada['importe'] ?? $corrida['table']['example']['total']);
        $regla = $tabla->regla($elegido['cliente'], $elegido['momento'], $elegido['paga']);

        return [
            'corrida' => $corrida, 'tabla' => $tabla, 'elegido' => $elegido, 'importe' => $importe,
            'reparto' => $regla === null ? null : TablaDeDecision::reparto($regla['action'], $importe, $corrida['table']['example']['patient_pct']),
        ];
    }

    /** @return array<string, mixed> */
    public static function corrida(): array
    {
        static $corrida = null;

        return $corrida ??= json_decode((string) file_get_contents(__DIR__.'/corrida.json'), true, flags: JSON_THROW_ON_ERROR);
    }
}
