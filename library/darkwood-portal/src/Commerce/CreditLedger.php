<?php

declare(strict_types=1);

namespace App\Commerce;

use Doctrine\DBAL\Connection;
use DomainException;

use function in_array;

final readonly class CreditLedger
{
    public function __construct(private Connection $db) {}

    /** @return array{available:int,reserved:int} */
    public function balance(string $owner, string $bucket = 'paid'): array
    {
        $row = $this->db->fetchAssociative("SELECT
        coalesce(sum(case when destination='available' then units when source='available' then -units else 0 end),0) available,
        coalesce(sum(case when destination='reserved' then units when source='reserved' then -units else 0 end),0) reserved
        FROM darkwood_portal_credit_movement WHERE owner=? AND bucket=?", [$owner, $bucket]);
        if (!$row || min($row) < 0) {
            throw new DomainException('Ledger mismatch');
        }

        return ['available' => (int) $row['available'], 'reserved' => (int) $row['reserved']];
    }

    public function post(string $owner, string $ref, string $op, int $units, ?string $parent = null, ?int $expires = null, string $actor = 'system', string $reason = '', string $bucket = 'paid'): bool
    {
        if ($units < 1 || $units > 2147483647 || !in_array($bucket, ['paid', 'promo'], true) || trim($ref) === '' || trim($owner) === '' || trim($actor) === '') {
            throw new DomainException('Invalid movement');
        }
        [$from,$to] = match ($op) {
            'grant','increase' => ['issuer', 'available'],
            'consume' => ['available', 'spent'],
            'reserve' => ['available', 'reserved'],
            'confirm' => ['reserved', 'spent'],
            'release','expire' => ['reserved', 'available'],
            'refund','decrease' => ['available', 'issuer'],
            'restore' => ['spent', 'available'],
            default => throw new DomainException('Unknown operation')
        };
        if (in_array($op, ['increase', 'decrease'], true) && ($actor === 'system' || trim($reason) === '')) {
            throw new DomainException('Justification required');
        }

        return $this->db->transactional(function (Connection $db) use ($owner, $ref, $bucket, $op, $from, $to, $units, $parent, $actor, $reason, $expires): bool {
            $db->executeStatement('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['credit:' . $owner]);
            $params = [$ref, $owner, $bucket, $op, $from, $to, $units, $parent, $actor, $reason, $expires];
            if ($db->fetchOne('SELECT 1 FROM darkwood_portal_credit_movement WHERE reference=?', [$ref])) {
                if (!$db->fetchOne('SELECT 1 FROM darkwood_portal_credit_movement WHERE reference=? AND owner=? AND bucket=? AND operation=? AND source=? AND destination=? AND units=? AND parent IS NOT DISTINCT FROM ? AND actor=? AND reason=? AND extract(epoch from expires) IS NOT DISTINCT FROM CAST(? AS numeric)', $params)) {
                    throw new DomainException('Conflicting reference');
                }

                return false;
            }
            $now = (int) $db->fetchOne('SELECT floor(extract(epoch from clock_timestamp()))');
            if ($op === 'reserve' ? ($expires ?? 0) <= $now : $expires !== null) {
                throw new DomainException('Invalid deadline');
            }
            if ($from === 'reserved' || $op === 'refund' || $op === 'restore') {
                $original = $db->fetchAssociative('SELECT operation, units, extract(epoch from expires) deadline FROM darkwood_portal_credit_movement WHERE reference=? AND owner=? AND bucket=?', [$parent, $owner, $bucket]);
                $used = (int) $db->fetchOne('SELECT coalesce(sum(units),0) FROM darkwood_portal_credit_movement WHERE parent=?', [$parent]);
                if (!$original || $units + $used > (int) $original['units']) {
                    throw new DomainException('Invalid parent');
                }
                if ($from === 'reserved') {
                    if ($original['operation'] !== 'reserve' || $units !== (int) $original['units'] || ($op === 'expire') !== ($now >= (int) $original['deadline'])) {
                        throw new DomainException('Reservation unavailable');
                    }
                } elseif ($op === 'refund' ? $original['operation'] !== 'grant' : !in_array($original['operation'], ['consume', 'confirm'], true)) {
                    throw new DomainException('Invalid reversal');
                }
            } elseif ($parent !== null) {
                throw new DomainException('Unexpected parent');
            }
            if ($from === 'available' && $this->balance($owner, $bucket)['available'] < $units) {
                throw new DomainException('Insufficient credits');
            }
            $db->executeStatement("INSERT INTO darkwood_portal_wallet(owner,created) VALUES (?,timezone('UTC',clock_timestamp())) ON CONFLICT DO NOTHING", [$owner]);
            $db->executeStatement("INSERT INTO darkwood_portal_credit_movement(reference,owner,bucket,operation,source,destination,units,parent,actor,reason,expires,created) VALUES(?,?,?,?,?,?,?,?,?,?,timezone('UTC',to_timestamp(?)),timezone('UTC',clock_timestamp()))", $params);

            return true;
        });
    }

    public function expire(): int
    {
        $n = 0;
        foreach ($this->db->fetchAllAssociative("SELECT * FROM darkwood_portal_credit_movement m WHERE operation='reserve' AND expires<=timezone('UTC',clock_timestamp()) AND NOT EXISTS(SELECT 1 FROM darkwood_portal_credit_movement c WHERE c.parent=m.reference) ORDER BY expires LIMIT 200") as $m) {
            $n += (int) $this->post($m['owner'], 'expiry:' . hash('sha256', $m['reference']), 'expire', (int) $m['units'], $m['reference'], bucket: $m['bucket']);
        }

        return $n;
    }
}
