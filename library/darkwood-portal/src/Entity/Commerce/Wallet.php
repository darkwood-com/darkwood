<?php

declare(strict_types=1);

namespace App\Entity\Commerce;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_wallet')]
class Wallet
{
    #[ORM\Id]
    #[ORM\Column(length: 36)]
    public string $owner;

    #[ORM\Column()]
    public DateTimeImmutable $created;
}
