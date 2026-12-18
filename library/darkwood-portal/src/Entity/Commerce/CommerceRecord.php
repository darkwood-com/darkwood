<?php

declare(strict_types=1);

namespace App\Entity\Commerce;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_portal_commerce_record')]
class CommerceRecord
{
    #[ORM\Id]
    #[ORM\Column(length: 96)]
    public string $origin;

    #[ORM\Id]
    #[ORM\Column(length: 128)]
    public string $legacyKey;

    /** @var array<string,mixed> */
    #[ORM\Column(type: 'jsonb')]
    public array $payload;

    #[ORM\Column(length: 64)]
    public string $checksum;

    #[ORM\Column()]
    public DateTimeImmutable $created;
}
