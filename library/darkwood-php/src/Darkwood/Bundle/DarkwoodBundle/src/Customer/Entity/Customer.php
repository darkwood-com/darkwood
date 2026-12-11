<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Customer\Entity;

use Doctrine\ORM\Mapping as ORM;
use Symfony\Component\Uid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'darkwood_bundle_customer')]
class Customer
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\Column(length: 36, unique: true)]
    private string $uid;

    #[ORM\Column(length: 255, unique: true)]
    private string $email;

    public function __construct(string $email)
    {
        $this->uid = Uuid::v7()->toRfc4122();
        $this->email = self::normalizeEmail($email);
    }

    public static function normalizeEmail(string $email): string
    {
        return strtolower(trim($email));
    }

    public function getId(): ?int
    {
        return $this->id;
    }

    public function getUid(): string
    {
        return $this->uid;
    }

    public function getEmail(): string
    {
        return $this->email;
    }
}
