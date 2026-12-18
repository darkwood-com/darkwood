<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\User;
use Darkwood\Bundle\DarkwoodBundle\Customer\Customers;
use Darkwood\Bundle\DarkwoodBundle\Customer\Entity\Customer;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;
use Symfony\Bridge\Doctrine\Security\User\UserLoaderInterface;
use Symfony\Component\Security\Core\Exception\UnsupportedUserException;
use Symfony\Component\Security\Core\User\PasswordAuthenticatedUserInterface;
use Symfony\Component\Security\Core\User\PasswordUpgraderInterface;
use Symfony\Component\Security\Core\User\UserInterface;

use function sprintf;

/**
 * @method null|User find($id, $lockMode = null, $lockVersion = null)
 * @method null|User findOneBy(array $criteria, array $orderBy = null)
 * @method User[]    findAll()
 * @method User[]    findBy(array $criteria, array $orderBy = null, $limit = null, $offset = null)
 *
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\User>
 */
class UserRepository extends ServiceEntityRepository implements PasswordUpgraderInterface, UserLoaderInterface
{
    public function __construct(ManagerRegistry $registry, private readonly Customers $customers)
    {
        parent::__construct($registry, User::class);
    }

    /**
     * Used to upgrade (rehash) the user's password automatically over time.
     */
    public function upgradePassword(PasswordAuthenticatedUserInterface $user, string $newHashedPassword): void
    {
        if (!$user instanceof User) {
            throw new UnsupportedUserException(sprintf('Instances of "%s" are not supported.', $user::class));
        }

        $user->setPassword($newHashedPassword);
        $this->getEntityManager()->persist($user);
        $this->getEntityManager()->flush();
    }

    public function loadUserByIdentifier(string $usernameOrEmail): ?UserInterface
    {
        return $this->findOneBy(['username' => $usernameOrEmail]) ?? $this->findOneByEmail($usernameOrEmail);
    }

    public function findOneByEmail(string $email): ?User
    {
        return $this->createQueryBuilder('u')
            ->leftJoin('u.customer', 'customer')
            ->leftJoin('u.pendingCustomer', 'pendingCustomer')
            ->where('customer.email = :email OR pendingCustomer.email = :email')
            ->setParameter('email', Customer::normalizeEmail($email))
            ->getQuery()
            ->getOneOrNullResult()
        ;
    }

    public function save(User $user): void
    {
        $this->getEntityManager()->wrapInTransaction(function () use ($user): void {
            if (null !== $email = $user->getSubmittedEmail()) {
                $customer = $this->customers->findOrCreate($email);
                $user->assignEmailCustomer($this->getEntityManager()->getReference(Customer::class, $customer['uid']));
            }
            $this->getEntityManager()->persist($user);
        });
    }

    public function findOneByUuid(string $uuid): ?User
    {
        return $this->findOneBy(['uuid' => $uuid]);
    }

    /**
     * Get all user query, using for pagination.
     *
     * @param array $filters
     */
    public function queryForSearch($filters = []): mixed
    {
        $qb = $this->createQueryBuilder('u')->select('u')->orderBy('u.lastname');
        foreach ($filters as $key => $filter) {
            if ('email' === $key) {
                $qb->leftJoin('u.customer', 'customer')
                    ->leftJoin('u.pendingCustomer', 'pendingCustomer')
                    ->andWhere('COALESCE(customer.email, pendingCustomer.email) LIKE :email')
                ;
            } else {
                $qb->andWhere('u.' . $key . ' LIKE :' . $key);
            }
            $qb->setParameter($key, '%' . $filter . '%');
        }

        return $qb->getQuery();
    }

    /**
     * Find one for edit profile.
     *
     * @param int $id
     */
    public function findOneToEdit($id): mixed
    {
        $qb = $this->createQueryBuilder('u')->select('u')->where('u.id = :id')->setParameter('id', $id);
        $query = $qb->getQuery();

        return $query->getOneOrNullResult();
    }

    public function findActiveQuery(): Query
    {
        $qb = $this->createQueryBuilder('u')->select('u')->addOrderBy('u.created', SortDirection::Descending);

        return $qb->getQuery();
    }
}
