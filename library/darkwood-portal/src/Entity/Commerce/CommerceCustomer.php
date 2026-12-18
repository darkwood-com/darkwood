<?php

declare(strict_types=1);

namespace App\Entity\Commerce;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_commerce_customer')]
class CommerceCustomer
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    public string $owner;

    #[ORM\Column(length: 64, unique: true)]
    public string $legacyKey;

    #[ORM\Column()]
    public DateTimeImmutable $created;
}
