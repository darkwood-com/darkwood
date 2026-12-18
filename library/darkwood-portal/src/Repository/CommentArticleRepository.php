<?php

declare(strict_types=1);

namespace App\Repository;

use App\Entity\Article;
use App\Entity\CommentArticle;
use Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository;
use Doctrine\ORM\Query;
use Doctrine\Persistence\ManagerRegistry;
use SortDirection;

/**
 * Class CommentArticleRepository.
 *
 * @extends \Doctrine\Bundle\DoctrineBundle\Repository\ServiceEntityRepository<\App\Entity\CommentArticle>
 */
class CommentArticleRepository extends ServiceEntityRepository
{
    public function __construct(ManagerRegistry $registry)
    {
        parent::__construct($registry, CommentArticle::class);
    }

    public function findActiveCommentByArticleQuery(Article $article): Query
    {
        $qb = $this->createQueryBuilder('c')->select('c')->andWhere('c.active = true')->andWhere('c.article = :article')->setParameter('article', $article)->addOrderBy('c.created', SortDirection::Descending);

        // $qb->getQuery()->useResultCache(true, 120, 'ArticleRepository::findOneToEdit'.($id ? 'id' : ''));
        return $qb->getQuery();
    }
}
