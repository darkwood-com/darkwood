<?php

declare(strict_types=1);

namespace App\Tests;

use App\Commerce\BoosterCatalog;
use PHPUnit\Framework\TestCase;

final class BoosterCatalogTest extends TestCase
{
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
