<?php

declare(strict_types=1);

namespace App\Repository\User;

use App\Entity\User\UniflowUser as User;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

use function count;

/**
 * @extends ServiceEntityRepository<User>
 *
 * @method null|User findOneByEmail(string $email)
 */
class UniflowUserRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, User::class);
    }

    public function findOneByUsername(string $username): ?User
    {
        $matches = $this->findBy(['username' => $username], limit: 2);

        return 1 === count($matches) ? $matches[0] : null;
    }

    public function findOneByUidOrUsername(string $uidOrUsername): ?User
    {
        if ('' === $uidOrUsername) {
            return null;
        }

        return $this->findOneBy(['uid' => $uidOrUsername]) ?? $this->findOneByUsername($uidOrUsername);
    }

    public function findLogin(string $identifier): ?User
    {
        if ('' === $identifier) {
            return null;
        }

        // Historical display names can be shared. Never select an arbitrary account.
        $matches = $this->createQueryBuilder('u')
            ->where('u.username = :login OR u.emailCanonical = :email OR u.uid = :login')
            ->setParameter('login', $identifier)
            ->setParameter('email', mb_strtolower($identifier))
            ->setMaxResults(2)
            ->getQuery()
            ->getResult()
        ;

        return 1 === count($matches) ? $matches[0] : null;
    }
}
