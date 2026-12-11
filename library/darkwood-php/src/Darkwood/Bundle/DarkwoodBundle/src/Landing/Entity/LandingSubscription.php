<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Landing\Entity;

use DateTimeImmutable;
use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_bundle_landing_subscription')]
#[ORM\UniqueConstraint(name: 'dw_landing_subscription_customer', columns: ['landing_slug', 'customer_uid'])]
#[ORM\UniqueConstraint(name: 'dw_landing_subscription_confirmation', columns: ['confirmation_hash'])]
#[ORM\UniqueConstraint(name: 'dw_landing_subscription_nonce', columns: ['unsubscribe_nonce'])]
final class LandingSubscription
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 64, nullable: true)]
    private ?string $confirmationHash = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $confirmedAt = null;

    #[ORM\Column(nullable: true)]
    private ?DateTimeImmutable $unsubscribedAt = null;

    #[ORM\Column(length: 64)]
    private string $unsubscribeNonce;

    #[ORM\Column]
    private DateTimeImmutable $requestedAt;

    #[ORM\Column(length: 80)]
    private string $consentVersion;

    public function __construct(
        #[ORM\ManyToOne]
        #[ORM\JoinColumn(name: 'landing_slug', referencedColumnName: 'slug', nullable: false)]
        public readonly LandingPage $landingPage,
        #[ORM\Column(length: 36)]
        public readonly string $customerUid,
    ) {}

    public function requestConfirmation(string $token, DateTimeImmutable $now): bool
    {
        if ($this->isActive() || (isset($this->requestedAt) && $this->requestedAt > $now->modify('-10 minutes'))) {
            return false;
        }

        $this->requestedAt = $now;
        $this->confirmationHash = hash('sha256', $token);
        $this->unsubscribeNonce = bin2hex(random_bytes(32));
        $this->consentVersion = $this->landingPage->consentVersion;

        return true;
    }

    public function confirm(DateTimeImmutable $now): bool
    {
        if ($this->confirmationHash === null || $this->requestedAt < $now->modify('-48 hours')) {
            return false;
        }

        $this->confirmationHash = null;
        $this->confirmedAt = $now;
        $this->unsubscribedAt = null;

        return true;
    }

    public function unsubscribe(DateTimeImmutable $now): void
    {
        $this->confirmationHash = null;
        $this->unsubscribedAt ??= $now;
    }

    public function isActive(): bool
    {
        return $this->confirmedAt !== null && $this->unsubscribedAt === null;
    }

    public function unsubscribeNonce(): string
    {
        return $this->unsubscribeNonce;
    }

    public function confirmedAt(): ?DateTimeImmutable
    {
        return $this->confirmedAt;
    }

    public function consentVersion(): string
    {
        return $this->consentVersion;
    }
}
