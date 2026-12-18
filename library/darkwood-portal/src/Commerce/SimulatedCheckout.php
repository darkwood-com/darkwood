<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Entity\CommerceOffer;
use Doctrine\DBAL\Connection;
use DomainException;

use function in_array;

/** No HTTP webhook. Trusted fixture events only. Amounts in EUR cents, refunds cumulative. */
final readonly class SimulatedCheckout
{
    public function __construct(private Connection $db, private CreditLedger $ledger) {}

    public function order(string $owner, string $sku, string $number): void
    {
        $this->guard();
        $pack = $this->db->fetchAssociative('SELECT * FROM darkwood_portal_credit_package WHERE sku=? AND enabled', [$sku]);
        if (!$pack) {
            throw new DomainException('Unknown package');
        }
        $models = (new CommerceOffer('credit', $sku, 'demo', 'EUR', (int) $pack['price']))->preview();
        $models['order']->setNumber($number);
        $this->db->executeStatement("INSERT INTO darkwood_portal_commerce_order(number,owner,sku,units,amount,currency,state,refunded,created) VALUES(?,?,?,?,?,?,'pending',0,now()) ON CONFLICT DO NOTHING", [$number, $owner, $sku, $pack['units'], $models['payment']->getAmount(), $models['payment']->getCurrencyCode()]);
        if (!$this->db->fetchOne('SELECT 1 FROM darkwood_portal_commerce_order WHERE number=? AND owner=? AND sku=?', [$number, $owner, $sku])) {
            throw new DomainException('Order conflict');
        }
    }

    public function receive(string $reference, string $number, string $outcome, int $amount): void
    {
        $this->guard();
        if (!in_array($outcome, ['paid', 'refund', 'cancelled', 'refused'], true) || $amount < 1) {
            throw new DomainException('Invalid event');
        }
        $params = [$reference, $number, $outcome, $amount];
        $this->db->executeStatement('INSERT INTO darkwood_portal_commerce_notification(reference,order_number,outcome,amount,processed,created) VALUES(?,?,?,?,false,now()) ON CONFLICT DO NOTHING', $params);
        if (!$this->db->fetchOne('SELECT 1 FROM darkwood_portal_commerce_notification WHERE reference=? AND order_number=? AND outcome=? AND amount=?', $params)) {
            throw new DomainException('Event conflict');
        }
    }

    public function process(string $reference): bool
    {
        $this->guard();

        return $this->db->transactional(function (Connection $db) use ($reference): bool {
            $e = $db->fetchAssociative('SELECT * FROM darkwood_portal_commerce_notification WHERE reference=? FOR UPDATE', [$reference]);
            if (!$e || $e['processed']) {
                return false;
            }
            $n = $e['order_number'];
            $o = $db->fetchAssociative('SELECT * FROM darkwood_portal_commerce_order WHERE number=? FOR UPDATE', [$n]);
            if (!$o) {
                return false;
            }
            $state = $o['state'];
            $r = (int) $o['refunded'];
            $a = (int) $e['amount'];
            $total = (int) $o['amount'];
            $u = (int) $o['units'];
            if ($a > $total || ($e['outcome'] !== 'refund' && $a !== $total)) {
                throw new DomainException('Amount mismatch');
            }
            if ($e['outcome'] === 'paid') {
                if (in_array($state, ['cancelled', 'refused'], true)) {
                    return false;
                }
                if ($state === 'pending') {
                    $this->ledger->post($o['owner'], 'sale:' . $n, 'grant', $u);
                    $state = 'paid';
                }
            } elseif ($e['outcome'] === 'refund') {
                if (!in_array($state, ['paid', 'partial', 'refunded'], true)) {
                    return false;
                }
                if ($a > $r) {
                    $delta = intdiv($u * $a, $total) - intdiv($u * $r, $total);
                    if ($delta > 0) {
                        $this->ledger->post($o['owner'], 'refund:' . $n . ':' . $a, 'refund', $delta, 'sale:' . $n);
                    }
                    $r = $a;
                    $state = $r === $total ? 'refunded' : 'partial';
                }
            } elseif ($state === 'pending') {
                $state = $e['outcome'];
            }
            $db->executeStatement('UPDATE darkwood_portal_commerce_order SET state=?,refunded=? WHERE number=?', [$state, $r, $n]);
            $db->executeStatement('UPDATE darkwood_portal_commerce_notification SET processed=true WHERE reference=?', [$reference]);

            return true;
        });
    }

    private function guard(): void
    {
        if (getenv('PORTAL_FAKE_COMMERCE') !== '1' || !str_ends_with((string) $this->db->fetchOne('SELECT current_database()'), '_demo')) {
            throw new DomainException('Demo only');
        }
    }
}
