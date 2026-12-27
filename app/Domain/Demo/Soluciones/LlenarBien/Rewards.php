<?php

declare(strict_types=1);

namespace App\Domain\Demo\Soluciones\LlenarBien;

/**
 * The incentive proposal, as arithmetic on four invented people. It has not been tried with anybody. Every rule can be taken away, one
 * at a time, to see what it is there for. Points are only points: no money, and nothing here is worked out from real staff.
 */
final class Rewards
{
    /** Records a second person reviews for each participant, drawn at random. The same number for all, so filling more does not help. */
    public const REVIEWED = 20;

    /** Own mistakes that one of the four reports before the review. */
    public const REPORTED = 3;

    public const RULES = ['checked', 'voluntary', 'no_penalty', 'team', 'own_errors'];

    /** Limits of the two numbers the visitor can change, both about the person in a hurry. */
    public const FILLED = [20, 400];

    /** @return array<string, array{filled: int, right: int, reported: int, joined: bool}> `reported`: own errors, told before the review */
    private static function people(int $filled, int $right): array
    {
        return [
            'hurry' => ['filled' => $filled, 'right' => $right, 'reported' => 0, 'joined' => true],
            'careful' => ['filled' => 90, 'right' => 19, 'reported' => 0, 'joined' => true],
            'reports' => ['filled' => 88, 'right' => 16, 'reported' => self::REPORTED, 'joined' => true],
            'not_joined' => ['filled' => 85, 'right' => 18, 'reported' => 0, 'joined' => false],
        ];
    }

    /**
     * @param  string|null  $without  the rule taken away; null: all five in force
     * @return array{people: array<string, array{filled: int, points: int|null}>, team: array{points: int, reviewed: int}, first: string, by_quantity: string}
     */
    public static function month(int $filled = 140, int $right = 8, ?string $without = null): array
    {
        $people = self::people($filled, max(0, min(self::REVIEWED, $right)));
        $points = [];
        foreach ($people as $who => $p) {
            $wrong = self::REVIEWED - $p['right'] - $p['reported'];
            $points[$who] = match (true) {
                ! $p['joined'] && $without !== 'voluntary' => null,
                $without === 'checked' => $p['filled'],
                default => $p['right'] + ($without === 'own_errors' ? 0 : $p['reported']) - ($without === 'no_penalty' ? $wrong : 0),
            };
        }
        $counted = array_filter($points, is_int(...));
        $quantity = array_map(fn (array $p): int => $p['filled'], $people);

        return [
            'people' => array_map(fn (string $who): array => ['filled' => $quantity[$who], 'points' => $points[$who]], array_combine(array_keys($people), array_keys($people))),
            'team' => ['points' => array_sum($counted), 'reviewed' => self::REVIEWED * count($counted)],
            'first' => (string) array_search(max($counted), $counted, true),
            'by_quantity' => (string) array_search(max($quantity), $quantity, true),
        ];
    }
}
