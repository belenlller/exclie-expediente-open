<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\TodosConectados;

/**
 * Which moment of the recording the visitor is looking at. Nothing is worked out here: every combination was run for real by
 * demo/run.ts, and this only chooses one.
 */
final class State
{
    /** What the visitor can choose, and the values allowed. */
    public const OPTIONS = ['nueva' => ['1'], 'apagada' => ['a', 'b', 'c', 'd', 'e'], 'vuelve' => ['1'], 'archivo' => ['mal']];

    /**
     * @param  array<string, mixed>  $run  run/recording.json
     * @param  array<string, mixed>  $query  only values of OPTIONS; anything else counts as not chosen
     * @return array<string, mixed>
     */
    public static function of(array $run, array $query): array
    {
        $chosen = fn (string $name): ?string => in_array((string) (is_scalar($query[$name] ?? null) ? $query[$name] : ''), self::OPTIONS[$name], true) ? (string) $query[$name] : null;
        $off = $chosen('apagada');
        $new = $chosen('nueva') !== null || $off === 'e';           // company E can only be off if it is here
        $day = $run['days'][$new ? 'five' : 'four'][$off ?? 'all'];
        $back = $off !== null && $chosen('vuelve') !== null;
        $photo = $off === null ? $day : $day[$back ? 'back' : 'off'];

        return ['new' => $new, 'off' => $off, 'back' => $back, 'photo' => $photo,
            'moment' => $off === null ? ($new ? 'nueva' : 'todas') : ($back ? 'vuelve' : 'apagada'),
            'query' => array_filter(['nueva' => $new ? '1' : null, 'apagada' => $off, 'vuelve' => $back ? '1' : null]),
            'delivered' => array_sum(array_column($photo['links'], 'delivered')),
            'waiting' => array_sum(array_column($photo['links'], 'waiting')),
            'wrong_file' => $chosen('archivo') !== null];
    }
}
