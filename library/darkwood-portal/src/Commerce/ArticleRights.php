<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Album\GameCredits;
use Doctrine\DBAL\Connection;
use DomainException;

use function count;

final readonly class ArticleRights
{
    public function __construct(private Connection $db, private CreditLedger $ledger, private GameCredits $game, private Payments $payments) {}

    public function summary(string $uid): array
    {
        $this->payments->expire($uid);
        $row = $this->db->fetchAssociative("SELECT coalesce(sum(remaining) FILTER(WHERE ends IS NOT NULL),0) AS monthly,coalesce(sum(remaining) FILTER(WHERE ends IS NULL),0) AS permanent,min(ends) AS deadline,max(plan) FILTER(WHERE ends IS NOT NULL) AS plan FROM darks_receipt WHERE purpose='creator' AND owner=? AND state='paid' AND (ends IS NULL OR ends>clock_timestamp())", [$uid]);
        $row['earned'] = $this->game->earned($uid);
        $row['total'] = $row['monthly'] + $row['earned'] + $row['permanent'];

        return $row;
    }

    public function available(int $article): bool
    {
        return DarkPlans::price() > 0 && (bool) $this->db->fetchOne("SELECT 1 FROM darkwood_portal_article a JOIN darkwood_portal_article_translation t ON a.id=t.article_id WHERE a.id=? AND a.type='creator' AND a.is_premium AND a.created<=now() AND t.active AND length(trim(t.premium_content))>0 AND t.locale IN ('fr','de','en') GROUP BY a.id HAVING count(distinct t.locale)=3", [$article]);
    }

    public function has(string $uid, int $article): bool
    {
        return (bool) $this->db->fetchOne('SELECT 1 FROM darks_read WHERE owner=? AND article=?', [$uid, $article]);
    }

    public function buy(string $uid, int $article, int $units): void
    {
        $this->game->locked($uid, function () use ($uid, $article, $units): void {
            if ($this->has($uid, $article)) {
                return;
            }
            if (!$this->available($article) || $units !== DarkPlans::price() || $this->summary($uid)['total'] < $units) {
                throw new DomainException('Unavailable');
            }
            $this->db->insert('darks_read', ['owner' => $uid, 'article' => $article, 'units' => $units]);
            $lots = $this->db->fetchAllAssociative("SELECT invoice,remaining,ends FROM darks_receipt WHERE purpose='creator' AND owner=? AND remaining>0 AND state='paid' AND (ends IS NULL OR ends>clock_timestamp()) ORDER BY ends NULLS LAST,created,invoice FOR UPDATE", [$uid]);
            $index = count(array_filter($lots, static fn (array $r): bool => null !== $r['ends']));
            array_splice($lots, $index, 0, [['invoice' => null, 'remaining' => $this->game->earned($uid)]]);
            foreach ($lots as $i => $lot) {
                $qty = min($units, (int) $lot['remaining']);
                if (!$qty) {
                    continue;
                }
                $invoice = $lot['invoice'];
                $ref = 'read:' . $uid . ':' . $article . ':' . $i;
                if (null !== $invoice && 1 !== $this->db->executeStatement('UPDATE darks_receipt SET remaining=remaining-? WHERE invoice=? AND remaining>=? AND (ends IS NULL OR ends>clock_timestamp())', [$qty, $invoice, $qty])) {
                    throw new DomainException('Expired');
                }
                if (!$this->ledger->post($uid, $ref, 'consume', $qty, actor: 'darks.article', reason: 'article:' . $article, bucket: null === $invoice ? 'promo' : 'paid')) {
                    throw new DomainException('Conflict');
                }
                $this->db->insert('darks_allocation', ['movement' => $ref, 'owner' => $uid, 'article' => $article, 'invoice' => $invoice]);
                $units -= $qty;
                if (!$units) {
                    return;
                }
            }

            throw new DomainException('Insufficient balance');
        });
    }
}
