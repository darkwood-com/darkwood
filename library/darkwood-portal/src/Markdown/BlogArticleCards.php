<?php

declare(strict_types=1);

namespace App\Markdown;

use Doctrine\DBAL\ArrayParameterType;
use Doctrine\DBAL\Connection;
use League\CommonMark\Event\DocumentParsedEvent;
use League\CommonMark\Extension\CommonMark\Node\Block\FencedCode;
use League\CommonMark\Node\Node;
use League\CommonMark\Renderer\ChildNodeRendererInterface;
use League\CommonMark\Renderer\NodeRendererInterface;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpKernel\Event\ResponseEvent;

final readonly class BlogArticleCards implements NodeRendererInterface
{
    private const array CTA = ['fr' => 'Lire l’article', 'en' => 'Read article', 'de' => 'Artikel lesen'];

    public function __construct(private Connection $db, private RequestStack $requests) {}

    public function resolve(DocumentParsedEvent $event): void
    {
        $targets = [];
        foreach ($event->getDocument()->iterator() as $node) {
            if (!$node instanceof FencedCode || $node->getInfo() !== 'darkwood-embed') {
                continue;
            }
            $data = json_decode($node->getLiteral(), true, 4);
            if (($data['type'] ?? null) !== 'blog-article') {
                continue;
            }
            $node->data->set('blogCard', '');
            $id = $data['id'] ?? null;
            if (is_int($id) && $id > 0 && $id <= 2147483647 && count($data) === 2 && count($targets) < 40) {
                $targets[$id][] = $node;
            }
        }
        $request = $this->requests->getCurrentRequest();
        if (!$targets || !$request) {
            return;
        }
        $request->attributes->set('_blog_cards', true);
        $locale = strtolower($request->getLocale());
        if (!isset(self::CTA[$locale])) {
            return;
        }
        // One projection per body. Never hydrate the target graph or render its Markdown.
        $rows = $this->db->fetchAllAssociative(<<<'SQL'
            SELECT a.id, a.created, t.locale, t.title, t.slug, t.image_name,
                   substr(t.content, 1, 600) AS intro
            FROM darkwood_portal_article a
            JOIN darkwood_portal_article_translation t ON a.id = t.article_id
            WHERE a.id IN (?) AND t.locale IN (?, 'en') AND t.active = TRUE
              AND a.is_premium = FALSE AND a.created <= ?
              AND NOT EXISTS (
                  SELECT 1 FROM darkwood_portal_article_translation parent
                  WHERE parent.article_id = a.id AND parent.locale = ? AND parent.slug = ?
              )
            SQL, [array_keys($targets), $locale, gmdate('Y-m-d H:i:s'), $locale, (string) $request->attributes->get('slug')], [ArrayParameterType::INTEGER]);
        $selected = [];
        foreach ($rows as $row) {
            if (!isset($selected[$row['id']]) || $row['locale'] === $locale) {
                $selected[$row['id']] = $row;
            }
        }
        foreach ($selected as $id => $row) {
            $card = self::card($row, $locale);
            foreach ($targets[$id] as $node) {
                $node->data->set('blogCard', $card);
            }
        }
    }

    private static function card(array $row, string $locale): string
    {
        $lang = $row['locale'];
        $escape = static fn(string $text): string => htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        $slug = $row['slug'];
        if (!preg_match('/^[a-zA-Z0-9_-]+$/D', $slug) || !trim($row['title'])) {
            return '';
        }
        $url = 'https://blog.darkwood.com' . ($lang === 'en' ? '' : '/'.$lang) . '/article/'.$slug;
        $date = new \DateTimeImmutable($row['created'], new \DateTimeZone('UTC'));
        $day = $date->setTimezone(new \DateTimeZone('Europe/Paris'))->format('Y-m-d');
        $formatted = (new \IntlDateFormatter($locale, \IntlDateFormatter::LONG, \IntlDateFormatter::NONE, 'Europe/Paris'))->format($date);
        $title = $escape($row['title']);
        $summary = preg_split('/\R\s*\R|~~~|```/u', trim((string)$row['intro']), 2)[0];
        $summary = preg_replace('/!?\[([^]]*)\]\([^)]*\)/u', '$1', strip_tags($summary));
        $summary = $escape(mb_strimwidth(trim(str_replace(['*', chr(96), '#'], '', $summary)), 0, 175, '…'));
        $image = '';
        if (preg_match('/^[A-Za-z0-9_.-]+\.(?:png|jpe?g|webp|avif)$/iD', (string)$row['image_name'])) {
            $image = '<img loading="lazy" decoding="async" width="144" height="144" alt="'.$title.'" src="/media/articles/'.$row['image_name'].'">';
        }
        $cta = self::CTA[$locale] . ($locale === $lang ? '' : ' (EN)');
        return '<a class="dw-embed dw-blog-card" href="'.$url.'" hreflang="'.$lang.'">'.$image
            .'<span><small>Darkwood Blog · <time datetime="'.$day.'">'.$formatted.'</time></small>'
            .'<strong lang="'.$lang.'">'.$title.'</strong><span lang="'.$lang.'">'.$summary.'</span><b>'.$cta.' →</b></span></a>';
    }

    public function render(Node $node, ChildNodeRendererInterface $childRenderer): ?string
    {
        return $node->data->get('blogCard', null);
    }

    #[AsEventListener(priority: -100)]
    public function onResponse(ResponseEvent $event): void
    {
        if ($event->getRequest()->attributes->get('_blog_cards')) {
            $event->getResponse()->headers->set('Cache-Control', 'private, no-store');
        }
    }
}
