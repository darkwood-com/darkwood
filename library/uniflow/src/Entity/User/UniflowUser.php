<?php

declare(strict_types=1);

namespace App\Entity\User;

use App\Entity\Folder;
use App\Entity\Program;
use App\Entity\Traits\UidTrait;
use App\Repository\User\UniflowUserRepository;
use DateTime;
use Doctrine\Common\Collections\ArrayCollection;
use Doctrine\Common\Collections\Collection;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\UserInterface;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity(repositoryClass: UniflowUserRepository::class)]
#[ORM\Table(name: 'uniflow_user')]
#[ORM\UniqueConstraint(name: 'uniq_shop_user_darkwood_uid', columns: ['darkwood_uid'])]
class UniflowUser implements UserInterface, PasswordAuthenticatedUserInterface
{
    use UidTrait;

    #[ORM\Column(type: Types::STRING, length: 255, nullable: true)]
    protected ?string $apiKey = null;

    /**
     * @var Collection<int, Program>
     */
    #[ORM\OneToMany(targetEntity: Program::class, mappedBy: 'user', cascade: ['persist'])]
    protected Collection $programs;

    /**
     * @var Collection<int, Folder>
     */
    #[ORM\OneToMany(targetEntity: Folder::class, mappedBy: 'user', cascade: ['persist'])]
    protected Collection $folders;

    #[ORM\Id, ORM\GeneratedValue, ORM\Column]
    private ?int $id = null;

    /** @var list<string> */
    #[ORM\Column(type: 'jsonb')]
    private array $roles = [];

    /** @var Collection<int, UserOAuth> */
    #[ORM\OneToMany(targetEntity: UserOAuth::class, mappedBy: 'user')]
    private Collection $oauth;

    #[ORM\Column(name: 'username', nullable: true)]
    private ?string $username = null;

    #[ORM\Column(name: 'username_canonical', unique: true, nullable: true)]
    private ?string $usernameCanonical = null;

    #[ORM\Column(name: 'enabled')]
    private bool $enabled = false;

    #[ORM\Column(name: 'password', nullable: true)]
    private ?string $password = null;

    #[ORM\Column(name: 'last_login', nullable: true)]
    private ?DateTime $lastLogin = null;

    #[ORM\Column(name: 'password_reset_token', nullable: true)]
    private ?string $passwordResetToken = null;

    #[ORM\Column(name: 'password_requested_at', nullable: true)]
    private ?DateTime $passwordRequestedAt = null;

    #[ORM\Column(name: 'email_verification_token', nullable: true)]
    private ?string $emailVerificationToken = null;

    #[ORM\Column(name: 'verified_at', nullable: true)]
    private ?DateTime $verifiedAt = null;

    #[ORM\Column(name: 'email', nullable: true)]
    private ?string $email = null;

    #[ORM\Column(name: 'email_canonical', unique: true, nullable: true)]
    private ?string $emailCanonical = null;

    #[ORM\Column(name: 'created_at')]
    private DateTime $createdAt;

    #[ORM\Column(name: 'updated_at', nullable: true)]
    private ?DateTime $updatedAt = null;

    #[ORM\Column(name: 'first_name', nullable: true)]
    private ?string $firstName = null;

    #[ORM\Column(name: 'last_name', nullable: true)]
    private ?string $lastName = null;

    #[ORM\Column(name: 'darkwood_uid', length: 36, nullable: true)]
    private ?string $darkwoodUid = null;

    public function __construct()
    {
        $this->oauth = new ArrayCollection();
        $this->createdAt = new DateTime();
        $this->setUid(Uuid::v7()->toString());

        $this->programs = new ArrayCollection();
        $this->folders = new ArrayCollection();
    }

    public function getOAuthAccount(string $provider): ?UserOAuth
    {
        foreach ($this->oauth as $link) {
            if ($link->getProvider() === $provider) {
                return $link;
            }
        }

        return null;
    }

    public function addOAuthAccount(UserOAuth $link): void
    {
        $link->setUser($this);
        $this->oauth->add($link);
    }

    public function addRole(string $role): void
    {
        $this->roles[] = $role;
    }

    public function isVerified(): bool
    {
        return $this->verifiedAt instanceof DateTime;
    }

    public function getUsername(): ?string
    {
        return $this->username;
    }

    public function setUsername(?string $value): self
    {
        $this->username = $value;
        $this->usernameCanonical = null === $value ? null : mb_strtolower($value);

        return $this;
    }

