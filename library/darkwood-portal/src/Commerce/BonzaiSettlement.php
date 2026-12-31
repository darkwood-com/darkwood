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
use function is_string;

final readonly class BonzaiSettlement
{
    public function __construct(private Connection $db, private GameCredits $game, private Payments $payments) {}

    public static function checkMonthlyEvidence(array $audit, ?DateTimeImmutable $end): void
    {
        $status = $audit['subscription_status'] ?? '';
        $cancelled = in_array($status, ['subscription_canceled', 'subscription_cancelled', 'canceled', 'cancelled'], true);
        if (($audit['interval'] ?? null) !== 'month' || ($audit['intent_status'] ?? null) !== 'completed'
            || (!$cancelled && !in_array($status, ['active', 'subscription_active'], true))
            || (($audit['has_access'] ?? null) !== true && (!$cancelled || !$end instanceof DateTimeImmutable))) {
            throw new DomainException('Vérifier le prélèvement mensuel, son statut et la fin de période chez Bonzai');
        }
    }

    public function record(VerifiedBonzaiOrder $order, string $uid, string $invoice, int $units, int $cents, string $start, string $end, string $reviewer, string $action): void
    {
        $p = DarkPlans::all()[$units] ?? throw new DomainException('Offre inconnue');
        $audit = $order->auditData;
        $price = $audit['price_id'] ?? null;
        $monthly = $p['monthly'];
        if (!DarkPlans::enabled('MANUAL') || !in_array($action, ['paid', 'refused'], true)
         || !is_string($price) || !BonzaiPlans::accepts($order->productId, $price, $units) || !ctype_digit($order->orderId)
         || $cents !== $p['cents'] || ($audit['currency'] ?? null) !== 'EUR' || !preg_match('/^[A-Za-z0-9._-]{1,64}$/D', $invoice)
         || ($monthly ? ($audit['mode'] ?? null) !== 'subscription' : !in_array($audit['mode'] ?? null, ['payment', 'one_off'], true))) {
            throw new DomainException('Vérifier le tarif, la référence et le montant TTC en euros');
        }
        if ($monthly && $action === 'paid') {
            self::checkMonthlyEvidence($audit, $order->validUntil);
        }
        $amount = $audit['amount_excl_vat'] ?? '';
        $net = is_string($amount) && preg_match('/^([0-9]{1,2})(?:[.]([0-9]{1,2}))?$/D', $amount, $parts) ? 100 * (int) $parts[1] + (int) str_pad($parts[2] ?? '', 2, '0') : 0;
        if ($action === 'paid' && (in_array($order->state, [CommercialState::Failed, CommercialState::Refunded], true)
          || $net <= 0 || $net > $cents
          || (!$monthly && (($audit['has_access'] ?? false) !== true || !empty($audit['subscription_status']) || $order->validUntil instanceof DateTimeImmutable))
          || !in_array($audit['intent_status'] ?? null, [null, '', 'completed', 'succeeded', 'paid'], true))) {
            throw new DomainException('Règlement à contrôler');
        }
        [$from,$until] = $monthly ? Payments::period($start, $end, new DateTimeImmutable()) : [null, null];
        if ($monthly && $order->validUntil instanceof DateTimeImmutable && $order->validUntil->getTimestamp() !== new DateTimeImmutable($end)->getTimestamp()) {
            throw new DomainException('Échéance différente de Bonzai');
        }
        $this->game->locked($uid, function () use ($uid, $order, $invoice, $price, $units, $cents, $from, $until, $reviewer, $action, $monthly): void {
            $linked = $this->db->fetchOne("SELECT user_uid FROM darkwood_portal_external_purchase WHERE provider='bonzai' AND provider_purchase_id=? AND provider_product_id=? AND verified_at IS NOT NULL FOR UPDATE", [$order->orderId, $order->productId]);
            if ($linked !== $uid || $reviewer === $uid) {
                throw new DomainException('Identité non rapprochée ou auto-validation');
            }
            $ref = $monthly ? 'cycle:' . $invoice : 'bonzai:' . $order->productId . ':' . $order->orderId;
            $this->payments->settle('bonzai', $uid, $invoice, $order->orderId, $price, $units, $cents, $from, $until, $ref, $reviewer, $action);
        });
    }
}
