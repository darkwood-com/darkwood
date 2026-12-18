<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\App;
use App\Entity\AppContent;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use Override;
use SortDirection;

/**
 * Class AppContentRepository.
 *
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\AppContent>
 */
class AppContentRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, AppContent::class);
    }

    public function findByAppAndLocale(App $app, $locale): mixed
    {
        return $this->createQueryBuilder('ac')->andWhere('ac.app = :app')->setParameter('app', $app)->andWhere('ac.locale = :locale')->setParameter('locale', $locale)->getQuery()->getResult();
    }

    /**
     * Get all user query, using for paginatioac.
     *
     * @param array $filters
     */
    public function queryForSearch($filters = [], $order = null): Query
    {
        $qb = $this->createQueryBuilder('ac')->select('ac');
        if ($order === 'normal') {
            $qb->addOrderBy('ac.created', SortDirection::Descending);
        }

        if ($filters !== []) {
            foreach ($filters as $key => $filter) {
                if ($key === 'limit_low') {
                    $qb->andWhere('ac.created >= :low');
                    $qb->setParameter('low', $filter);

                    continue;
                }

                if ($key === 'limit_high') {
                    $qb->andWhere('ac.created <= :high');
                    $qb->setParameter('high', $filter);

                    continue;
                }

                $qb->andWhere('ac.' . $key . ' LIKE :' . $key);
                $qb->setParameter($key, '%' . $filter . '%');
            }
        }

        // $qb->getQuery()->useResultCache(true, 120, 'AppContentRepository::queryForSearch');
        return $qb->getQuery();
    }

    /**
     * Find one for edit.
     *
     * @param int $id
     */
    public function findOneToEdit($id): mixed
    {
        $qb = $this->createQueryBuilder('ac')->select('ac')->where('ac.id = :id')->orderBy('ac.id')->setParameter('id', $id);
        // $qb->getQuery()->useResultCache(true, 120, 'AppContentRepository::findOneToEdit'.($id ? 'id' : ''));
        $query = $qb->getQuery();

        return $query->getOneOrNullResult();
    }

    /**
     * Find one for edit.
     *
     * @param array $parameters
     */
    #[Override]
    public function findAll($parameters = []): array
    {
        $qb = $this->createQueryBuilder('ac')->select('ac');
        // $qb->getQuery()->useResultCache(true, 120, 'AppContentRepository::findAll');
        $query = $qb->getQuery();

        return $query->getResult();
    }

    /** @return ActiveResults<AppContent> */
    public function findActives($limit = null): ActiveResults
    {
        $qb = $this->createQueryBuilder('ac')->select('ac')->addOrderBy('ac.created', SortDirection::Descending);
        if ($limit) {
            $qb->setMaxResults($limit);
        }

        // $qb->getQuery()->useResultCache(true, 120, 'AppContentRepository::findActives');
        $query = $qb->getQuery();

        return new ActiveResults($query, AppContent::class);
    }
}
