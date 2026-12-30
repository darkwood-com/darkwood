<?php

declare(strict_types=1);

namespace App\Album;

use App\Commerce\CreditLedger;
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
        // Charge every outgoing promo movement against eligible funds first. Unknown inflows never qualify.
        $eligible = (int) $this->db->fetchOne(<<<'SQL'
SELECT coalesce(sum(CASE
 WHEN m.source='available' THEN -m.units
 WHEN m.actor='s0.game' AND m.operation='grant' AND b.won AND b.gain=m.units THEN m.units
 WHEN m.actor='s0.return' AND m.operation='restore' AND p.debit=m.parent AND d.actor='s0.pack'
 AND d.operation='consume' AND d.bucket='promo' AND d.units=p.price THEN m.units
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
        return $this->locked($id, fn (): bool => $units <= $this->total($id) && $this->ledger->post($id, $ref, 'consume', $units, actor: str_starts_with($ref, 'pack:') ? 's0.pack' : 's0.finish', reason: $reason, bucket: 'promo'));
    }

    public function issue(string $id, string $ref, int $gain, string $reason): bool
    {
        return $this->ledger->post($id, $ref, 'grant', $gain, actor: 's0.game', reason: $reason, bucket: 'promo');
    }

    public function rareReservations(string $id): int
    {
        return (int) $this->db->fetchOne('SELECT count(*) FROM darks_pack p WHERE owner=? AND sealed AND NOT EXISTS (SELECT FROM album_edition d WHERE edition=1 AND tier>=2 AND p.items @> jsonb_build_array(d.enemy))', [$id]);
    }

    public function deliverEarly(string $id, int $enemy, int $missing): int
    {
        $rare = (bool) $this->db->fetchOne('SELECT tier>=2 FROM album_edition WHERE edition=1 AND enemy=?', [$enemy]);
        $short = $rare && $this->rareReservations($id) > $this->db->fetchOne('SELECT count(*) FROM album_edition d WHERE d.edition=1 AND tier>=2 AND NOT EXISTS (SELECT FROM album_card c WHERE c.owner=? AND c.edition=1 AND c.enemy=d.enemy)', [$id]);
        if (!$short && $missing > $this->db->fetchOne('SELECT coalesce(sum(slots-jsonb_array_length(items)),0) FROM darks_pack WHERE owner=? AND sealed', [$id])) {
            return 0;
        }
        $pack = $this->db->fetchAssociative(<<<'SQL'
WITH pending AS (
 SELECT ref,price,serial_no,jsonb_array_length(items) AS delivered,
 NOT EXISTS (SELECT FROM album_edition d WHERE edition=1 AND tier>=2 AND p.items @> jsonb_build_array(d.enemy)) AS needs_rare
 FROM darks_pack p WHERE owner=? AND sealed AND slots>jsonb_array_length(items)
)
SELECT * FROM pending WHERE (?=1 OR NOT needs_rare OR delivered<4)
ORDER BY (needs_rare AND ?=1) DESC,(price=0) DESC,serial_no DESC LIMIT 1
SQL, [$id, (int) $rare, (int) $rare]);
        if (!$pack) {
            throw new DomainException('Reservation mismatch');
        }
        $this->db->executeStatement('UPDATE darks_pack SET items=items || jsonb_build_array(?::int) WHERE ref=?', [$enemy, $pack['ref']]);
        $n = (int) $pack['delivered'];
        $price = (int) $pack['price'];
        // Cumulative ceiling gives the player the fractional Dark first. Five returns exactly cancel one debit.
        $refund = intdiv(($n + 1) * $price + 4, 5) - intdiv($n * $price + 4, 5);
        if ($refund && !$this->ledger->post($id, 'return:' . $pack['ref'] . ':' . $n, 'restore', $refund, $pack['ref'], actor: 's0.return', reason: 'victory', bucket: 'promo')) {
            throw new DomainException('Duplicate return');
        }

        return $refund;
    }
}
