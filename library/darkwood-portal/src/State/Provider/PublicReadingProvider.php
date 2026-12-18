<?php

declare(strict_types=1);

namespace App\State\Provider;

use ApiPlatform\Metadata\Operation;
use ApiPlatform\State\ProviderInterface;
use App\ApiResource\PublicReading;
use App\Enum\ArticleType;
use App\Service\PublicProductCatalog;
use DateTimeImmutable;
use DateTimeZone;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Exception\BadRequestHttpException;
use Symfony\Contracts\Translation\TranslatorInterface;

use function array_slice;
use function count;
use function in_array;
use function is_int;

/** @implements ProviderInterface<PublicReading> */
final readonly class PublicReadingProvider implements ProviderInterface
{
    private const string EMBED = '/^\x60{3}darkwood-embed\h*\R([^\x60]*)\x60{3}/m';

    public function __construct(
        private Connection $db,
        private RequestStack $requests,
        private PublicProductCatalog $catalog,
        private TranslatorInterface $translator,
    ) {}

    /** @return null|list<PublicReading>|PublicReading */
    public function provide(Operation $operation, array $uriVariables = [], array $context = []): array|PublicReading|null
    {
        $params = $this->requests->getCurrentRequest()->query;
        $locale = $params->getString('locale', 'en');
        if (!in_array($locale, ['fr', 'en', 'de'], true)) {
            throw new BadRequestHttpException('Unsupported language.');
        }
        $id = $uriVariables['id'] ?? null;
        if (in_array($operation->getName(), ['public_products', 'public_product'], true)) {
            $items = [];
            foreach ($this->catalog->all() as $p) {
                if (!in_array($p['status'], ['public', 'public-product'], true)
                    || ($id !== null && $p['id'] !== $id)
                    || ($params->has('category') && $p['category'] !== $params->getString('category'))) {
                    continue;
                }
                $description = $this->translator->trans($p['id'], [], 'public_products', $locale);
                if ($description === $p['id']) {
                    $description = $p['function'];
                }
                $icon = $p['id'] === 'dj-matyo' ? 'djmatyo' : $p['id'];
                $items[] = new PublicReading(
                    $p['id'],
                    $locale,
                    $p['name'],
                    $p['category'],
                    $description,
                    $description,
                    $p['url'],
                    'https://darkwood.com/assets/darkwood/images/products/' . $icon . '.svg'
                );
            }

            return $id === null ? $items : ($items[0] ?? null);
        }

        // Match the public Blog reader. No fallback translation, account graph or premium column.
        $query = $this->db->createQueryBuilder()
            ->select('a.id', 'a.type', 'a.created', 'a.updated AS article_updated', 't.updated', 't.title', 't.slug', 't.content', 't.image_name')
            ->from('darkwood_portal_article', 'a')
            ->innerJoin('a', 'darkwood_portal_article_translation', 't', 't.article_id = a.id')
            ->where('t.active = TRUE AND a.is_premium = FALSE AND a.created <= :now AND t.locale = :lang')
            ->andWhere("TRIM(t.title) <> '' AND TRIM(t.slug) <> ''")
            ->setParameter('now', gmdate('Y-m-d H:i:s'))->setParameter('lang', $locale)
            ->orderBy('a.created', 'DESC')->addOrderBy('a.id', 'DESC')
        ;
        $limit = $params->getInt('limit', 6);
        $offset = $params->getInt('offset', 0);
        if ($limit < 1 || $limit > 24 || $offset < 0 || $offset > 100000) {
            throw new BadRequestHttpException('Invalid window.');
        }
        if ($id !== null) {
            if ((int) $id > 2147483647) {
                return null;
            }
            $query->andWhere('a.id = :id')->setParameter('id', (int) $id)->setMaxResults(1);
        } elseif ($params->has('ids')) {
            $ids = $params->getString('ids');
            if (!preg_match('/^[1-9][0-9]{0,9}(,[1-9][0-9]{0,9}){0,23}$/D', $ids) || max(explode(',', $ids)) > 2147483647) {
                throw new BadRequestHttpException('Invalid identifiers.');
            }
            $query->andWhere('a.id IN (:ids)')->setParameter('ids', array_map(intval(...), explode(',', $ids)), ArrayParameterType::INTEGER);
        } else {
            if ($params->has('type')) {
                $type = ArticleType::tryFrom($params->getString('type')) ?? throw new BadRequestHttpException('Invalid type.');
                $query->andWhere('a.type = :type')->setParameter('type', $type->value);
            }
            if ($params->has('tag')) {
                $query->andWhere('EXISTS (SELECT 1 FROM darkwood_portal_article_tag j WHERE j.article_id = a.id AND j.tag_id = :tag)')
                    ->setParameter('tag', $params->getInt('tag'))
                ;
            }
            $query->setFirstResult($offset)->setMaxResults($limit);
        }
        $rows = $query->executeQuery()->fetchAllAssociative();
        $targets = [];
        foreach ($rows as $row) {
            preg_match_all(self::EMBED, (string) $row['content'], $matches);
            foreach ($matches[1] as $block) {
                $ref = self::reference($block);
                if ($ref !== null && count($targets) < 480) {
                    $targets[$ref] = $ref;
                }
            }
        }
        // Resolve links in a single batch with the same visibility predicate as the detail.
        $visible = [];
        if ($targets !== []) {
            $visible = $this->db->fetchFirstColumn(
                "SELECT a.id FROM darkwood_portal_article a JOIN darkwood_portal_article_translation t ON a.id=t.article_id
                 WHERE a.id IN (?) AND t.locale=? AND t.active=TRUE AND a.is_premium=FALSE AND a.created<=?
                 AND TRIM(t.title) <> '' AND TRIM(t.slug) <> ''",
                [array_values($targets), $locale, gmdate('Y-m-d H:i:s')],
                [ArrayParameterType::INTEGER]
            );
        }
        $items = [];
        foreach ($rows as $row) {
            $items[] = $this->article($row, $locale, array_map(intval(...), $visible));
        }

        return $id === null ? $items : ($items[0] ?? null);
    }

    private static function reference(string $block): ?int
    {
        $data = json_decode($block, true, 4);
        $id = $data['id'] ?? null;

        return ($data['type'] ?? null) === 'blog-article' && is_int($id) && $id > 0 && $id <= 2147483647 && count($data) === 2 ? $id : null;
    }

    /** @param array<string,mixed> $row
     * @param list<int> $visible
     */
    private function article(array $row, string $locale, array $visible): PublicReading
    {
        $related = [];
        $body = preg_replace_callback(self::EMBED, static function (array $match) use (&$related, $visible): string {
            $id = self::reference($match[1]);
            if (!in_array($id, $visible, true) || count($related) >= 20) {
                return '';
            }
            $related[] = $id;

            return $match[0];
        }, (string) $row['content']) ?? '';
        $base = 'https://blog.darkwood.com';
        $cover = (string) $row['image_name'];
        $date = static fn (string $s): string => (new DateTimeImmutable($s, new DateTimeZone('UTC')))->format(DATE_ATOM);
        preg_match_all('~!\[[^\]]*\]\(((?:https://blog\.darkwood\.com)?/media/articles/[a-zA-Z0-9_-]+\.(?:png|webp|jpe?g))\)~i', $body, $matches);
        $images = array_map(static fn (string $s): string => str_starts_with($s, '/') ? $base . $s : $s, $matches[1]);

        return new PublicReading(
            (string) $row['id'],
            $locale,
            $row['title'],
            $row['type'],
            mb_strimwidth(trim(strip_tags(preg_split('/\R\s*\R|\x60{3}/u', $body, 2)[0] ?? '')), 0, 180, '…'),
            $body,
            $base . ($locale === 'en' ? '' : '/' . $locale) . '/article/' . rawurlencode($row['slug']),
            preg_match('/^[a-zA-Z0-9_-]+\.(png|webp|jpe?g|avif)$/iD', $cover) ? $base . '/media/articles/' . $cover : '',
            $date($row['created']),
            $date(max($row['updated'], $row['article_updated'])),
            array_slice(array_values(array_unique($images)), 0, 12),
            array_slice(array_values(array_unique($related)), 0, 20)
        );
    }
}
