<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\DatosUnidos;

/**
 * The cohort question, recalculated by the page: same rules and same answers as analysis/cohort.py (a test compares both on
 * every combination of criteria). It works on rows without identity: days from the first treatment, an age band, no dates.
 */
final class Cohort
{
    public const OPTIONS = [
        'tumour' => ['any', 'lung', 'colon', 'liver', 'stomach', 'breast'],
        'before' => [30, 60, 90],
        'after' => [90, 180, 365],
        'outcome' => ['known', 'any'],
    ];

    public const DEFAULTS = ['tumour' => 'lung', 'before' => 60, 'after' => 180, 'outcome' => 'known'];

    public const FIELDS = ['phone', 'kana', 'sex', 'birth_date', 'stage', 'treatment_date', 'outcome'];

    /** Cases are shown only when at least this many people are confirmed: in a small group, somebody is easier to recognise. */
    public const SAMPLE_FROM = 10;

    private const STEPS = ['tumour', 'treatment', 'ct_before', 'ct_after', 'outcome'];

    /** Whatever is not one of the options is replaced by the default. */
    public static function criteria(array $input): array
    {
        $out = self::DEFAULTS;
        foreach (self::OPTIONS as $name => $allowed) {
            $value = $input[$name] ?? null;
            foreach ($allowed as $a) {
                if (is_scalar($value) && (string) $a === (string) $value) {
                    $out[$name] = $a;
                }
            }
        }

        return $out;
    }

    /** Why these facts do not pass this step, or null if they do. */
    public static function loss(string $step, array $f, array $c): ?string
    {
        $before = array_filter($f['ct'], fn (int $d): bool => $d < 0);
        $after = array_filter($f['ct'], fn (int $d): bool => $d > 0);

        return match ($step) {
            'tumour' => match (true) {
                $f['tumours'] === [] => 'no_tumour',
                $c['tumour'] === 'any' || in_array($c['tumour'], $f['tumours'], true) => null,
                default => 'other_tumour',
            },
            'treatment' => $f['treatment'] === '' ? 'no_treatment' : ($f['dated'] ? null : 'treatment_undated'),
            'ct_before' => $before !== [] ? (max($before) >= -$c['before'] ? null : 'ct_out_of_window') : 'no_ct',
            'ct_after' => $after === [] ? 'no_ct' : (min($after) <= $c['after'] ? null : 'ct_out_of_window'),
            'outcome' => $c['outcome'] === 'any' || $f['outcome'] !== '' ? null : 'no_outcome',
        };
    }

    public static function passes(array $f, array $c): bool
    {
        foreach (self::STEPS as $step) {
            if (self::loss($step, $f, $c) !== null) {
                return false;
            }
        }

        return true;
    }

    /** @param list<array{now: array, later: ?array, open: bool, case: int}> $rows */
    public static function funnel(array $rows, array $c): array
    {
        $left = $rows;
        $steps = $missing = [];
        $asked = 0;
        foreach (self::STEPS as $step) {
            $kept = $lost = [];
            foreach ($left as $r) {
                $why = self::loss($step, $r['now'], $c);
                if ($why === null) {
                    $kept[] = $r;

                    continue;
                }
                // What a reviewer could still recover is told apart from what is really not there.
                $why = $r['later'] !== null && self::loss($step, $r['later'], $c) === null ? 'waiting_review' : $why;
                $lost[$why] = ($lost[$why] ?? 0) + 1;
            }
            ksort($lost);
            $steps[] = ['step' => $step, 'left' => count($kept), 'lost' => $lost];
            $left = $kept;
            if ($step === 'tumour') {
                $asked = count($kept);
                foreach (self::FIELDS as $field) {
                    $missing[$field] = count(array_filter($kept, fn (array $r): bool => in_array($field, $r['now']['missing'], true)));
                }
            }
        }
        // Somebody whose identity is still in doubt may be counted twice: not confirmed.
        $confirmed = array_values(array_filter($left, fn (array $r): bool => ! $r['open']));
        $doubt = count($left) - count($confirmed);
        $steps[] = ['step' => 'identity', 'left' => count($confirmed), 'lost' => $doubt > 0 ? ['waiting_review' => $doubt] : []];

        $waiting = [];
        foreach ($rows as $r) {
            // A review can end either way: «they are two people» leaves the facts of now, «they are one» gives the later ones.
            $now = self::passes($r['now'], $c);
            if (($now && $r['open']) || (! $now && $r['later'] !== null && self::passes($r['later'], $c))) {
                $waiting[$r['case']] = true;
            }
        }

        return [
            'start' => count($rows), 'steps' => $steps, 'confirmed' => count($confirmed), 'waiting' => count($waiting),
            'missing' => ['of' => $asked, 'fields' => $missing],
            // Five cases, or none if the group is small.
            'sample' => count($confirmed) >= self::SAMPLE_FROM ? array_map(fn (array $r): array => array_diff_key($r['now'], ['missing' => 0]), array_slice($confirmed, 0, 5)) : [],
        ];
    }
}
