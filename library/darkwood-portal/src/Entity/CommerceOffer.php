<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;
use InvalidArgumentException;
use Sylius\Component\Order\Model\Order;
use Sylius\Component\Order\Model\OrderItem;
use Sylius\Component\Order\Model\OrderItemUnit;
use Sylius\Component\Payment\Model\Payment;
use Sylius\Component\Product\Model\Product;
use Sylius\Component\Product\Model\ProductVariant;

/** Internal catalog. Deliberately no ApiResource, checkout or gateway. */
#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_commerce_offer')]
class CommerceOffer
{
    public function __construct(
        #[ORM\Column(length: 255)]
        private readonly string $productCode,
        #[ORM\Id, ORM\Column(length: 255)]
        private readonly string $variantCode,
        #[ORM\Id, ORM\Column(length: 255)]
        private readonly string $channelCode,
        #[ORM\Column(length: 3)]
        private readonly string $currency,
        #[ORM\Column]
        private readonly int $price,
    ) {
        if ($price < 0 || !preg_match('/^[A-Z]{3}$/D', $currency) || '' === trim($variantCode) || '' === trim($productCode) || '' === trim($channelCode)) {
            throw new InvalidArgumentException('Invalid catalog offer.');
        }
    }

    /** @return array{product: Product, order: Order, payment: Payment} */
    public function preview(): array
    {
        $product = new Product();
        $product->setCode($this->productCode);
        $product->disable();
        $variant = new ProductVariant();
        $variant->setCode($this->variantCode);
        $product->addVariant($variant);
        $order = new Order();
        $item = new OrderItem();
        $item->setUnitPrice($this->price);
        new OrderItemUnit($item);
        $order->addItem($item);
        $payment = new Payment();
        $payment->setCurrencyCode($this->currency);
        $payment->setAmount($order->getTotal());

        return ['product' => $product, 'order' => $order, 'payment' => $payment];
    }
}
