<?php

namespace App\Domain\Privacy\Services;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * Plazos ARCO en días hábiles: sin sábados, domingos ni descansos obligatorios del art. 74 de la Ley Federal del
 * Trabajo (más los extra de config privacy.arco.extra_holidays). Con business_days=false cuenta días naturales.
 */
final class BusinessDays
{
    public static function add(CarbonInterface $from, int $days): CarbonImmutable
    {
        $date = CarbonImmutable::parse($from->toDateString());
        if (! config('privacy.arco.business_days', true)) {
            return $date->addDays($days);
        }
        $added = 0;
        while ($added < $days) {
            $date = $date->addDay();
            if (self::isBusinessDay($date)) {
                $added++;
            }
        }

        return $date;
    }

    public static function isBusinessDay(CarbonInterface $date): bool
    {
        return ! $date->isWeekend() && ! in_array($date->toDateString(), self::holidays($date->year), true);
    }

    /** @return list<string> */
    public static function holidays(int $year): array
    {
        $nthMonday = fn (int $month, int $n) => CarbonImmutable::create($year, $month, 1)->nthOfMonth($n, CarbonInterface::MONDAY)->toDateString();
        $days = [
            "{$year}-01-01",
            $nthMonday(2, 1),
            $nthMonday(3, 3),
            "{$year}-05-01",
            "{$year}-09-16",
            $nthMonday(11, 3),
            "{$year}-12-25",
        ];
        if ($year >= 2024 && ($year - 2024) % 6 === 0) {
            $days[] = "{$year}-10-01"; // transmisión del Poder Ejecutivo Federal
        }

        return array_merge($days, array_values(array_filter(
            (array) config('privacy.arco.extra_holidays', []),
            fn ($d) => str_starts_with((string) $d, (string) $year)
        )));
    }
}
