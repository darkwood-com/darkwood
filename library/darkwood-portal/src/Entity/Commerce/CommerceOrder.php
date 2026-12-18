<?php

declare(strict_types=1);

namespace App\Entity\Commerce;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;
use Override;
use Sylius\Component\Order\Model\Order;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_commerce_order')]
class CommerceOrder extends Order
{
    #[ORM\Column(name: 'owner', length: 36)]
    public string $owner;
    #[ORM\Column(name: 'sku', length: 64)]
    public string $sku;
    #[ORM\Column(name: 'units', type: 'integer')]
    public int $units;
    #[ORM\Column(name: 'currency', length: 3)]
    public string $currency;
    #[ORM\Column(name: 'refunded', type: 'integer')]
    public int $refunded;
    #[ORM\Column(name: 'created', type: 'datetime_immutable')]
    public DateTimeImmutable $created;
    #[ORM\Id]
    #[ORM\Column(name: 'number', length: 64)]
    #[Override]
    protected $number;
    #[ORM\Column(name: 'amount', type: 'integer')]
    #[Override]
    protected $total;
    #[ORM\Column(name: 'state', length: 24)]
    #[Override]
    protected $state;

    public function getId(): ?string
    {
        return $this->number;
    }
}
