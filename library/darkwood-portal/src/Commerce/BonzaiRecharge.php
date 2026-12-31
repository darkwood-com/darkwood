<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Album\GameCredits;
use App\Enum\CommercialState;
use App\Service\Bonzai\VerifiedBonzaiOrder;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use DomainException;

use function in_array;
use function is_int;
use function is_string;

final readonly class BonzaiRecharge
{
    private const array CENTS = [30 => 100, 56 => 179, 130 => 399, 230 => 699, 400 => 1199];

    public function __construct(private Connection $db, private GameCredits $credits, private CreditLedger $ledger) {}

    public static function offers(): array
    {
        $offers = [];
        foreach (BoosterCatalog::offers() as $name => $pack) {
            $units = $pack['price'];
            $offers[$units] = ['name' => $name, 'cents' => self::CENTS[$units]];
        }

        return $offers;
    }

    public static function links(array $prices, array $codes): array
    {
        $links = [];
        foreach (self::offers() as $units => $offer) {
            $code = $codes[$units] ?? '';
            if (!is_string($code) || !preg_match('/^pri_[a-zA-Z0-9]+_([1-9][0-9]*)$/D', $code, $parts)
                || in_array($parts[1], ['10070', '11465'], true) || ($prices[$parts[1]] ?? null) !== $units) {
                continue;
            }
            $links[$units] = $offer + ['url' => 'https://www.bonzai.pro/auth?action=buyPrice%2C' . $code];
        }

        return $links;
    }

    /** @param array<int, int> $prices Bonzai numeric price id to Darks */
    public static function units(VerifiedBonzaiOrder $order, array $prices, int $cents): int
    {
        $data = $order->auditData;
        $price = $data['price_id'] ?? '';
        $units = is_string($price) ? ($prices[$price] ?? null) : null;
        $amount = $data['amount_excl_vat'] ?? '';
        if (!is_string($amount) || !preg_match('/^([0-9]{1,2})(?:[.]([0-9]{1,2}))?$/D', $amount, $parts)) {
            throw new DomainException('Montant HT absent ou invalide.');
        }
        $net = 100 * (int) $parts[1] + (int) str_pad($parts[2] ?? '', 2, '0');
        if (DarkPlans::DARKS_PRODUCT !== $order->productId || !preg_match('/^[1-9][0-9]{0,30}$/D', $order->orderId)
            || !is_string($price) || !preg_match('/^[1-9][0-9]*$/D', $price) || in_array($price, ['10070', '11465'], true)
            || !is_int($units) || (self::CENTS[$units] ?? null) !== $cents
            || 'EUR' !== ($data['currency'] ?? null) || 'payment' !== ($data['mode'] ?? null)
            || $order->validUntil instanceof DateTimeImmutable || !empty($data['subscription_status'])
            || CommercialState::Active !== $order->state || true !== ($data['has_access'] ?? null)
            || 'completed' !== ($data['intent_status'] ?? null) || $net <= 0 || $net > $cents) {
            throw new DomainException('Commande ou montant incompatible avec une recharge ponctuelle.');
        }

        return $units;
    }

    public function settle(VerifiedBonzaiOrder $order, string $owner, array $prices, int $cents, bool $apply): bool
    {
        $units = self::units($order, $prices, $cents);

        return $this->credits->locked($owner, function () use ($order, $owner, $units, $cents, $apply): bool {
            $linked = $this->db->fetchOne("SELECT user_uid FROM darkwood_portal_external_purchase WHERE provider='bonzai' AND provider_purchase_id=? AND provider_product_id=? AND verified_at IS NOT NULL AND state='active' FOR UPDATE", [$order->orderId, $order->productId]);
            if ($linked !== $owner) {
                throw new DomainException('Compte lié absent ou différent, ou accès révoqué.');
            }

            return $apply && $this->ledger->post($owner, 'bonzai:' . $order->productId . ':' . $order->orderId, 'grant', $units, actor: 'bonzai.manual', reason: 'v1:EUR:' . $cents . ':' . $order->auditData['price_id'], bucket: 'paid');
        });
    }
}
