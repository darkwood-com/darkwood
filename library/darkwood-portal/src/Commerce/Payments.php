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

final readonly class Payments
{
    public function __construct(private Connection $db, private GameCredits $game, private CreditLedger $ledger) {}

    public static function period(string $from, string $until, DateTimeImmutable $now): array
    {
        foreach ([$from, $until] as $date) {
            if (!preg_match('/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\d(?:Z|[+-]\d\d:\d\d)$/D', $date) || !checkdate((int) substr($date, 5, 2), (int) substr($date, 8, 2), (int) substr($date, 0, 4))) {
                throw new DomainException('Dates ISO avec fuseau requises');
            }
        }
        $a = new DateTimeImmutable($from);
        $b = new DateTimeImmutable($until);
        $seconds = $b->getTimestamp() - $a->getTimestamp();
        if ($a > $now || $now >= $b || $seconds < 27 * 86400 || $seconds > 32 * 86400) {
            throw new DomainException('Période mensuelle incohérente ou inactive');
        }

        return [$a->format('c'), $b->format('c')];
    }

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
         || !is_string($price) || !DarkPlans::accepts($order->productId, $price, $units) || !ctype_digit($order->orderId)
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
        [$from,$until] = $monthly ? self::period($start, $end, new DateTimeImmutable()) : [null, null];
        if ($monthly && $order->validUntil instanceof DateTimeImmutable && $order->validUntil->getTimestamp() !== new DateTimeImmutable($end)->getTimestamp()) {
            throw new DomainException('Échéance différente de Bonzai');
        }
        $this->game->locked($uid, function () use ($uid, $order, $invoice, $price, $units, $cents, $from, $until, $reviewer, $action, $monthly): void {
            $linked = $this->db->fetchOne("SELECT user_uid FROM darkwood_portal_external_purchase WHERE provider='bonzai' AND provider_purchase_id=? AND provider_product_id=? AND verified_at IS NOT NULL FOR UPDATE", [$order->orderId, $order->productId]);
            if ($linked !== $uid || $reviewer === $uid) {
                throw new DomainException('Identité non rapprochée ou auto-validation');
            }
            $this->expire($uid);
            if ($monthly && $this->db->fetchOne("SELECT 1 FROM darks_receipt WHERE (purchase=? OR owner=?) AND ends IS NOT NULL AND starts<? AND ends>? AND state<>'refused'", [$order->orderId, $uid, $until, $from])) {
                throw new DomainException('Période déjà traitée ou chevauchante');
            }
            $ref = $monthly ? 'cycle:' . $invoice : 'bonzai:' . $order->productId . ':' . $order->orderId;
            $this->db->insert('darks_receipt', ['invoice' => $invoice, 'purchase' => $order->orderId, 'owner' => $uid, 'plan' => $units, 'cents' => $cents, 'price_id' => $price, 'initial' => $units, 'remaining' => $action === 'paid' ? $units : 0, 'starts' => $from, 'ends' => $until, 'state' => $action]);
            if ($action === 'paid' && !$this->ledger->post($uid, $ref, 'grant', $units, actor: $monthly ? 'bonzai.month' : 'bonzai.manual', reason: 'v2:EUR:' . $cents . ':' . $price)) {
                throw new DomainException('Doublon');
            }
            $this->log($invoice, $reviewer, $action);
        });
    }

    public function expire(string $uid): void
    {
        $this->db->transactional(function () use ($uid): void {
            $this->db->executeStatement('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['credit:' . $uid]);
            $rows = $this->db->fetchAllAssociative("UPDATE darks_receipt SET state='expired' WHERE owner=? AND state='paid' AND ends<=clock_timestamp() RETURNING invoice,remaining", [$uid]);
            foreach ($rows as $row) {
                if ($row['remaining'] && !$this->ledger->post($uid, 'ends:' . $row['invoice'], 'decrease', (int) $row['remaining'], actor: 'bonzai.expiry', reason: 'end of billed period')) {
                    throw new DomainException('Expiration déjà enregistrée');
                }
                $this->db->update('darks_receipt', ['remaining' => 0], ['invoice' => $row['invoice']]);
                $this->log($row['invoice'], 'system', 'expired');
            }
        });
    }

    public function refund(string $invoice, string $reviewer): void
    {
        $this->db->transactional(function () use ($invoice, $reviewer): void {
            $uid = $this->db->fetchOne('SELECT owner FROM darks_receipt WHERE invoice=?', [$invoice]);
            if (!$uid || $uid === $reviewer) {
                throw new DomainException('Référence invalide');
            }
            $this->expire($uid);
            $row = $this->db->fetchAssociative("SELECT * FROM darks_receipt WHERE invoice=? AND state IN ('paid','expired') FOR UPDATE", [$invoice]);
            if (!$row) {
                throw new DomainException('Déjà traité');
            }
            $parent = $row['ends'] ? 'cycle:' . $invoice : 'bonzai:' . $this->db->fetchOne("SELECT provider_product_id FROM darkwood_portal_external_purchase WHERE provider='bonzai' AND provider_purchase_id=?", [$row['purchase']]) . ':' . $row['purchase'];
            if ($row['remaining'] && !$this->ledger->post($uid, 'refund:' . $invoice, 'refund', (int) $row['remaining'], $parent, actor: 'bonzai.refund', reason: 'seller refund')) {
                throw new DomainException('Doublon');
            }
            $spent = $this->db->fetchOne('SELECT 1 FROM darks_allocation WHERE invoice=?', [$invoice]);
            $action = $spent ? 'dispute' : 'refunded';
            $this->db->update('darks_receipt', ['remaining' => 0, 'state' => $action], ['invoice' => $invoice]);
            $this->log($invoice, $reviewer, $action);
        });
    }

    private function log(string $invoice, string $reviewer, string $action): void
    {
        $this->db->insert('darks_decision', ['invoice' => $invoice, 'reviewer' => $reviewer, 'action' => $action]);
    }
}
