<?php

declare(strict_types=1);

namespace App\Repository\Game;

use App\Entity\Game\Classe;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Class ClasseRepository.
 *
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\Game\Classe>
 */
class ClasseRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Classe::class);
    }

    public function findDefault(): mixed
    {
        $qb = $this->createQueryBuilder('c')->select('c')->addOrderBy('c.strength')->addOrderBy('c.dexterity')->addOrderBy('c.vitality')->setMaxResults(1);

        return $qb->getQuery()->getOneOrNullResult();
    }

    public function findList(): mixed
    {
        $qb = $this->createQueryBuilder('c')->select('c');
        $default = $this->findDefault();
        if ($default) {
            $qb->andWhere('c.id != :id')->setParameter('id', $default->getId());
        }

        return $qb->getQuery()->getResult();
    }
}
