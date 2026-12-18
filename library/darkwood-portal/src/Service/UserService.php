<?php

declare(strict_types=1);

namespace App\Service;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Query;
use Doctrine\ORM\QueryBuilder;
use SortDirection;

/**
 * Class UserService.
 *
 * Object manager of user.
 */
class UserService
{
    /**
     * Repository.
     */
    protected UserRepository $userRepository;

    public function __construct(
        protected EntityManagerInterface $em
    ) {
        /** @var UserRepository $repository */
        $repository = $em->getRepository(User::class);
        $this->userRepository = $repository;
    }

    /**
     * Save a user.
     */
    public function save(User $user): void
    {
        $this->userRepository->save($user);
    }

    /**
     * Remove one user.
     */
    public function remove(User $user): void
    {
        $this->em->remove($user);
        $this->em->flush();
    }

    public function searchQuery($filters = []): QueryBuilder
    {
        return $this->userRepository->createQueryBuilder('u')->addOrderBy('u.created', SortDirection::Descending);
    }

    /**
     * Get all user.
     *
     * @param array $filters
     */
    public function getQueryForSearch($filters = []): mixed
    {
        return $this->userRepository->queryForSearch($filters);
    }

    /**
     * Find user by slug for edit profil.
     *
     * @param int $id
     */
    public function findOneToEdit($id): mixed
    {
        return $this->userRepository->findOneToEdit($id);
    }

    /**
     * Find one by email.
     *
     * @param string $email
     */
    public function findOneByEmail($email): mixed
    {
        return $this->userRepository->findOneByEmail($email);
    }

    /**
     * @param string $username
     */
    public function findOneByUsername($username): ?object
    {
        return $this->userRepository->findOneBy(['username' => $username]);
    }

    public function findAll()
    {
        return $this->userRepository->findAll();
    }

    public function findActiveQuery(): Query
    {
        return $this->userRepository->findActiveQuery();
    }
}