    public function getUsernameCanonical(): ?string
    {
        return $this->usernameCanonical;
    }

    public function setUsernameCanonical(?string $value): self
    {
        $this->usernameCanonical = $value;

        return $this;
    }

    public function isEnabled(): bool
    {
        return $this->enabled;
    }

    public function setEnabled(bool $value): self
    {
        $this->enabled = $value;

        return $this;
    }

    public function getPassword(): ?string
    {
        return $this->password;
    }

    public function setPassword(?string $value): self
    {
        $this->password = $value;

        return $this;
    }

    public function getLastLogin(): ?DateTime
    {
        return $this->lastLogin;
    }

    public function setLastLogin(?DateTime $value): self
    {
        $this->lastLogin = $value;

        return $this;
    }

    public function getPasswordResetToken(): ?string
    {
        return $this->passwordResetToken;
    }

    public function setPasswordResetToken(?string $value): self
    {
        $this->passwordResetToken = $value;

        return $this;
    }

    public function getPasswordRequestedAt(): ?DateTime
    {
        return $this->passwordRequestedAt;
    }

    public function setPasswordRequestedAt(?DateTime $value): self
    {
        $this->passwordRequestedAt = $value;

        return $this;
    }

    public function getEmailVerificationToken(): ?string
    {
        return $this->emailVerificationToken;
    }

    public function setEmailVerificationToken(?string $value): self
    {
        $this->emailVerificationToken = $value;

        return $this;
    }

    public function getVerifiedAt(): ?DateTime
    {
        return $this->verifiedAt;
    }

    public function setVerifiedAt(?DateTime $value): self
    {
        $this->verifiedAt = $value;

        return $this;
    }

    public function getEmail(): ?string
    {
        return $this->email;
    }

    public function setEmail(?string $value): self
    {
        $this->email = $value;
        $this->emailCanonical = null === $value ? null : mb_strtolower($value);

        return $this;
    }

    public function getEmailCanonical(): ?string
    {
        return $this->emailCanonical;
    }

    public function setEmailCanonical(?string $value): self
    {
        $this->emailCanonical = $value;

        return $this;
    }

    public function getCreatedAt(): DateTime
    {
        return $this->createdAt;
    }

    public function setCreatedAt(DateTime $value): self
    {
        $this->createdAt = $value;

        return $this;
    }

    public function getUpdatedAt(): ?DateTime
    {
        return $this->updatedAt;
    }

    public function setUpdatedAt(?DateTime $value): self
    {
        $this->updatedAt = $value;

        return $this;
    }

    public function getFirstName(): ?string
    {
        return $this->firstName;
    }

    public function setFirstName(?string $value): self
    {
        $this->firstName = $value;

        return $this;
    }

    public function getLastName(): ?string
    {
        return $this->lastName;
    }

    public function setLastName(?string $value): self
    {
        $this->lastName = $value;

        return $this;
    }

    public function getSalt(): null
    {
        return null;
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUserIdentifier(): string
    {
        return $this->getUsername() ?: ($this->getEmailCanonical() ?? $this->getUid());
    }

    public function getDarkwoodUid(): ?string
    {
        return $this->darkwoodUid;
    }

    public function setDarkwoodUid(?string $darkwoodUid): self
    {
        $this->darkwoodUid = $darkwoodUid;

        return $this;
    }

    public function getApiKey(): ?string
    {
        return $this->apiKey;
    }

    public function setApiKey(?string $apiKey): self
    {
        $this->apiKey = $apiKey;

        return $this;
    }

    public function addProgram(Program $program): self
    {
        $this->programs->add($program);
        $program->setUser($this);

        return $this;
    }

    public function removeProgram(Program $program): self
    {
        $this->programs->removeElement($program);

        return $this;
    }

    public function getPrograms(): Collection
    {
        return $this->programs;
    }

    public function addFolder(Folder $folder): self
    {
        $this->folders->add($folder);
        $folder->setUser($this);

        return $this;
    }

    public function removeFolder(Folder $folder): self
    {
        $this->folders->removeElement($folder);

        return $this;
    }

    public function getFolders(): Collection
    {
        return $this->folders;
    }

    public function getRoles(): array
    {
        $roles = $this->roles;

        if ($roles === []) {
            $roles[] = 'ROLE_USER';
        }

        return array_unique($roles);
    }

    public function setRoles(array $roles): self
    {
        $this->roles = $roles;

        return $this;
    }

    public function getJwtUsername(): string
    {
        return $this->getUsername() ?? $this->getUid();
    }
}
