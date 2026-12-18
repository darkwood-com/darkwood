<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Entity\Commerce\CommerceOrder;
use App\Entity\Commerce\CommercePayment;
use App\Entity\Commerce\CommerceProduct;
use App\Entity\Commerce\CreditPackage;
use Doctrine\DBAL\Connection;
use DomainException;
use Sylius\Component\Order\Model\OrderItem;
use Sylius\Component\Order\Model\OrderItemUnit;
use Sylius\Component\Payment\Model\PaymentInterface;

use function in_array;

/** No HTTP webhook. Trusted fixture events only. Amounts in EUR cents, refunds cumulative. */
final readonly class SimulatedCheckout
{
    public function __construct(private Connection $db, private CreditLedger $ledger) {}

    public function order(string $owner, string $sku, string $number): void
    {
        $this->guard();
        $this->db->transactional(static function (Connection $db) use ($owner, $sku, $number): void {
            $db->executeStatement('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['order:' . $number]);
            $previous = $db->fetchAssociative('SELECT owner,sku FROM darkwood_portal_commerce_order WHERE number=?', [$number]);
            if ($previous) {
                if ($previous['owner'] !== $owner || $previous['sku'] !== $sku) {
                    throw new DomainException('Order conflict');
                }

                return;
            }
            $pack = $db->fetchAssociative("SELECT p.* FROM darkwood_portal_credit_package p JOIN darkwood_portal_commerce_product c ON c.code='credit' WHERE p.sku=? AND p.enabled AND c.enabled FOR SHARE", [$sku]);
            if (!$pack) {
                throw new DomainException('Unavailable package');
            }
            $product = new CommerceProduct();
            $product->setCode('credit');
            $variant = new CreditPackage();
            $variant->setCode($sku);
            $variant->units = (int) $pack['units'];
            $variant->price = (int) $pack['price'];
            $product->addVariant($variant);
            $order = new CommerceOrder();
            $order->setNumber($number);
            $order->setState('pending');
            $line = new OrderItem();
            $line->setUnitPrice($variant->price);
            new OrderItemUnit($line);
            $order->addItem($line);
            $order->completeCheckout();
            $payment = new CommercePayment();
            $payment->setAmount($order->getTotal());
            $payment->setCurrencyCode('EUR');
            $payment->setState(PaymentInterface::STATE_NEW);
            $db->executeStatement('INSERT INTO darkwood_portal_commerce_order(number,owner,sku,units,amount,currency,state,refunded,created) VALUES(?,?,?,?,?,?,?,0,now())', [$order->getNumber(), $owner, $variant->getCode(), $variant->units, $order->getTotal(), $payment->getCurrencyCode(), $order->getState()]);
            $db->executeStatement('INSERT INTO darkwood_portal_commerce_payment(order_number,currency,amount,state,refunded) VALUES(?,?,?,?,0)', [$number, $payment->getCurrencyCode(), $payment->getAmount(), $payment->getState()]);
        });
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
            $payment = $db->fetchAssociative('SELECT * FROM darkwood_portal_commerce_payment WHERE order_number=? FOR UPDATE', [$n]);
            if (!$payment || $payment['amount'] !== $o['amount'] || $payment['currency'] !== $o['currency'] || $payment['refunded'] !== $o['refunded']) {
                throw new DomainException('Payment mismatch');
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
            $paymentState = match ($state) {
                'paid','partial' => PaymentInterface::STATE_COMPLETED,
                'refunded' => PaymentInterface::STATE_REFUNDED,
                'cancelled' => PaymentInterface::STATE_CANCELLED,
                'refused' => PaymentInterface::STATE_FAILED,
                default => throw new DomainException('Unexpected state')
            };
            $db->executeStatement('UPDATE darkwood_portal_commerce_payment SET state=?,refunded=? WHERE order_number=?', [$paymentState, $r, $n]);
            $db->executeStatement('UPDATE darkwood_portal_commerce_order SET state=?,refunded=? WHERE number=?', [$state, $r, $n]);
            $db->executeStatement('UPDATE darkwood_portal_commerce_notification SET processed=true WHERE reference=?', [$reference]);

            return true;
        });
    }

    public function recover(): int
    {
        $this->guard();
        $count = 0;
        foreach ($this->db->fetchFirstColumn('SELECT reference FROM darkwood_portal_commerce_notification WHERE NOT processed ORDER BY created,reference') as $reference) {
            try {
                $count += (int) $this->process($reference);
            } catch (DomainException) {
                continue;
            }
        }

        return $count;
    }

    private function guard(): void
    {
        if (getenv('PORTAL_FAKE_COMMERCE') !== '1' || !in_array($this->db->fetchOne('SELECT current_database()'), ['portal_demo', 'p3_demo'], true)) {
            throw new DomainException('Demo only');
        }
    }
}
