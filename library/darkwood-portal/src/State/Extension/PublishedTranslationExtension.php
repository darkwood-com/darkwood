<?php

declare(strict_types=1);

namespace App\State\Extension;

use ApiPlatform\Doctrine\Orm\Extension\QueryCollectionExtensionInterface;
use ApiPlatform\Doctrine\Orm\Extension\QueryItemExtensionInterface;
use ApiPlatform\Doctrine\Orm\Util\QueryNameGeneratorInterface;
use ApiPlatform\Metadata\Operation;
use App\Entity\Article;
use App\Entity\ArticleTranslation;
use App\Entity\Page;
use App\Entity\PageTranslation;
use Doctrine\ORM\QueryBuilder;
use Symfony\Component\Security\Core\Authorization\AuthorizationCheckerInterface;

use function in_array;

final readonly class PublishedTranslationExtension implements QueryCollectionExtensionInterface, QueryItemExtensionInterface
{
    public function __construct(private AuthorizationCheckerInterface $access) {}

    public function applyToCollection(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, ?Operation $operation = null, array $context = []): void
    {
        $this->restrict($queryBuilder, $resourceClass);
    }

    public function applyToItem(QueryBuilder $queryBuilder, QueryNameGeneratorInterface $queryNameGenerator, string $resourceClass, array $identifiers, ?Operation $operation = null, array $context = []): void
    {
        $this->restrict($queryBuilder, $resourceClass);
    }

    private function restrict(QueryBuilder $query, string $resource): void
    {
        if (!in_array($resource, [Article::class, Page::class, ArticleTranslation::class, PageTranslation::class], true)
            || $this->access->isGranted('ROLE_ADMIN')) {
            return;
        }
        $root = $query->getRootAliases()[0];
        if (in_array($resource, [ArticleTranslation::class, PageTranslation::class], true)) {
            $query->andWhere($root . '.active = true');

            return;
        }

        // Restrict the actual fetch join, including embedded translations, before pagination.
        foreach ($query->getDQLPart('join')[$root] ?? [] as $join) {
            if ($root . '.translations' === $join->getJoin()) {
                $query->andWhere($join->getAlias() . '.active = true');

                return;
            }
        }
        $query->innerJoin($root . '.translations', 'publishedTranslation')
            ->addSelect('publishedTranslation')
            ->andWhere('publishedTranslation.active = true')
        ;
    }
}
