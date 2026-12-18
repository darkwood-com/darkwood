<?php

declare(strict_types=1);

namespace App\Entity\Commerce;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_commerce_order')]
class CommerceOrder
{
    #[ORM\Id]
    #[ORM\Column(length: 64)]
    public string $number;

    #[ORM\Column(length: 36)]
    public string $owner;

    #[ORM\Column(length: 64)]
    public string $sku;

    #[ORM\Column()]
    public int $units;

    #[ORM\Column()]
    public int $amount;

    #[ORM\Column(length: 3)]
    public string $currency;

    #[ORM\Column(length: 24)]
    public string $state;

    #[ORM\Column()]
    public int $refunded;

    #[ORM\Column()]
    public DateTimeImmutable $created;
}
