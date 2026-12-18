<?php

declare(strict_types=1);

namespace App\Entity\Commerce;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_credit_movement')]
class CreditMovement
{
    #[ORM\Id]
    #[ORM\Column(length: 128)]
    public string $reference;

    #[ORM\Column(length: 36)]
    public string $owner;

    #[ORM\Column(length: 12)]
    public string $bucket;

    #[ORM\Column(length: 16)]
    public string $operation;

    #[ORM\Column(length: 16)]
    public string $source;

    #[ORM\Column(length: 16)]
    public string $destination;

    #[ORM\Column()]
    public int $units;

    #[ORM\Column(length: 128, nullable: true)]
    public ?string $parent = null;

    #[ORM\Column(length: 80)]
    public string $actor;

    #[ORM\Column(length: 240)]
    public string $reason;

    #[ORM\Column(nullable: true)]
    public ?DateTimeImmutable $expires = null;

    #[ORM\Column()]
    public DateTimeImmutable $created;
}
