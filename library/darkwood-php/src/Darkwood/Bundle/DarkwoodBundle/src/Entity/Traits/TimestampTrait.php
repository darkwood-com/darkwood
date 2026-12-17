<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Entity\Traits;

use DateTimeImmutable;
use DateTimeInterface;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Gedmo\Mapping\Annotation as Gedmo;

/**
 * Trait TimestampTrait.
 */
trait TimestampTrait
{
    #[Gedmo\Timestampable(on: 'create')]
    #[ORM\Column(name: 'created', type: Types::DATETIME_IMMUTABLE, nullable: false)]
    protected ?DateTimeInterface $created = null;

    #[Gedmo\Timestampable(on: 'update')]
    #[ORM\Column(name: 'updated', type: Types::DATETIME_IMMUTABLE, nullable: false)]
    protected ?DateTimeInterface $updated = null;

    /**
     * Set created.
     */
    public function setCreated(DateTimeInterface $created): self
    {
        $this->created = DateTimeImmutable::createFromInterface($created);

        return $this;
    }

    /**
     * Get created.
     */
    public function getCreated(): ?DateTimeInterface
    {
        return $this->created;
    }

    /**
     * Set updated.
     */
    public function setUpdated(DateTimeInterface $updated): self
    {
        $this->updated = DateTimeImmutable::createFromInterface($updated);

        return $this;
    }

    /**
     * Get updated.
     */
    public function getUpdated(): ?DateTimeInterface
    {
        return $this->updated;
    }
}
