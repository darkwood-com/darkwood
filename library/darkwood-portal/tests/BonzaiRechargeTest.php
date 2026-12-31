<?php

declare(strict_types=1);

namespace App\Tests;

use App\Commerce\BonzaiRecharge;
use App\Entity\ExternalPurchase;
use App\Enum\CommercialState;
use App\Enum\PaymentProvider;
use App\Service\Bonzai\VerifiedBonzaiOrder;
use DomainException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

#[CoversClass(BonzaiRecharge::class)]
final class BonzaiRechargeTest extends TestCase
{
    public function testApprovedLadder(): void
    {
        self::assertSame([30 => 100, 56 => 179, 130 => 399, 230 => 699, 400 => 1199], array_map(static fn (array $offer): int => $offer['cents'], BonzaiRecharge::offers()));
        foreach (BonzaiRecharge::offers() as $units => $offer) {
            self::assertSame($units, BonzaiRecharge::units($this->order(), [42 => $units], $offer['cents']));
        }
    }

    public function testOnlyConfiguredOfferLinksAreAccepted(): void
    {
        $prices = [42 => 30, 11465 => 56];
        $links = BonzaiRecharge::links($prices, [30 => 'pri_demo_42', 56 => 'pri_EMze_11465', 130 => 'pri_demo_42', 230 => 'https://example.org']);
        self::assertSame([30], array_keys($links));
        self::assertSame('https://www.bonzai.pro/auth?action=buyPrice%2Cpri_demo_42', $links[30]['url']);
    }

    public function testRejectedEvidence(): void
    {
        foreach ([['mode' => 'subscription'], ['subscription_status' => 'active'], ['intent_status' => 'refunded'], ['currency' => 'USD'], ['price_id' => '11465'], ['price_id' => '10070'], ['price_id' => '41'], ['has_access' => false], ['amount_excl_vat' => '0'], ['amount_excl_vat' => '1.01'], ['amount_excl_vat' => null], []] as $change) {
            try {
                BonzaiRecharge::units($this->order($change), [42 => 30, 11465 => 30, 10070 => 30], $change !== [] ? 100 : 99);
                self::fail('Incompatible payment accepted');
            } catch (DomainException $exception) {
                self::assertNotEmpty($exception->getMessage());
            }
        }
    }

    public function testRechargeDoesNotUnlockMembership(): void
    {
        $purchase = new ExternalPurchase(PaymentProvider::Bonzai, '37');
        foreach (['payment', 'subscription', null] as $mode) {
            $purchase->recordVerification(CommercialState::Active, '2168', null, null, ['mode' => $mode, 'price_id' => '11465']);
            self::assertSame('subscription' === $mode, $purchase->isMembershipPurchase());
        }
    }

    public function testSeparateProductNeverUnlocksFlow(): void
    {
        $purchase = new ExternalPurchase(PaymentProvider::Bonzai, '238');
        $purchase->recordVerification(CommercialState::Active, '9424', null, null, ['mode' => 'subscription', 'price_id' => '11465']);
        self::assertFalse($purchase->isMembershipPurchase());
        $purchase->recordVerification(CommercialState::Active, '2168', null, null, ['mode' => 'subscription', 'price_id' => '13978']);
        self::assertFalse($purchase->isMembershipPurchase());
    }

    private function order(array $change = []): VerifiedBonzaiOrder
    {
        return new VerifiedBonzaiOrder('37', '9424', CommercialState::Active, '5', null, $change + ['mode' => 'payment', 'price_id' => '42', 'amount_excl_vat' => '0.83', 'currency' => 'EUR', 'intent_status' => 'completed', 'has_access' => true]);
    }
}
