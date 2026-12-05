<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services\Scoring;

use InvalidArgumentException;

/**
 * Scorer puro de cuestionarios clínicos (punto de inicio, techo y puntaje bruto). NO toca la base de datos.
 *
 * Calcula SOLO el PUNTAJE BRUTO por subdominio:
 *  - ítems anteriores al punto de inicio cuentan como `basalValue` (configurable, hoy 2);
 *  - techo: `ceilingZeros` ceros consecutivos cierran el subdominio (ítems posteriores = 0);
 *  - escala yes_no admite solo 2 o 0 (rechaza 1);
 *  - conducta problemática queda en un bucket separado y NO entra al adaptativo ni al ABC.
 *
 * Frontera de licencia: no se calcula puntaje de escala/estándar/percentil/edad-equivalente/GSV.
 */
final class QuestionnaireScorer
{
    public const SCALE_STANDARD = 'standard';
    public const SCALE_YES_NO = 'yes_no';
    public const SCALE_PROBLEM = 'problem';

    /** @var array<string, array<int, int>> */
    private const ALLOWED_VALUES = [
        self::SCALE_STANDARD => [0, 1, 2],
        self::SCALE_YES_NO => [0, 2],
        self::SCALE_PROBLEM => [0, 1, 2],
    ];

    /**
     * Puntaje bruto de un subdominio adaptativo.
     *
     * @param  array<int, array{number:int, scale?:string}>  $itemsSpec  ítems del subdominio
     * @param  array<int, int>  $responses  mapa número_de_ítem => valor administrado
     * @return array{raw:int, basal_count:int, basal_points:int, administered_sum:int, administered_count:int, ceiling_item:?int, reached_ceiling:bool}
     */
    public function scoreSubdomain(
        array $itemsSpec,
        int $startItem,
        array $responses,
        int $basalValue = 2,
        int $ceilingZeros = 5,
    ): array {
        usort($itemsSpec, static fn (array $a, array $b): int => $a['number'] <=> $b['number']);

        $basalCount = 0;
        $administeredSum = 0;
        $administeredCount = 0;
        $consecutiveZeros = 0;
        $ceilingItem = null;
        $reachedCeiling = false;

        foreach ($itemsSpec as $item) {
            $number = (int) $item['number'];
            $scale = $item['scale'] ?? self::SCALE_STANDARD;

            // Basal: ítems anteriores al punto de inicio se asumen dominados.
            if ($number < $startItem) {
                $basalCount++;

                continue;
            }

            // Tras el techo, los ítems valen 0 y no suman.
            if ($reachedCeiling) {
                continue;
            }

            // Sin respuesta para un ítem administrable => fin de la administración (sin techo).
            if (! array_key_exists($number, $responses)) {
                break;
            }

            $value = $this->validateValue($responses[$number], $scale, $number);
            $administeredSum += $value;
            $administeredCount++;

            if ($value === 0) {
                $consecutiveZeros++;
                if ($consecutiveZeros >= $ceilingZeros) {
                    $reachedCeiling = true;
                    $ceilingItem = $number;
                }
            } else {
                $consecutiveZeros = 0;
            }
        }

        $basalPoints = $basalCount * $basalValue;

        return [
            'raw' => $basalPoints + $administeredSum,
            'basal_count' => $basalCount,
            'basal_points' => $basalPoints,
            'administered_sum' => $administeredSum,
            'administered_count' => $administeredCount,
            'ceiling_item' => $ceilingItem,
            'reached_ceiling' => $reachedCeiling,
        ];
    }

    /**
     * Resuelve el punto de inicio sugerido para una edad dada.
     * Si dos bandas se traslapan (p.ej. Motora Gruesa en edad 6), gana la última declarada.
     *
     * @param  array<int, array{age_min?:int|float, age_max?:int|float|null, start_item:int}>  $startPoints
     */
    public function resolveStartItem(array $startPoints, float $ageYears): ?int
    {
        $resolved = null;

        foreach ($startPoints as $band) {
            $min = (float) ($band['age_min'] ?? 0);
            $max = $band['age_max'] ?? null;

            if ($ageYears >= $min && ($max === null || $ageYears <= (float) $max)) {
                $resolved = (int) $band['start_item'];
            }
        }

        return $resolved;
    }

