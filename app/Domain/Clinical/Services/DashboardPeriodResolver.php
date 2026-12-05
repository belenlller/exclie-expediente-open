<?php

namespace App\Domain\Clinical\Services;

use Carbon\CarbonImmutable;
use InvalidArgumentException;

/**
 * Periodos del tablero de inicio del médico (acordados con el responsable del producto el 28-nov-2026).
 *
 * El periodo crece con la historia del médico: quien acaba de llegar ve una semana y, conforme acumula consultas,
 * quincena, mes, tres, seis y doce meses. La historia se mide desde su primera consulta registrada, no desde que se
 * creó su cuenta: en los médicos importados la cuenta nació el día de la migración y su historial es más viejo.
 *
 * Todas las fechas son hora de pared del establecimiento. `consulted_at` se guarda así, sin zona
 * (el cast de App\Models\Consultation), así que los límites NO se pasan a UTC.
 * Los fines de rango son exclusivos.
 */
final class DashboardPeriodResolver
{
    /** En el orden del selector. */
    public const PERIODS = ['7d', '15d', 'mes', '3m', '6m', '12m'];

    private const LABELS = [
        '7d' => '7 días', '15d' => '15 días', 'mes' => 'Este mes', '3m' => '3 meses', '6m' => '6 meses', '12m' => '12 meses',
    ];

    /** Días de historia desde los que el selector abre cada periodo (antes no hay nada nuevo que ver en él). */
    private const OPENS_AT_DAYS = ['7d' => 0, '15d' => 8, 'mes' => 15, '3m' => 31, '6m' => 91, '12m' => 181];

    /** Periodo sugerido: el primero cuyo tope de días de historia todavía no se alcanza; después, 12 meses. */
    private const SUGGESTED_UNDER_DAYS = ['7d' => 15, '15d' => 30, 'mes' => 90, '3m' => 180, '6m' => 365];

    /** Historia que hace falta para comparar contra el periodo anterior completo, dicha para el médico. */
    private const COMPARISON_NEEDS = [
        '7d' => 'dos semanas', '15d' => 'un mes', 'mes' => 'dos meses', '3m' => 'seis meses', '6m' => 'un año', '12m' => 'dos años',
    ];

