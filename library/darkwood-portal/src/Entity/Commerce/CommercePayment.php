<?php

declare(strict_types=1);

namespace App\Entity\Commerce;

use Doctrine\ORM\Mapping as ORM;
use Override;
use Sylius\Component\Payment\Model\Payment;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_commerce_payment')]
class CommercePayment extends Payment
{
    #[ORM\Id]
    #[ORM\Column(name: 'order_number', length: 64)]
    public string $orderNumber;
    #[ORM\Column(name: 'refunded', type: 'integer')]
    public int $refunded;
    #[ORM\Column(name: 'currency', length: 3)]
    #[Override]
    protected $currencyCode;
    #[ORM\Column(name: 'amount', type: 'integer')]
    #[Override]
    protected $amount;
    #[ORM\Column(name: 'state', length: 24)]
    #[Override]
    protected $state;

    public function getId(): ?string
    {
        return $this->orderNumber;
    }
}
