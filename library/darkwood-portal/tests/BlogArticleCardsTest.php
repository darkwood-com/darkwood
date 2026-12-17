<?php

declare(strict_types=1);

namespace App\Tests;

use App\Markdown\ArticleMarkdown;
use App\Markdown\BlogArticleCards;
use App\Markdown\DarkwoodEmbedExtension;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\Translation\Translator;

final class BlogArticleCardsTest extends TestCase
{
    public function testVisibilityAndLocalisation(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE darkwood_portal_article (id INTEGER, created TEXT, is_premium INTEGER)');
        $db->executeStatement('CREATE TABLE darkwood_portal_article_translation (article_id INTEGER, active INTEGER, locale TEXT, title TEXT, slug TEXT, content TEXT, image_name TEXT)');
        $stack = new RequestStack();
        $request = Request::create('/');
        $stack->push($request);
        $request->attributes->set('slug', 'self');
        $embeds = new DarkwoodEmbedExtension(new Translator('fr'), self::createStub(AssetMapperInterface::class));
        $renderer = new ArticleMarkdown($embeds, new BlogArticleCards($db, $stack, $embeds));
        $block = static fn (int $id) => "~~~darkwood-embed\n" . json_encode(['type' => 'blog-article', 'id' => $id]) . "\n~~~\n\n";
        foreach (range(1, 7) as $id) {
            $db->insert('darkwood_portal_article', ['id' => $id, 'created' => $id === 4 ? '2099-01-01' : '2026-01-01', 'is_premium' => (int) ($id === 5)]);
            foreach (['fr', 'de', 'en'] as $lang) {
                if ($id === 2 && $lang !== 'en') {
                    continue;
                }
                $db->insert('darkwood_portal_article_translation', ['article_id' => $id, 'active' => (int) ($id !== 3), 'locale' => $lang, 'title' => "Title {$lang} {$id} <script>", 'slug' => $id === 6 ? 'self' : "post-{$lang}-{$id}", 'content' => "<div><iframe></iframe></div>\n\nSummary\n\n" . $block(6), 'image_name' => $id === 1 ? 'image.jpg' : null]);
            }
        }
        foreach (['fr', 'en', 'de'] as $lang) {
            $request->setLocale($lang);
            $html = $renderer->render($block(1));
            self::assertStringContainsString("Title {$lang} 1 &lt;script&gt;", $html);
            foreach (['product', 'logo', 'intro', 'title', 'meta', 'actions'] as $part) {
                self::assertStringContainsString('class="dw-embed-' . $part . '"', $html);
            }
            self::assertStringContainsString('<p>Summary</p>', $html);
            self::assertStringContainsString('<time datetime="2026-01-01">', $html);
            self::assertStringContainsString('hreflang="' . $lang . '"', $html);
            self::assertStringContainsString('data-open-player', $html);
            self::assertStringContainsString('post-' . $lang . '-1?reader=1"', $html);
            self::assertStringContainsString('post-' . $lang . '-1" hreflang="' . $lang . '"', $html);
            self::assertSame(1, substr_count($html, '<template><iframe'));
            self::assertStringNotContainsString('<iframe></iframe>', $html);
            self::assertStringContainsString('loading="lazy"', $html);
            self::assertSame(1, substr_count($html, 'dw-blog-card'));
            $html = $renderer->render(implode('', array_map($block, range(1, 8))));
            self::assertSame(3, substr_count($html, 'dw-blog-card'));
            self::assertSame(1, substr_count($html, '<img'));
            self::assertStringContainsString('https://blog.darkwood.com/article/post-en-2', $html);
            self::assertStringNotContainsString('self', $html);
            self::assertStringNotContainsString('language-darkwood-embed', $html);
        }
        $db->executeStatement('UPDATE darkwood_portal_article_translation SET active = 0 WHERE article_id=1');
        self::assertSame('', trim($renderer->render($block(1))));
        $db->executeStatement('DELETE FROM darkwood_portal_article WHERE id=2');
        self::assertSame('', trim($renderer->render($block(2))));
    }
}