    private const MONTHS = ['ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];

    private const MONTHS_LONG = [
        'enero', 'febrero', 'marzo', 'abril', 'mayo', 'junio', 'julio', 'agosto', 'septiembre', 'octubre', 'noviembre', 'diciembre',
    ];

    private const WEEKDAYS = [1 => 'Lun', 2 => 'Mar', 3 => 'Mié', 4 => 'Jue', 5 => 'Vie', 6 => 'Sáb', 7 => 'Dom'];

    private const WEEKDAYS_LONG = [1 => 'lunes', 2 => 'martes', 3 => 'miércoles', 4 => 'jueves', 5 => 'viernes', 6 => 'sábado', 7 => 'domingo'];

    public static function isValid(?string $period): bool
    {
        return $period !== null && in_array($period, self::PERIODS, true);
    }

    /**
     * Días completos entre la primera consulta y hoy. Null si no hay consultas. Una fecha futura (dato mal capturado)
     * cuenta como cero.
     */
    public function historyDays(?CarbonImmutable $firstConsultedAt, CarbonImmutable $now): ?int
    {
        if ($firstConsultedAt === null) {
            return null;
        }

        // Por fecha de calendario y en UTC, para que un cambio de horario (días de 23 o 25 horas) no reste un día.
        $from = CarbonImmutable::createFromFormat('!Y-m-d', $firstConsultedAt->format('Y-m-d'), 'UTC');
        $to = CarbonImmutable::createFromFormat('!Y-m-d', $now->format('Y-m-d'), 'UTC');

        return max(0, (int) round($from->diffInDays($to, false)));
    }

    public function suggested(?int $historyDays): string
    {
        if ($historyDays === null) {
            return '7d';
        }

        foreach (self::SUGGESTED_UNDER_DAYS as $period => $underDays) {
            if ($historyDays < $underDays) {
                return $period;
            }
        }

        return '12m';
    }

    public function isEnabled(string $period, ?int $historyDays): bool
    {
        if ($historyDays === null) {
            return $period === '7d';
        }

        return $historyDays >= self::OPENS_AT_DAYS[$period];
    }

    /** @return list<array{id: string, label: string, enabled: bool}> */
    public function options(?int $historyDays): array
    {
        return array_map(fn (string $p) => [
            'id' => $p,
            'label' => self::LABELS[$p],
            'enabled' => $this->isEnabled($p, $historyDays),
        ], self::PERIODS);
    }

    /** El que pidió el médico si existe y ya está abierto para su historia; si no, el sugerido. */
    public function choose(?string $requested, ?int $historyDays): string
    {
        if (self::isValid($requested) && $this->isEnabled($requested, $historyDays)) {
            return $requested;
        }

        return $this->suggested($historyDays);
    }

    public function comparisonNeeds(string $period): string
    {
        return self::COMPARISON_NEEDS[$period];
    }

    /**
     * Ventana del periodo, su periodo anterior y sus barras. `$now` va en la zona del establecimiento.
     *
     * @return array{
     *     period: string,
     *     start: CarbonImmutable,
     *     end: CarbonImmutable,
     *     previous_start: CarbonImmutable,
     *     previous_end: CarbonImmutable,
     *     buckets: list<array{label: string, title: string, start: CarbonImmutable, end: CarbonImmutable, partial: bool}>
     * }
     */
    public function window(string $period, CarbonImmutable $now): array
    {
        if (! self::isValid($period)) {
            throw new InvalidArgumentException("Periodo desconocido: {$period}");
        }

        $today = $now->startOfDay();
        $end = $today->addDay();

        if ($period === '7d' || $period === '15d') {
            $days = $period === '7d' ? 7 : 15;
            $start = $today->subDays($days - 1);
            $buckets = [];
            for ($i = 0; $i < $days; $i++) {
                $d = $start->addDays($i);
                $buckets[] = [
                    'label' => $period === '7d' ? self::WEEKDAYS[$d->dayOfWeekIso] : (string) $d->day,
                    'title' => $this->longDay($d),
                    'start' => $d,
                    'end' => $d->addDay(),
                    'partial' => false,
                ];
            }

            return [
                'period' => $period,
                'start' => $start,
                'end' => $end,
                'previous_start' => $start->subDays($days),
                'previous_end' => $start,
                'buckets' => $buckets,
            ];
        }

        if ($period === 'mes') {
            // Tramos de siete días desde el día 1 (1–7, 8–14, 15–21, 22–28, 29–fin); el último llega hasta hoy.
            $start = $today->startOfMonth();
            $buckets = [];
            for ($from = $start; $from->lessThan($end); $from = $from->addDays(7)) {
                $to = $from->addDays(7);
                $to = $to->greaterThan($end) ? $end : $to;
                $lastDay = $to->subDay();
                $buckets[] = [
                    'label' => $from->day === $lastDay->day
                        ? $from->day.' '.self::MONTHS[$from->month - 1]
                        : $from->day.'–'.$lastDay->day.' '.self::MONTHS[$from->month - 1],
                    'title' => $this->shortRange($from, $to),
                    'start' => $from,
                    'end' => $to,
                    'partial' => false,
                ];
            }
            $buckets[count($buckets) - 1]['partial'] = true;

            return [
                'period' => $period,
                'start' => $start,
                'end' => $end,
                'previous_start' => $start->subMonthNoOverflow(),
                'previous_end' => $this->previousEnd($today, 1, $start),
                'buckets' => $buckets,
            ];
        }

        // 3, 6 y 12 meses: una barra por mes calendario; el mes en curso llega hasta hoy.
        $months = (int) rtrim($period, 'm');
        $start = $today->startOfMonth()->subMonthsNoOverflow($months - 1);
        $buckets = [];
        for ($i = 0; $i < $months; $i++) {
            $from = $start->addMonthsNoOverflow($i);
            $to = $from->addMonthNoOverflow();
            $to = $to->greaterThan($end) ? $end : $to;
            $buckets[] = [
                'label' => ucfirst(self::MONTHS[$from->month - 1]),
                'title' => self::MONTHS_LONG[$from->month - 1].' de '.$from->year,
                'start' => $from,
                'end' => $to,
                'partial' => $i === $months - 1,
            ];
        }

        return [
            'period' => $period,
            'start' => $start,
            'end' => $end,
            'previous_start' => $start->subMonthsNoOverflow($months),
            'previous_end' => $this->previousEnd($today, $months, $start),
            'buckets' => $buckets,
        ];
    }

    /** «1–28 oct», «1 jun – 28 ago» o «1 dic 2025 – 28 may 2026»; `$end` es exclusivo. */
    public function shortRange(CarbonImmutable $start, CarbonImmutable $end): string
    {
        $last = $end->subDay();
        if ($last->lessThan($start)) {
            $last = $start;
        }

        $sameYear = $start->year === $last->year;
        if ($sameYear && $start->month === $last->month) {
            return $start->day === $last->day
                ? $start->day.' '.self::MONTHS[$start->month - 1]
                : $start->day.'–'.$last->day.' '.self::MONTHS[$start->month - 1];
        }

        $from = $start->day.' '.self::MONTHS[$start->month - 1].($sameYear ? '' : ' '.$start->year);
        $to = $last->day.' '.self::MONTHS[$last->month - 1].($sameYear ? '' : ' '.$last->year);

        return $from.' – '.$to;
    }

    /**
     * Fin del periodo anterior: el mismo tramo transcurrido, N meses antes. Hoy 28 de noviembre con «Este mes» → hasta
     * el 28 de octubre inclusive. Si el mes anterior es más corto (hoy 30 de marzo) se toma completo, sin pasar del
     * inicio del periodo actual.
     */
    private function previousEnd(CarbonImmutable $today, int $months, CarbonImmutable $currentStart): CarbonImmutable
    {
        $end = $today->subMonthsNoOverflow($months)->addDay();

        return $end->greaterThan($currentStart) ? $currentStart : $end;
    }

    /** «Sábado 28 de noviembre», para el encabezado del tablero. */
    public function dayLabel(CarbonImmutable $d): string
    {
        $text = $this->longDay($d);

        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }

    private function longDay(CarbonImmutable $d): string
    {
        return self::WEEKDAYS_LONG[$d->dayOfWeekIso].' '.$d->day.' de '.self::MONTHS_LONG[$d->month - 1];
    }
}
