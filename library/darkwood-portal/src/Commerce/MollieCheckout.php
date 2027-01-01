<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Album\GameCredits;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\Connection;
use DomainException;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

use function count;
use function in_array;
use function is_string;

final readonly class MollieCheckout
{
    public function __construct(
        private Connection $db,
        private GameCredits $game,
        private Payments $payments,
        private MollieApi $api,
        #[Autowire('%env(default::MOLLIE_PUBLIC_ORIGIN)%')]
        private ?string $origin = null,
    ) {}

    public function available(): bool
    {
        return $this->api->mode() !== null && DarkPlans::enabled('MOLLIE') && DarkPlans::enabled('AUTOMATIC')
            && ($this->api->mode() === 'test' || DarkPlans::enabled('MOLLIE_APPROVED'))
            && 1 === preg_match('~^https://[a-z0-9.-]+$~D', (string) $this->origin)
            && DarkPlans::price() > 0;
    }

    public function current(string $uid): array
    {
        return $this->db->fetchAssociative(<<<'SQL'
SELECT c.ref,c.state,c.plan,c.deadline,c.subscription
FROM darks_checkout c
WHERE c.owner=? AND c.provider='mollie' AND c.monthly=1
AND (
    c.state IN ('open','active','review')
    OR (c.state='new' AND c.created>=now()-interval '45 minutes')
    OR (c.state='canceled' AND EXISTS (
        SELECT 1 FROM darks_receipt r WHERE r.purchase=c.ref AND r.owner=c.owner
        AND r.provider=c.provider AND r.state='paid' AND r.ends>now()
    ))
)
ORDER BY (c.state='canceled'), c.created DESC
LIMIT 1
SQL, [$uid]) ?: [];
    }

    public function start(string $uid, string $ref, int $units, string $locale): string
    {
        $plan = DarkPlans::all()[$units] ?? throw new DomainException('Unknown offer');
        $monthly = $plan['monthly'];
        if (!$this->available() || !DarkPlans::enabled($monthly ? 'MONTHLY' : 'TOPUPS') || !preg_match('/^[0-9a-f]{32}$/D', $ref) || !in_array($locale, ['fr', 'de', 'en'], true)) {
            throw new DomainException('Closed');
        }
        $this->game->locked($uid, function () use ($ref, $uid, $units, $monthly, $plan, $locale): void {
            if ($this->db->fetchOne('SELECT 1 FROM darks_checkout WHERE ref=?', [$ref])) {
                return;
            }
            if ($monthly) {
                $this->db->executeStatement("UPDATE darks_checkout SET state='expired' WHERE owner=? AND provider='mollie' AND state='new' AND monthly=1 AND payment IS NULL AND created<now()-interval '45 minutes'", [$uid]);
            }
            if ($monthly && ($this->current($uid) || $this->db->fetchOne("SELECT 1 FROM darks_receipt WHERE owner=? AND state='paid' AND ends>now()", [$uid]))) {
                throw new DomainException('Already subscribed');
            }
            if (!$this->db->fetchOne("SELECT 1 FROM darkwood_portal_article a JOIN darkwood_portal_article_translation t ON a.id=t.article_id WHERE a.type='creator' AND a.is_premium AND a.created<=now() AND t.active AND length(trim(t.premium_content))>0 AND t.locale IN ('fr','de','en') GROUP BY a.id HAVING count(distinct t.locale)=3 LIMIT 1")) {
                throw new DomainException('No content');
            }
            $this->db->insert('darks_checkout', ['ref' => $ref, 'owner' => $uid, 'provider' => 'mollie', 'environment' => $this->api->mode(), 'version' => DarkPlans::VERSION, 'plan' => $units, 'cents' => $plan['cents'], 'monthly' => (int) $monthly, 'purpose' => 'creator', 'locale' => $locale]);
        });

        return $this->db->transactional(function () use ($uid, $ref, $units): string {
            $o = $this->order($ref);
            if ($o['owner'] !== $uid || (int) $o['plan'] !== $units || !in_array($o['state'], ['new', 'open'], true)) {
                throw new DomainException('Order conflict');
            }
            if ($o['payment']) {
                $payment = $this->api->request('GET', 'payments/' . $o['payment']);
                if (($payment['status'] ?? null) !== 'open' || !MollieApi::matches($payment, $o)) {
                    throw new DomainException('Checkout finished');
                }

                return MollieApi::checkout($payment);
            }
            // Mollie caches idempotency keys for one hour. Never retry a creation after that window.
            if (new DateTimeImmutable($o['created']) < new DateTimeImmutable('-45 minutes')) {
                throw new DomainException('Reconcile before retry');
            }
            $payload = ['amount' => MollieApi::amount((int) $o['cents']), 'description' => 'Darkwood · ' . $units . ' Darks' . ($o['monthly'] ? ' / month' : ''),
                'metadata' => ['order' => $ref], 'redirectUrl' => $this->origin . '/' . $o['locale'] . '/darks?shop=1&order=' . $ref . ($o['monthly'] ? '#subscriptions' : '#topups'),
                ...$this->webhook($ref)];
            if ($o['monthly']) {
                $customer = $this->api->request('POST', 'customers', ['name' => 'Darkwood ' . $ref], 'customer-' . $ref);
                $o['customer'] = MollieApi::id($customer['id'] ?? null, 'cst');
                $payload += ['customerId' => $o['customer'], 'sequenceType' => 'first', 'method' => 'creditcard'];
            }
            $payment = $this->api->request('POST', 'payments', $payload, 'payment-' . $ref);
            $id = MollieApi::id($payment['id'] ?? null, 'tr');
            if (!MollieApi::matches($payment, $o)) {
                throw new DomainException('Mismatched payment');
            }
            $this->save($ref, ['payment' => $id, 'customer' => $o['customer'], 'state' => 'open']);

            return MollieApi::checkout($payment);
        });
    }

    public function sync(string $ref, string $paymentId): void
    {
        MollieApi::id($paymentId, 'tr');
        $uid = $this->db->fetchOne("SELECT owner FROM darks_checkout WHERE ref=? AND provider='mollie' AND environment=? AND (payment=? OR subscription IS NOT NULL)", [$ref, $this->api->mode(), $paymentId]);
        if (!$uid) {
            throw new DomainException('Unknown transaction');
        }
        $payment = $this->api->request('GET', 'payments/' . $paymentId);
        // Persist the attempt outside the settlement transaction. A lost response must
        // never turn into a second subscription after Mollie's one-hour cache expires.
        if (($payment['status'] ?? null) === 'paid' && ($payment['sequenceType'] ?? null) === 'first') {
            $this->db->executeStatement("UPDATE darks_checkout SET attempted=now() WHERE ref=? AND payment=? AND attempted IS NULL AND monthly=1 AND state='open'", [$ref, $paymentId]);
        }
        $this->game->locked($uid, function () use ($ref, $paymentId, $payment, $uid): void {
            $o = $this->order($ref);
            $first = $paymentId === $o['payment'];
            if (($payment['id'] ?? null) !== $paymentId || !MollieApi::matches($payment, $o)
                || ($payment['sequenceType'] ?? 'oneoff') !== ($first ? ($o['monthly'] ? 'first' : 'oneoff') : 'recurring')
                || ($first ? isset($payment['subscriptionId']) : (!$o['subscription'] || ($payment['subscriptionId'] ?? null) !== $o['subscription']))) {
                throw new DomainException('Unverified payment');
            }
            $invoice = 'mollie_' . $paymentId;
            $receipt = $this->db->fetchAssociative('SELECT owner,purchase,state FROM darks_receipt WHERE invoice=?', [$invoice]);
            if ($receipt && ($receipt['owner'] !== $uid || $receipt['purchase'] !== $ref)) {
                throw new DomainException('Conflicting receipt');
            }
            $refund = MollieApi::reversalCents($payment['amountRefunded'] ?? null);
            $chargeback = MollieApi::reversalCents($payment['amountChargedBack'] ?? null);
            if ($refund || $chargeback) {
                // Both values are cumulative observations, never incremental debits.
                $this->db->executeStatement('INSERT INTO darks_reversal(ref,invoice,refunded,charged_back) VALUES(?,?,?,?) ON CONFLICT DO NOTHING', [$ref, $invoice, $refund, $chargeback]);
                $full = ($refund === 0 || $chargeback === 0) && $refund + $chargeback === (int) $o['cents'];
                if ($full && $receipt && in_array($receipt['state'], ['paid', 'expired'], true)) {
                    $this->payments->refund($invoice, 'mollie');
                }
                // A correction to one invoice must not pause renewals or reopen a canceled contract.
                if (!$o['subscription'] && $o['state'] !== 'refunded') {
                    $this->save($ref, ['state' => $full ? 'refunded' : 'review']);
                }

                return;
            }
            if ($receipt || $this->db->fetchOne('SELECT 1 FROM darks_reversal WHERE invoice=?', [$invoice])) {
                // Never grant on a stale paid snapshot after a reversal arrived first.
                return;
            }
            $status = $payment['status'] ?? '';
            if ($status !== 'paid') {
                if ($first && $o['state'] === 'open' && in_array($status, ['canceled', 'failed', 'expired'], true)) {
                    $this->save($ref, ['state' => $status]);
                }

                return;
            }
            if (($first && $o['state'] !== 'open') || (!$first && $o['state'] !== 'active') || empty($payment['paidAt'])) {
                throw new DomainException('Reconciliation required');
            }
            $from = $until = null;
            if ($o['monthly']) {
                [$from,$until] = $this->period($o, $payment, $first);
            }
            $this->payments->settle('mollie', $uid, $invoice, $ref, $o['version'] . '.' . $o['plan'], (int) $o['plan'], (int) $o['cents'], $from, $until, 'grant:' . $invoice, 'mollie', 'paid');
            $this->save($ref, ['state' => $o['monthly'] ? 'active' : 'paid', 'deadline' => $until]);
        });
    }

    public function cancel(string $uid, string $ref): void
    {
        $this->db->transactional(function () use ($uid, $ref): void {
            $o = $this->order($ref);
            if ($o['owner'] !== $uid || !$o['subscription'] || !in_array($o['state'], ['active', 'review'], true)) {
                throw new DomainException('Not your subscription');
            }
            $path = 'customers/' . $o['customer'] . '/subscriptions/' . $o['subscription'];
            $contract = $this->api->request('GET', $path);
            if (($contract['status'] ?? null) !== 'canceled') {
                $contract = $this->api->request('DELETE', $path, [], 'cancel-' . $ref);
            }
            if (($contract['id'] ?? null) !== $o['subscription'] || ($contract['status'] ?? null) !== 'canceled') {
                throw new DomainException('Cancellation pending');
            }
            $this->save($ref, ['state' => 'canceled']);
        });
    }

    private function webhook(string $ref): array
    {
        if ($this->api->mode() === 'test' && str_ends_with((string) $this->origin, '.test')) {
            return [];
        }

        return ['webhookUrl' => $this->origin . '/webhooks/mollie/' . $ref];
    }

    private function order(string $ref): array
    {
        return $this->db->fetchAssociative("SELECT * FROM darks_checkout WHERE ref=? AND provider='mollie' AND environment=? AND purpose='creator' FOR UPDATE", [$ref, $this->api->mode()]) ?: throw new DomainException('Unknown order');
    }

    private function save(string $ref, array $fields): void
    {
        $this->db->update('darks_checkout', $fields, ['ref' => $ref]);
    }

    private function period(array $o, array $payment, bool $first): array
    {
        $ref = $o['ref'];
        $base = 'customers/' . $o['customer'] . '/subscriptions';
        $paid = new DateTimeImmutable($payment['paidAt']);
        $zone = new DateTimeZone('UTC');
        if ($first) {
            $mandate = MollieApi::id($payment['mandateId'] ?? null, 'mdt');
            $from = $paid->setTimezone($zone);
            $date = $from->modify('first day of next month');
            $start = $date->modify('+' . (min((int) $date->format('t'), (int) $from->format('j')) - 1) . ' days')->format('Y-m-d');
            if (!$o['attempted'] || new DateTimeImmutable($o['attempted']) < new DateTimeImmutable('-45 minutes')) {
                // A customer is dedicated to one checkout. Recover a lost response
                // without ever posting another subscription outside the retry window.
                $list = $this->api->request('GET', $base);
                $contracts = $list['_embedded']['subscriptions'] ?? [];
                if (count($contracts) !== 1 || isset($list['_links']['next']['href']) || ($contracts[0]['startDate'] ?? null) !== $start) {
                    throw new DomainException('Reconcile subscription');
                }
                $contract = $contracts[0];
            } else {
                $contract = $this->api->request('POST', $base, ['amount' => MollieApi::amount((int) $o['cents']), 'interval' => '1 month', 'startDate' => $start, 'description' => 'Darkwood · ' . $o['plan'] . ' Darks / month', 'mandateId' => $mandate, 'metadata' => ['order' => $ref], ...$this->webhook($ref)], 'subscription-' . $ref);
            }
            $id = MollieApi::id($contract['id'] ?? null, 'sub');
            $this->save($ref, ['subscription' => $id]);
        } else {
            $id = $o['subscription'];
            $from = new DateTimeImmutable($o['deadline']);
            $contract = $this->api->request('GET', $base . '/' . $id);
        }
        if (($contract['id'] ?? null) !== $id || ($contract['metadata']['order'] ?? null) !== $ref || ($contract['interval'] ?? null) !== '1 month'
            || ($contract['amount']['currency'] ?? null) !== 'EUR' || ($contract['amount']['value'] ?? null) !== MollieApi::amount((int) $o['cents'])['value']
            || !in_array($contract['status'] ?? null, ['active', 'pending'], true)) {
            throw new DomainException('Contract mismatch');
        }
        $next = $contract['nextPaymentDate'] ?? ($first ? $contract['startDate'] ?? null : null);
        if (!is_string($next) || !preg_match('/^\d{4}-\d\d-\d\d$/D', $next) || $paid < $from || $paid > new DateTimeImmutable()) {
            throw new DomainException('Billing dates missing');
        }
        $until = new DateTimeImmutable($next, $zone);
        if ($until->format('Y-m-d') !== $next || $paid >= $until) {
            throw new DomainException('Invalid billing date');
        }

        return Payments::period($from->format('c'), $until->format('c'), new DateTimeImmutable());
    }
}
