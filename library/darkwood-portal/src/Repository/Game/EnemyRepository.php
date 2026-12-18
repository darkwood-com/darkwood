<?php

declare(strict_types=1);

namespace App\Repository\Game;

use App\Entity\Game\Enemy;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * Class EnemyRepository.
 *
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\Game\Enemy>
 */
class EnemyRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Enemy::class);
    }

    public function findOrdered(): mixed
    {
        $qb = $this->createQueryBuilder('e')->select('e')->addOrderBy('e.xp');

        return $qb->getQuery()->getResult();
    }

    public function findDefault(): mixed
    {
        $qb = $this->createQueryBuilder('e')->select('e')->addOrderBy('e.xp')->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function findNext(Enemy $enemy): mixed
    {
        $qb = $this->createQueryBuilder('e')->select('e')->addOrderBy('e.xp')->andWhere('e.xp > :xp')->setParameter('xp', $enemy->getXp())->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function findPrevious(Enemy $enemy): mixed
    {
        $qb = $this->createQueryBuilder('e')->select('e')->addOrderBy('e.xp', SortDirection::Descending)->andWhere('e.xp < :xp')->setParameter('xp', $enemy->getXp())->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }
}