    /**
     * Orquesta el puntaje bruto de un instrumento completo.
     * Mantiene la conducta problemática en un bucket separado, fuera del adaptativo y del ABC.
     *
     * @param  array{basal_pre_start_value?:int, ceiling_consecutive_zeros?:int, subdomains:array<int, array{code:string, kind?:string, domain_code?:string, items:array<int, array{number:int, scale?:string}>}>}  $instrumentSpec
     * @param  array<string, int>  $startItemsBySubdomain  code => ítem de inicio
     * @param  array<string, array<int, int>>  $responsesBySubdomain  code => (número => valor)
     * @return array{adaptive_subdomains:array<string,mixed>, adaptive_domains:array<string,int>, problem_behavior:array<string,mixed>, abc:null, license_boundary:string}
     */
    public function scoreInstrument(
        array $instrumentSpec,
        array $startItemsBySubdomain,
        array $responsesBySubdomain,
    ): array {
        $basalValue = (int) ($instrumentSpec['basal_pre_start_value'] ?? 2);
        $ceilingZeros = (int) ($instrumentSpec['ceiling_consecutive_zeros'] ?? 5);

        $adaptive = [];
        $domains = [];
        $problem = [];

        foreach (($instrumentSpec['subdomains'] ?? []) as $sd) {
            $code = (string) $sd['code'];
            $items = $sd['items'] ?? [];
            $responses = $responsesBySubdomain[$code] ?? [];

            if (($sd['kind'] ?? self::SCALE_STANDARD) === 'problem_behavior') {
                // Conducta problemática: bruto simple (sin basal ni techo), semántica invertida.
                // NUNCA entra al adaptativo ni al ABC.
                $sum = 0;
                foreach ($items as $item) {
                    $number = (int) $item['number'];
                    if (array_key_exists($number, $responses)) {
                        $sum += $this->validateValue(
                            $responses[$number],
                            $item['scale'] ?? self::SCALE_PROBLEM,
                            $number,
                        );
                    }
                }
                $problem[$code] = ['raw' => $sum, 'reverse_meaning' => true];

                continue;
            }

            $start = $startItemsBySubdomain[$code] ?? 1;
            $result = $this->scoreSubdomain($items, $start, $responses, $basalValue, $ceilingZeros);
            $adaptive[$code] = $result;

            $domainCode = $sd['domain_code'] ?? null;
            if ($domainCode !== null) {
                $domains[$domainCode] = ($domains[$domainCode] ?? 0) + $result['raw'];
            }
        }

        return [
            'adaptive_subdomains' => $adaptive,
            'adaptive_domains' => $domains,
            'problem_behavior' => $problem,
            // Frontera de licencia: el compuesto requiere tablas normativas del titular del instrumento => NO se calcula.
            'abc' => null,
            'license_boundary' => 'raw_scores_only',
        ];
    }

    /**
     * Valida que el valor sea admisible para la escala del ítem y lo normaliza a int.
     */
    private function validateValue(mixed $value, string $scale, int $number): int
    {
        if (is_bool($value) || ! is_numeric($value) || (int) $value != $value) {
            throw new InvalidArgumentException("Valor no entero para el ítem {$number}.");
        }

        $value = (int) $value;
        $allowed = self::ALLOWED_VALUES[$scale] ?? self::ALLOWED_VALUES[self::SCALE_STANDARD];

        if (! in_array($value, $allowed, true)) {
            throw new InvalidArgumentException(sprintf(
                'Valor %d inválido para el ítem %d con escala "%s" (permitidos: %s).',
                $value,
                $number,
                $scale,
                implode(', ', $allowed),
            ));
        }

        return $value;
    }
}
