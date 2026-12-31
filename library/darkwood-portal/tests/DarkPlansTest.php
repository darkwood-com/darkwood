<?php

declare(strict_types=1);

namespace App\Tests;

use App\Commerce\BonzaiPlans;
use App\Commerce\BonzaiSettlement;
use App\Commerce\DarkPlans;
use App\Commerce\Payments;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(DarkPlans::class)]
#[CoversClass(Payments::class)]
final class DarkPlansTest extends TestCase
{
    public function testPeriods(): void
    {
        self::assertSame([30 => 100, 56 => 179, 130 => 399, 230 => 699, 400 => 1199, 150 => 399, 300 => 749, 500 => 1199], array_map(static fn (array $p): int => $p['cents'], DarkPlans::all()));
        foreach ([29, 30, 31] as $day) {
            $first = new DateTimeImmutable('2028-01-01 15:10:00', new DateTimeZone('Europe/Paris'));
            for ($i = 0; $i < 12; $i++) {
                $next = $first->modify('first day of next month');
                $dates = [];
                foreach ([$first, $next] as $month) {
                    $dates[] = $month->modify('+' . (min($day, (int) $month->format('t')) - 1) . ' days')->format('c');
                }
                self::assertSame($dates, Payments::period($dates[0], $dates[1], new DateTimeImmutable($dates[0])));
                $first = $next;
            }
        }
    }

    public function testMonthlySettlementRequiresPaymentAndRejectsFailedRenewals(): void
    {
        $paid = ['subscription_status' => 'active', 'interval' => 'month', 'intent_status' => 'completed', 'has_access' => true];
        BonzaiSettlement::checkMonthlyEvidence($paid, null);
        $cancelled = ['subscription_status' => 'subscription_canceled', 'has_access' => false] + $paid;
        BonzaiSettlement::checkMonthlyEvidence($cancelled, new DateTimeImmutable('2026-07-06T00:00:00Z'));
        foreach ([$cancelled, ['subscription_status' => null], ['interval' => 'year'], ['intent_status' => null], ['has_access' => false], ['subscription_status' => 'subscription_past_due'], ['subscription_status' => 'subscription_unpaid']] as $invalid) {
            try {
                BonzaiSettlement::checkMonthlyEvidence($invalid + $paid, null);
                self::fail('Unverified renewal accepted');
            } catch (DomainException $error) {
                self::assertNotEmpty($error->getMessage());
            }
        }
    }

    public function testHistoricDarksAreBoundToProductAndPrice(): void
    {
        self::assertTrue(BonzaiPlans::accepts('2168', '13978', 150));
        self::assertFalse(BonzaiPlans::accepts('2168', '13978', 300));
        self::assertFalse(BonzaiPlans::accepts('9424', '13978', 150));
        self::assertFalse(BonzaiPlans::accepts('2168', '11465', 150));
        self::assertFalse(BonzaiPlans::accepts('999', '13978', 150));
    }

    public function testEndExclusive(): void
    {
        $end = '2028-02-29T11:00:00+01:00';
        $this->expectException(DomainException::class);
        Payments::period('2028-01-31T11:00:00+01:00', $end, new DateTimeImmutable($end));
    }
}
