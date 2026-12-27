<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\Cobros;

/**
 * Tipo de cliente, momento de pago y quién paga definen la regla de cobro. Es la misma tabla y el mismo cálculo del repositorio
 * de la pieza «cobros» (rules/decision-table.json, DecisionTable, Money). Importes en yenes enteros.
 */
final readonly class TablaDeDecision
{
    /** @param array{dimensions: array<string, list<string>>, example: array{total: int, patient_pct: int}, rules: list<array<string, mixed>>} $tabla */
    public function __construct(public array $tabla) {}

    /** @return ?array<string, mixed> null: esa combinación no tiene regla y el mes no se puede cerrar */
    public function regla(string $cliente, string $momento, string $paga): ?array
    {
        foreach ($this->tabla['rules'] as $r) {
            if ([$r['client_type'], $r['moment'], $r['payer']] === [$cliente, $momento, $paga]) {
                return $r;
            }
        }

        return null;
    }

    /** @return array{int, int} [se factura hoy, queda para fin de mes]: siempre suman el total */
    public static function reparto(string $accion, int $total, int $porcentajeDelPaciente): array
    {
        return match ($accion) {
            'patient_now', 'client_now' => [$total, 0],
            'client_monthly' => [0, $total],
            // El yen que sobra va al resto mayor; en empate, al paciente. Con dos partes equivale a redondear la primera.
            'split' => [$hoy = intdiv($total * $porcentajeDelPaciente + 50, 100), $total - $hoy],
        };
    }
}
