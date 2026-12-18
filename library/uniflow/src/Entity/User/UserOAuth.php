<?php

declare(strict_types=1);

namespace App\Entity\User;

use Doctrine\ORM\Mapping as ORM;

#[ORM\Entity]
#[ORM\Table(name: 'uniflow_user_oauth')]
#[ORM\UniqueConstraint(name: 'oauth_provider_identifier', columns: ['provider', 'identifier'])]
class UserOAuth
{
    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne(inversedBy: 'oauth')]
    private ?UniflowUser $user = null;

    #[ORM\Column]
    private string $provider;

    #[ORM\Column]
    private string $identifier;

    public function getUser(): ?UniflowUser
    {
        return $this->user;
    }

    public function setUser(UniflowUser $user): void
    {
        $this->user = $user;
    }

    public function getProvider(): string
    {
        return $this->provider;
    }

    public function setProvider(string $provider): void
    {
        $this->provider = $provider;
    }

    public function getIdentifier(): string
    {
        return $this->identifier;
    }

    public function setIdentifier(string $identifier): void
    {
        $this->identifier = $identifier;
    }
}
