<?php

declare(strict_types=1);

namespace App\Tests;

use App\Commerce\BoosterCatalog;
use PHPUnit\Framework\TestCase;

final class BoosterCatalogTest extends TestCase
{
    public function testProtectedDrawsAndPublishedOdds(): void
    {
        self::assertSame([2 => 140, 3 => 40, 4 => 15, 5 => 5], BoosterCatalog::weights(BoosterCatalog::WEIGHTS, true));
        self::assertSame([5 => 5], BoosterCatalog::weights([0 => [1], 5 => [2]], true));
        self::assertSame([1 => 250], BoosterCatalog::weights([1 => [3]], true));
        self::assertSame([100, 100], BoosterCatalog::odds([1 => 3])[1]);
        self::assertSame([0, 0], BoosterCatalog::odds([])[5]);
        self::assertSame([], BoosterCatalog::weights([], false));
        self::assertSame([[55, 0], [25, 0], [14, 70], [4, 20], [1.5, 7.5], [0.5, 2.5]], BoosterCatalog::odds());
    }

    public function testQuantityDiscountsBeatAllSmallerCombinations(): void
    {
        $prices = [];
        $discount = -1;
        $total = 0;
        $unit = PHP_INT_MAX;
        foreach (BoosterCatalog::offers() as $offer) {
            $best = [0];
            for ($i = 1; $i <= $offer['count']; $i++) {
                $best[$i] = PHP_INT_MAX;
                foreach ($prices as $n => $price) {
                    if ($i >= $n) {
                        $best[$i] = min($best[$i], $best[$i - $n] + $price);
                    }
                }
            }
            self::assertLessThan($best[$offer['count']], $offer['price']);
            self::assertGreaterThan($total, $offer['price']);
            self::assertGreaterThan($discount, $offer['discount']);
            self::assertLessThan($unit, $offer['unit']);
            self::assertSame($offer['count'] * BoosterCatalog::SIZE, $offer['cards']);
            $prices[$offer['count']] = $total = $offer['price'];
            $discount = $offer['discount'];
            $unit = $offer['unit'];
        }
        self::assertSame([1 => 30, 2 => 56, 5 => 130, 10 => 230, 20 => 400], $prices);
        self::assertSame(0, BoosterCatalog::packs()['Mission']['price']);
    }
}
