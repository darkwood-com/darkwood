<?php

declare(strict_types=1);

namespace App\Commerce;

use LogicException;

final class BoosterCatalog
{
    public const string VERSION = 's0.2';
    public const int SIZE = 5;
    public const array WEIGHTS = [550, 250, 140, 40, 15, 5];
    private const array PRICES = ['Découverte' => [1, 30], 'Aventure' => [2, 56], 'Bestiaire' => [5, 130], 'Épique' => [10, 230], 'Prestige' => [20, 400]];

    public static function weights(array $pool, bool $guaranteed): array
    {
        $weights = array_intersect_key(self::WEIGHTS, $pool);

        return $guaranteed ? (array_diff_key($weights, [0, 1]) ?: $weights) : $weights;
    }

    public static function odds(array $pool = self::WEIGHTS): array
    {
        $standard = self::weights($pool, false);
        $guaranteed = self::weights($pool, true);
        $odds = [];
        foreach (array_keys(self::WEIGHTS) as $tier) {
            $odds[] = [100 * ($standard[$tier] ?? 0) / max(1, array_sum($standard)), 100 * ($guaranteed[$tier] ?? 0) / max(1, array_sum($guaranteed))];
        }

        return $odds;
    }

    public static function offers(): array
    {
        $offers = [];
        $previous = 0;
        $best = PHP_INT_MAX;
        foreach (self::PRICES as $name => [$count,$price]) {
            // Strictly cheaper per pack also beats every weighted combination of smaller offers.
            if ($price <= $previous || $price % $count || intdiv($price, $count) >= $best) {
                throw new LogicException('Invalid price ladder');
            }
            $reference = self::PRICES['Découverte'][1] * $count;
            $saving = $reference - $price;
            $previous = $price;
            $best = intdiv($price, $count);
            $offers[$name] = ['count' => $count, 'price' => $price, 'reference' => $reference, 'saving' => $saving] + ['unit' => $best, 'cards' => $count * self::SIZE, 'discount' => 100 * $saving / $reference, 'best' => false];
        }
        $offers[array_key_last($offers)]['best'] = true;

        return $offers;
    }

    public static function packs(): array
    {
        return ['Mission' => ['price' => 0, 'count' => 1, 'cards' => self::SIZE, 'unit' => 0]] + self::offers();
    }
}
