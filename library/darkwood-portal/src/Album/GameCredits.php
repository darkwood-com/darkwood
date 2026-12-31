<?php

declare(strict_types=1);

namespace App\Album;

use App\Commerce\CreditLedger;
use App\Commerce\DarkPlans;
use Doctrine\DBAL\Connection;
use DomainException;

final readonly class GameCredits
{
    public function __construct(private Connection $db, private CreditLedger $ledger) {}

    public function locked(string $id, callable $action): mixed
    {
        return $this->db->transactional(static function (Connection $db) use ($id, $action): mixed {
            $db->executeStatement('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['credit:' . $id]);
            if (!$db->fetchOne('SELECT 1 FROM darkwood_portal_user WHERE uuid=? AND enabled AND (is_verified OR NOT email_verification_required) FOR UPDATE', [$id])) {
                throw new DomainException('Account unavailable');
            }

            return $action();
        });
    }

    public function wallet(string $id): int
    {
        return $this->ledger->balance($id, 'promo')['available'];
    }

    public function total(string $id): int
    {
        return $this->earned($id) + $this->purchased($id);
    }

    public static function paidPacks(): bool
    {
        return '1' === ($_ENV['PORTAL_BONZAI_PACKS'] ?? getenv('PORTAL_BONZAI_PACKS')) && !DarkPlans::enabled('MANUAL');
    }

    public function purchased(string $id): int
    {
        if (!self::paidPacks()) {
            return 0;
        }
        $eligible = (int) $this->db->fetchOne(<<<'SQL'
SELECT coalesce(sum(CASE WHEN m.source='available' THEN -m.units
 WHEN m.operation='grant' AND m.actor='bonzai.manual' AND m.reference='bonzai:2168:'||p.provider_purchase_id
 AND p.provider_product_id='2168' AND p.state='active' AND p.verified_at IS NOT NULL THEN m.units
 WHEN m.operation='restore' AND m.actor='s0.return' AND d.operation='consume' AND d.actor='s0.pack' AND d.bucket='paid' THEN m.units
 ELSE 0 END),0)
FROM darkwood_portal_credit_movement m
LEFT JOIN darkwood_portal_external_purchase p ON p.provider='bonzai' AND p.user_uid=m.owner AND m.reference='bonzai:2168:'||p.provider_purchase_id
LEFT JOIN darkwood_portal_credit_movement d ON d.reference=m.parent AND d.owner=m.owner
WHERE m.owner=? AND m.bucket='paid'
SQL, [$id]);

        return max(0, min($eligible, $this->ledger->balance($id, 'paid')['available']));
    }

    public function earned(string $id): int
    {
        // Charge every outgoing promo movement against eligible funds first. Unknown inflows never qualify.
        $eligible = (int) $this->db->fetchOne(<<<'SQL'
SELECT coalesce(sum(CASE
 WHEN m.source='available' THEN -m.units
 WHEN m.actor='s0.game' AND m.operation='grant' AND b.won AND b.gain=m.units THEN m.units
 WHEN m.actor='s0.return' AND m.operation='restore' AND p.debit=m.parent AND d.actor='s0.pack'
 AND d.operation='consume' AND d.bucket='promo' AND d.units<=p.price THEN m.units
 ELSE 0 END),0)
FROM darkwood_portal_credit_movement m
LEFT JOIN album_battle b ON b.reference=m.reference AND b.owner=m.owner
LEFT JOIN darks_pack p ON p.debit=m.parent AND p.owner=m.owner
LEFT JOIN darkwood_portal_credit_movement d ON d.reference=m.parent AND d.owner=m.owner
WHERE m.owner=? AND m.bucket='promo'
SQL, [$id]);

        return max(0, min($eligible, $this->ledger->balance($id, 'promo')['available']));
    }

    public function spend(string $id, string $ref, int $units, string $reason): bool
    {
        return $this->locked($id, function () use ($id, $ref, $units, $reason): bool {
            $free = min($units, $this->earned($id));
            $paid = $units - $free;
            if ($paid > $this->purchased($id)) {
                return false;
            }
            if ($free && !$this->ledger->post($id, $ref, 'consume', $free, actor: 's0.pack', reason: $reason, bucket: 'promo')) {
                return false;
            }
            if ($paid && !$this->ledger->post($id, $free ? $ref . ':paid' : $ref, 'consume', $paid, actor: 's0.pack', reason: $reason, bucket: 'paid')) {
                throw new DomainException('Duplicate paid movement');
            }

            return true;
        });
    }

    public function issue(string $id, string $ref, int $gain, string $reason): bool
    {
        return $this->ledger->post($id, $ref, 'grant', $gain, actor: 's0.game', reason: $reason, bucket: 'promo');
    }

    public function deliverEarly(string $id, int $variant, int $missing): int
    {
        if ($missing > $this->db->fetchOne('SELECT coalesce(sum(slots-jsonb_array_length(variant_items)),0) FROM darks_pack WHERE owner=? AND sealed', [$id])) {
            return 0;
        }
        $pack = $this->db->fetchAssociative(<<<'SQL'
SELECT ref,price,jsonb_array_length(variant_items) AS delivered
FROM darks_pack WHERE owner=? AND sealed AND slots>jsonb_array_length(variant_items)
ORDER BY (price=0) DESC,serial_no DESC LIMIT 1
SQL, [$id]);
        if (!$pack) {
            throw new DomainException('Reservation mismatch');
        }
        $this->db->executeStatement('UPDATE darks_pack SET variant_items=variant_items || jsonb_build_array(?::int) WHERE ref=?', [$variant, $pack['ref']]);
        $n = (int) $pack['delivered'];
        $price = (int) $pack['price'];
        // Cumulative ceiling gives the player the fractional Dark first. Five returns exactly cancel one debit.
        $refund = intdiv(($n + 1) * $price + 4, 5) - intdiv($n * $price + 4, 5);
        if (!$refund) {
            return 0;
        }
        $debits = $this->db->fetchAllAssociative("SELECT reference,bucket,units FROM darkwood_portal_credit_movement WHERE owner=? AND reference IN (?,?) AND actor='s0.pack' AND operation='consume' ORDER BY bucket", [$id, $pack['ref'], $pack['ref'] . ':paid']);
        if (array_sum(array_column($debits, 'units')) !== $price) {
            throw new DomainException('Missing pack debit');
        }
        $returned = intdiv($n * $price + 4, 5);
        $left = $refund;
        foreach ($debits as $debit) {
            $amount = clamp($debit['units'] - $returned, 0, $left);
            $returned = max(0, $returned - $debit['units']);
            $ref = 'return:' . $pack['ref'] . ':' . $n . ('paid' === $debit['bucket'] ? ':paid' : '');
            if ($amount && !$this->ledger->post($id, $ref, 'restore', $amount, $debit['reference'], actor: 's0.return', reason: 'victory', bucket: $debit['bucket'])) {
                throw new DomainException('Duplicate return');
            }
            $left -= $amount;
        }

        return $refund;
    }
}
