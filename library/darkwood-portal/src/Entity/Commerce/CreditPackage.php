<?php

declare(strict_types=1);

namespace App\Entity\Commerce;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_credit_package')]
class CreditPackage
{
    #[ORM\Id]
    #[ORM\Column(length: 64)]
    public string $sku;

    #[ORM\Column()]
    public int $units;

    #[ORM\Column()]
    public int $price;

    #[ORM\Column()]
    public bool $enabled;
}
