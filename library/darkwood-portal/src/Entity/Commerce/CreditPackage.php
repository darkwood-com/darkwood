<?php

declare(strict_types=1);

namespace App\Entity\Commerce;

use Doctrine\ORM\Mapping as ORM;
use Override;
use Sylius\Component\Product\Model\ProductVariant;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_credit_package')]
class CreditPackage extends ProductVariant
{
    #[ORM\Column(name: 'units', type: 'integer')]
    public int $units;
    #[ORM\Column(name: 'price', type: 'integer')]
    public int $price;
    #[ORM\Id]
    #[ORM\Column(name: 'sku', length: 64)]
    #[Override]
    protected $code;
    #[ORM\Column(name: 'enabled', type: 'boolean')]
    #[Override]
    protected $enabled;

    public function getId(): ?string
    {
        return $this->code;
    }
}
