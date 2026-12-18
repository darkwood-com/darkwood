<?php

declare(strict_types=1);

namespace App\Commerce;

use Doctrine\DBAL\Connection;
use LogicException;

final readonly class CommerceAudit
{
    public function __construct(private Connection $db) {}

    /** @return array<string,int> */
    public function inspect(): array
    {
        return array_map(intval(...), $this->db->fetchAssociative(<<<'SQL'
WITH movements AS (SELECT * FROM darkwood_portal_credit_movement),
orders AS (SELECT * FROM darkwood_portal_commerce_order),
payments AS (SELECT * FROM darkwood_portal_commerce_payment),
holds AS (
 SELECT m.reference,m.owner,m.bucket,m.units,m.expires,count(c.reference) n,coalesce(sum(c.units),0) settled
 FROM movements m LEFT JOIN movements c ON c.parent=m.reference
 WHERE m.operation='reserve' GROUP BY m.reference,m.owner,m.bucket,m.units,m.expires),
balances AS (
 SELECT owner,bucket,sum(case when destination='available' then units when source='available' then -units else 0 end) available,
 sum(case when destination='reserved' then units when source='reserved' then -units else 0 end) reserved
 FROM movements GROUP BY owner,bucket)
SELECT
 (SELECT count(*) FROM orders o FULL JOIN payments p ON p.order_number=o.number WHERE o.number IS NULL OR p.order_number IS NULL OR o.amount<>p.amount OR o.currency<>p.currency OR o.refunded<>p.refunded OR p.state<>case o.state when 'pending' then 'new' when 'paid' then 'completed' when 'partial' then 'completed' when 'refused' then 'failed' else o.state end) payment_errors,
 (SELECT count(*) FROM orders o LEFT JOIN movements m ON m.reference='sale:'||o.number WHERE
 (o.state IN ('paid','partial','refunded'))<>(m.reference IS NOT NULL) OR m.owner<>o.owner OR m.units<>o.units OR m.operation<>'grant' OR m.bucket<>'paid'
 OR o.units::bigint*o.refunded/o.amount<>(SELECT coalesce(sum(r.units),0) FROM movements r WHERE r.parent=m.reference AND r.operation='refund')) credit_errors,
 (SELECT count(*) FROM movements m WHERE m.reference LIKE 'sale:%' AND NOT EXISTS(SELECT 1 FROM orders o WHERE m.reference='sale:'||o.number)) orphan_sales,
 (SELECT count(*) FROM holds WHERE n>1 OR (n=1 AND settled<>units)) invalid_holds,
 (SELECT count(*) FROM holds WHERE n=0 AND expires<=timezone('UTC',now())) expired_holds,
 (SELECT count(*) FROM balances b WHERE available<0 OR reserved<0 OR reserved<>(SELECT coalesce(sum(units),0) FROM holds h WHERE n=0 AND h.owner=b.owner AND h.bucket=b.bucket)) balance_errors,
 (SELECT count(*) FROM darkwood_portal_commerce_notification WHERE NOT processed) unresolved
SQL) ?: throw new LogicException('Audit unavailable'));
    }
}
