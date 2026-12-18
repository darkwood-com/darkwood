<?php

declare(strict_types=1);

namespace App\Repository\Game;

use App\Entity\Game\Potion;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * Class PotionRepository.
 *
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\Game\Potion>
 */
class PotionRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Potion::class);
    }

    public function findDefault(): mixed
    {
        $qb = $this->createQueryBuilder('p')->select('p')->addOrderBy('p.price')->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function findNext(Potion $potion): mixed
    {
        $qb = $this->createQueryBuilder('p')->select('p')->addOrderBy('p.price')->andWhere('p.price > :price')->setParameter('price', $potion->getPrice())->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function findPrevious(Potion $potion): mixed
    {
        $qb = $this->createQueryBuilder('p')->select('p')->addOrderBy('p.price', SortDirection::Descending)->andWhere('p.price < :price')->setParameter('price', $potion->getPrice())->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }
}
