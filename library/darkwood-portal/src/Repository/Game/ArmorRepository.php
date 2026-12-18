<?php

declare(strict_types=1);

namespace App\Repository\Game;

use App\Entity\Game\Armor;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * Class ArmorRepository.
 *
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\Game\Armor>
 */
class ArmorRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Armor::class);
    }

    public function findDefault(): mixed
    {
        $qb = $this->createQueryBuilder('a')->select('a')->addOrderBy('a.price')->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function findNext(Armor $armor): mixed
    {
        $qb = $this->createQueryBuilder('a')->select('a')->addOrderBy('a.price')->andWhere('a.price > :price')->setParameter('price', $armor->getPrice())->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function findPrevious(Armor $armor): mixed
    {
        $qb = $this->createQueryBuilder('a')->select('a')->addOrderBy('a.price', SortDirection::Descending)->andWhere('a.price < :price')->setParameter('price', $armor->getPrice())->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }
}
