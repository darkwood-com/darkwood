<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Landing\Entity;

use Darkwood\Bundle\DarkwoodBundle\Entity\Traits\TimestampTrait;
use DateTime;
use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_bundle_landing_subscription')]
#[ORM\UniqueConstraint(name: 'dw_landing_subscription_customer', columns: ['landing_uid', 'customer_uid'])]
#[ORM\UniqueConstraint(name: 'dw_landing_subscription_confirmation', columns: ['confirmation_hash'])]
#[ORM\UniqueConstraint(name: 'dw_landing_subscription_nonce', columns: ['unsubscribe_nonce'])]
final class LandingSubscription
{
    use TimestampTrait;

    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $confirmationHash = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $confirmedAt = null;

    #[ORM\Column(length: 64)]
    private string $unsubscribeNonce;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'landing_uid', referencedColumnName: 'uid', nullable: false)]
        public readonly LandingPage $landingPage,
        #[ORM\Column(length: 36)]
        public readonly string $customerUid,
    ) {}

    public function requestConfirmation(string $token, DateTimeImmutable $now): bool
    {
        // The initial request creates the row. A resend renews the token without changing created.
        $lastRequest = $this->updated ?? $this->created;
        if ($this->isActive() || ($lastRequest !== null && $lastRequest > $now->modify('-10 minutes'))) {
            return false;
        }

        $this->updated = DateTime::createFromImmutable($now);
        $this->created ??= clone $this->updated;
        $this->confirmationHash = hash('sha256', $token);
        $this->unsubscribeNonce = bin2hex(random_bytes(32));

        return true;
    }

    public function confirm(DateTimeImmutable $now): bool
    {
        if ($this->confirmationHash === null || ($this->updated ?? $this->created) < $now->modify('-48 hours')) {
            return false;
        }

        $this->confirmationHash = null;
        $this->confirmedAt = $now;
        $this->updated = DateTime::createFromImmutable($now);

        return true;
    }

    public function unsubscribe(DateTimeImmutable $now): void
    {
        if ($this->confirmedAt === null && $this->confirmationHash === null) {
            return;
        }

        $this->confirmationHash = null;
        $this->confirmedAt = null;
        $this->updated = DateTime::createFromImmutable($now);
    }

    public function isActive(): bool
    {
        return $this->confirmedAt !== null;
    }

    public function unsubscribeNonce(): string
    {
        return $this->unsubscribeNonce;
    }

    public function confirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }
}
