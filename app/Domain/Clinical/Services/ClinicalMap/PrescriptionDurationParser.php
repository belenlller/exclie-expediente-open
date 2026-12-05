<?php

declare(strict_types=1);

namespace App\Domain\Clinical\Services\ClinicalMap;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * Lee la duración de un renglón de receta cuando se puede leer con seguridad.
 *
 * `consultation_prescriptions.duration` es texto libre de hasta 100 caracteres, sin número ni unidad aparte. El mapa
 * clínico solo dibuja un tramo cuando el texto completo es una duración simple: «30 días», «2 semanas», «3 meses»,
 * «un mes», «por 7 días», «x 10 d». Todo lo demás («7 a 10 días», «indefinido», «hasta nueva indicación», «30 días y
 * valorar», «1 caja») devuelve null y la receta se dibuja como una marca en la fecha de la consulta. Clase pura.
 */
final class PrescriptionDurationParser
{
    /** Más de dos años no se toma como duración leída: es más probable un error de captura que un dato. */
    public const MAX_DAYS = 730;

    private const WORD_NUMBERS = [
        'un' => 1, 'una' => 1, 'uno' => 1, 'dos' => 2, 'tres' => 3, 'cuatro' => 4, 'cinco' => 5, 'seis' => 6,
        'siete' => 7, 'ocho' => 8, 'nueve' => 9, 'diez' => 10, 'once' => 11, 'doce' => 12, 'catorce' => 14,
        'quince' => 15, 'veinte' => 20, 'treinta' => 30, 'sesenta' => 60, 'noventa' => 90,
    ];

    private const UNITS = [
        'd' => 'day', 'dia' => 'day', 'dias' => 'day',
        'sem' => 'week', 'semana' => 'week', 'semanas' => 'week',
        'mes' => 'month', 'meses' => 'month',
        'ano' => 'year', 'anos' => 'year',
    ];

    private const APPROX_DAYS = ['day' => 1, 'week' => 7, 'month' => 30, 'year' => 365];

    /**
     * @return array{amount: int, unit: 'day'|'week'|'month'|'year', days: int}|null
     */
    public function parse(?string $text): ?array
    {
        $t = Str::of((string) $text)->ascii()->lower()->squish()->toString();
        $t = rtrim($t, ' .');
        if ($t === '') {
            return null;
        }

        $numbers = implode('|', array_keys(self::WORD_NUMBERS));
        $units = implode('|', array_keys(self::UNITS));
        $pattern = '/^(?:(?:por|durante|para)\s+|x\s*)?(\d{1,3}|'.$numbers.')\s*('.$units.')$/';

        if (! preg_match($pattern, $t, $m)) {
            return null;
        }

        $amount = ctype_digit($m[1]) ? (int) $m[1] : self::WORD_NUMBERS[$m[1]];
        $unit = self::UNITS[$m[2]];
        $days = $amount * self::APPROX_DAYS[$unit];

        if ($amount < 1 || $days > self::MAX_DAYS) {
            return null;
        }

        return ['amount' => $amount, 'unit' => $unit, 'days' => $days];
    }

    /**
     * Último día (Y-m-d, inclusivo) del tramo que empieza en $start con la duración leída: «7 días» desde el 1 termina
     * el 7; «1 mes» desde el 3 de marzo termina el 2 de abril.
     */
    public function endDate(string $start, array $duration): string
    {
        $d = CarbonImmutable::createFromFormat('!Y-m-d', $start);

        $end = match ($duration['unit']) {
            'day' => $d->addDays($duration['amount']),
            'week' => $d->addDays($duration['amount'] * 7),
            'month' => $d->addMonthsNoOverflow($duration['amount']),
            'year' => $d->addYearsNoOverflow($duration['amount']),
        };

        return $end->subDay()->format('Y-m-d');
    }
}
