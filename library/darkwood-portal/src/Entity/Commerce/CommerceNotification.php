<?php

declare(strict_types=1);

namespace App\Entity\Commerce;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_commerce_notification')]
class CommerceNotification
{
    #[ORM\Id]
    #[ORM\Column(length: 128)]
    public string $reference;

    #[ORM\Column(length: 64)]
    public string $orderNumber;

    #[ORM\Column(length: 24)]
    public string $outcome;

    #[ORM\Column()]
    public int $amount;

    #[ORM\Column()]
    public bool $processed;

    #[ORM\Column()]
    public DateTimeImmutable $created;
}
