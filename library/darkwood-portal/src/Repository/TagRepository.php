<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Article;
use App\Entity\Tag;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\Persistence\ManagerRegistry;

/**
 * Class TagRepository.
 *
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\Tag>
 */
class TagRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, Tag::class);
    }

    /** @return list<array{id: int, title: string, count: int}> */
    public function findPublishedSummaries(string $locale, ?int $id = null): array
    {
        $query = $this->createQueryBuilder('t')
            ->select('t.id AS id, COALESCE(localized.title, fallback.title) AS title, COUNT(DISTINCT a.id) AS count')
            ->innerJoin('t.articles', 'a')
            ->innerJoin('a.translations', 'articleTranslation', 'WITH', 'articleTranslation.locale = :locale AND articleTranslation.active = true')
            ->leftJoin('t.translations', 'localized', 'WITH', 'localized.locale = :locale')
            ->leftJoin('t.translations', 'fallback', 'WITH', "fallback.locale = 'en'")
            ->andWhere('localized.title IS NOT NULL OR fallback.title IS NOT NULL')
            ->setParameter('locale', $locale)
            ->groupBy('t.id', 'localized.title', 'fallback.title')
            ->orderBy('title', 'ASC')
            ->addOrderBy('id', 'ASC')
        ;

        if ($id !== null) {
            $query->andWhere('t.id = :id')->setParameter('id', $id);
        }

        return $query->getQuery()->getArrayResult();
    }

    /** @return list<string> */
    public function findPublishedLocales(int $id): array
    {
        return $this->createQueryBuilder('t')
            ->select('DISTINCT articleTranslation.locale')
            ->innerJoin('t.articles', 'a')
            ->innerJoin('a.translations', 'articleTranslation', 'WITH', 'articleTranslation.active = true')
            ->leftJoin('t.translations', 'localized', 'WITH', 'localized.locale = articleTranslation.locale')
            ->leftJoin('t.translations', 'fallback', 'WITH', "fallback.locale = 'en'")
            ->andWhere('t.id = :id')
            ->andWhere('localized.title IS NOT NULL OR fallback.title IS NOT NULL')
            ->setParameter('id', $id)
            ->getQuery()
            ->getSingleColumnResult()
        ;
    }

    public function findCachedById($id, $ttl)
    {
        $qb = $this->createQueryBuilder('t')->select('t, ts')->leftJoin('t.translations', 'ts')->where('t.id = :id')->orderBy('t.id', 'asc')->leftjoin('t.articles', 'p')->addSelect('p')->setParameter('id', $id);
        // $qb->getQuery()->useResultCache(true, $ttl, 'TagRepository::findCachedById' . ($id ? 'id' : ''));
        $query = $qb->getQuery();

        return $query->getOneOrNullResult();
    }

    /**
     * Find one for edit.
     *
     * @param int $id
     */
    public function findOneToEdit($id): mixed
    {
        $qb = $this->createQueryBuilder('t')->select('t')->leftJoin('t.translations', 'ts')->where('t.id = :id')->orderBy('t.id', 'asc')->leftjoin('t.articles', 'p')->addSelect('p')->setParameter('id', $id);
        // $qb->getQuery()->useResultCache(true, 120, 'TagRepository::findOneToEdit'.($id ? 'id' : ''));
        $query = $qb->getQuery();

        return $query->getOneOrNullResult();
    }

    /**
     * Get one article.
     *
     * @param string      $title
     * @param null|string $locale
     */
    public function findOneByTitle($title, $locale = null): mixed
    {
        $qb = $this->createQueryBuilder('t')->select('t')->leftJoin('t.translations', 'ts')->andWhere('ts.title = :title')->setParameter('title', $title);
        if ($locale) {
            $qb->andWhere('ts.locale = :locale')->setParameter('locale', $locale);
        }

        // $qb->getQuery()->useResultCache(true, 120, 'TagRepository::findOneByTitle-'.$title);
        return $qb->getQuery()->getOneOrNullResult();
    }

    /**
     * Get all tags.
     *
     * @param null|string $locale
     */
    public function findAllAsArray($locale = null): mixed
    {
        $qb = $this->createQueryBuilder('t')->leftJoin('t.translations', 'ts')->select('ts.title');
        if ($locale) {
            $qb->andWhere('ts.locale = :locale')->setParameter('locale', $locale);
        }

        // $qb->getQuery()->useResultCache(true, 120, 'TagRepository::findAllAsArray');
        return $qb->getQuery()->getResult();
    }
}
