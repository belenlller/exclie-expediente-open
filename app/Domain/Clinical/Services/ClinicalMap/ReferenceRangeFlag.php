<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services\ClinicalMap;

/**
 * «alto», «bajo» o null para un valor numérico contra un rango de referencia escrito como texto.
 *
 * El mapa solo afirma «fuera de rango» si el texto ENTERO es un rango simple e inequívoco: «a-b», «a – b», «a a b»,
 * «< b», «≤ b», «menor a b», «> a», «≥ a», «mayor de a», con una unidad opcional al final («70-100 mg/dL»). Un rango
 * con varios niveles, por sexo o por edad («Óptimo <100, Limítrofe 130-159», «Hombres 13.5-17.5 / Mujeres 12-15.5»,
 * «Adultos 18 a 60 años: 70-100») no se lee y no hay aviso (revisión del 28-nov, N-4).
 *
 * Diferencia conocida con `PatientPanelService::rangeFlag` (no es de este encargo): el panel toma el primer par de
 * números que encuentre, así que en esos rangos compuestos el panel puede marcar y el mapa no. En los rangos simples
 * dan lo mismo (`ReferenceRangeFlagTest`). La unificación se hace al integrar.
 */
final class ReferenceRangeFlag
{
    public function flag(float $value, ?string $range): ?string
    {
        if (! $range) {
            return null;
        }
        $r = trim(str_replace(',', '.', $range));
        // Unidad opcional al final: letras, %, /, µ, ^, puntos y espacios; nada de números ni de otra cifra.
        $unidad = '(?:\s*[a-zA-Zµμ%\/\^\.³²\s]*)?';

        if (preg_match('/^(-?\d+(?:\.\d+)?)\s*(?:-|–|a)\s*(-?\d+(?:\.\d+)?)'.$unidad.'$/u', $r, $m)) {
            [$min, $max] = [(float) $m[1], (float) $m[2]];
            if ($min > $max) {
                return null;
            }

            return $value < $min ? 'bajo' : ($value > $max ? 'alto' : null);
        }
        if (preg_match('/^(?:<|≤|<=|menor (?:a|de))\s*(\d+(?:\.\d+)?)'.$unidad.'$/u', $r, $m)) {
            return $value > (float) $m[1] ? 'alto' : null;
        }
        if (preg_match('/^(?:>|≥|>=|mayor (?:a|de))\s*(\d+(?:\.\d+)?)'.$unidad.'$/u', $r, $m)) {
            return $value < (float) $m[1] ? 'bajo' : null;
        }

        return null;
    }
}
