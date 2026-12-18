<?php

declare(strict_types=1);

namespace App\Entity\Commerce;

use Doctrine\ORM\Mapping as ORM;
use Override;
use Sylius\Component\Product\Model\Product;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_commerce_product')]
class CommerceProduct extends Product
{
    #[ORM\Column(name: 'translations_json', type: 'json')]
    public array $labels;
    #[ORM\Column(name: 'media', type: 'json')]
    public array $media;
    #[ORM\Id]
    #[ORM\Column(name: 'code', length: 255)]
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
