<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Album\GameCredits;
use DateTimeImmutable;
use Doctrine\DBAL\Connection;
use DomainException;

use function in_array;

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

    public function settle(string $provider, string $uid, string $invoice, string $purchase, string $price, int $units, int $cents, ?string $from, ?string $until, string $ref, string $reviewer, string $action): void
    {
        if (!in_array($provider, ['bonzai', 'mollie'], true) || !in_array($action, ['paid', 'refused'], true) || ($from === null) !== ($until === null)) {
            throw new DomainException('Invalid settlement');
        }
        $this->game->locked($uid, function () use ($provider, $uid, $invoice, $purchase, $price, $units, $cents, $from, $until, $ref, $reviewer, $action): void {
            $this->expire($uid);
            if ($until !== null && $this->db->fetchOne("SELECT 1 FROM darks_receipt WHERE ((provider=? AND purchase=?) OR owner=?) AND ends IS NOT NULL AND starts<? AND ends>? AND state<>'refused'", [$provider, $purchase, $uid, $until, $from])) {
                throw new DomainException('Période déjà traitée ou chevauchante');
            }
            $paid = $action === 'paid';
            $actor = $provider . ($until ? '.month' : ($provider === 'bonzai' ? '.manual' : '.topup'));
            if ($paid && !$this->ledger->post($uid, $ref, 'grant', $units, actor: $actor, reason: 'v2:EUR:' . $cents . ':' . $price)) {
                throw new DomainException('Doublon');
            }
            $this->db->insert('darks_receipt', ['provider' => $provider, 'purpose' => 'creator', 'grant_ref' => $paid ? $ref : null, 'invoice' => $invoice, 'purchase' => $purchase, 'owner' => $uid, 'plan' => $units, 'cents' => $cents, 'price_id' => $price, 'initial' => $units, 'remaining' => $paid ? $units : 0, 'starts' => $from, 'ends' => $until, 'state' => $action]);
            $this->log($invoice, $reviewer, $action);
        });
    }

    public function expire(string $uid): void
    {
        $this->db->transactional(function () use ($uid): void {
            $this->db->executeStatement('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['credit:' . $uid]);
            $rows = $this->db->fetchAllAssociative("UPDATE darks_receipt SET state='expired' WHERE owner=? AND state='paid' AND ends<=clock_timestamp() RETURNING invoice,remaining,provider", [$uid]);
            foreach ($rows as $row) {
                if ($row['remaining'] && !$this->ledger->post($uid, 'ends:' . $row['invoice'], 'decrease', (int) $row['remaining'], actor: $row['provider'] . '.expiry', reason: 'end of billed period')) {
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
            $parent = $row['grant_ref'] ?? throw new DomainException('Missing original grant');
            if ($row['remaining'] && !$this->ledger->post($uid, 'refund:' . $invoice, 'refund', (int) $row['remaining'], $parent, actor: $row['provider'] . '.refund', reason: 'seller refund')) {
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
