<?php

declare(strict_types=1);

namespace App\Tests;

use App\Markdown\ArticleMarkdown;
use App\Markdown\DarkwoodEmbedExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Component\AssetMapper\MappedAsset;
use Symfony\Component\Translation\Loader\ArrayLoader;
use Symfony\Component\Translation\Translator;
use Twig\Environment;
use Twig\Extension\StringLoaderExtension;
use Twig\TwigFilter;
use Twig\TwigFunction;

use function dirname;

final class ArticleMarkdownTest extends TestCase
{
    public function testOnlySupportedPublicUrlsCreateInertPlayersInLongMarkdown(): void
    {
        $renderer = $this->renderer(new Translator('fr'));
        $body = str_repeat("Une phrase de l'article.\n\n", 400) . "## Créations\n";
        foreach ([
            ['game', 'https://darkwaar.com/games/prime-lanterns'],
            ['clip', 'https://heroclip.darkwood.com/clips/01a20241-c293-748f-9dd4-ccfead5f65d8'],
            ['set', 'https://djmatyo91.darkwood.com/sets/01a20241-c177-7ce9-a9a8-af260e305622'],
            ['workflow', 'https://uniflow.io/feed/public/lidar-canopy-classifier-2026-11-23'],
            ['job', 'https://job.darkwood.com/offers/104/backend-symfony-developer'],
            ['map', 'https://geo.darkwood.com/maps/population-europe-2025'],
            ['job', 'https://job.darkwood.com/account/applications/104'],
            ['game', 'https://example.org/games/prime-lanterns'],
            ['clip', 'https://heroclip.darkwood.com/clips/not-an-id'],
            ['set', 'data:text/html,untrusted'],
            ['game', 'https://darkwaar.com/games/admin/extra'],
            ['game', 'https://darkwaar.com@another.example/games/prime-lanterns'],
        ] as [$type, $url]) {
            $body .= self::block($type, $url);
        }
        $body .= "\n**Markdown ordinaire** [Source](https://example.org)\n\n"
            . '<script>alert(1)</script><img src=x onerror=alert(1)><iframe src="https://example.org"></iframe>'
            . "\n\n[unsafe](javascript:alert%281%29)\n\n"
            . "\x60\x60\x60mermaid\ngraph TD\n\x60\x60\x60\n";

        $html = $renderer->render($body);
        self::assertSame(6, substr_count($html, '<template><iframe'));
        self::assertSame(6, substr_count($html, 'data-open-player'));
        self::assertSame(6, substr_count($html, 'blog.embed.original'));
        self::assertSame(6, substr_count($html, 'class="dw-embed-logo" aria-hidden="true"'));
        foreach (['darkwaar', 'heroclip', 'djmatyo', 'uniflow', 'job', 'geo'] as $icon) {
            self::assertStringContainsString('/assets/darkwood/images/products/' . $icon . '.svg', $html);
        }
        self::assertSame(6, substr_count($html, '<code class="language-darkwood-embed">'));
        self::assertStringContainsString('https://darkwaar.com/embed/games/prime-lanterns', $html);
        self::assertStringContainsString('https://heroclip.darkwood.com/embed/clips/', $html);
        self::assertStringContainsString('https://djmatyo91.darkwood.com/embed/sets/', $html);
        self::assertStringContainsString('https://uniflow.io/embed/flows/lidar-canopy-classifier-2026-11-23', $html);
        self::assertStringContainsString('src="https://job.darkwood.com/embed/offers/104/backend-symfony-developer" title="Darkwood Job — &lt;em&gt;Titre&lt;/em&gt;" sandbox="allow-top-navigation-by-user-activation"', $html);
        self::assertStringContainsString('href="https://darkwaar.com/games/prime-lanterns"', $html);
        self::assertStringContainsString('&lt;em&gt;Titre&lt;/em&gt;', $html);
        self::assertStringContainsString('<strong>Markdown ordinaire</strong>', $html);
        self::assertStringContainsString('<pre class="mermaid">', $html);
        self::assertStringNotContainsString('<script>', $html);
        self::assertStringNotContainsString('onerror=', $html);
        self::assertStringNotContainsString('href="javascript:', $html);
        self::assertStringNotContainsString('src="https://example.org"', $html);
    }

    public function testArticleImagesCanUseBootstrapClassesAndOnlyPublicDarkwaarRuntimesCanBeFramed(): void
    {
        $renderer = $this->renderer(new Translator('fr'));
        $url = 'https://darkwaar.com/game-runtime/knotwild-the-next-adventure/0.3.0-rc3/index.html';
        $html = $renderer->render(
            "![Knotlings](/cover.png){.d-block .mx-auto .img-fluid onerror=alert(1)}\n\n"
            . self::block('game-runtime', $url)
            . self::block('game-runtime', $url . '?next=/')
            . self::block('game-runtime', str_replace('darkwaar.com', 'darkwaar.com.example.org', $url))
        );

        self::assertStringContainsString('class="d-block mx-auto img-fluid"', $html);
        self::assertStringNotContainsString('onerror=', $html);
        self::assertSame(1, substr_count($html, '<iframe'));
        self::assertStringContainsString('src="' . $url . '"', $html);
        self::assertStringContainsString('href="' . $url . '"', $html);
        self::assertStringContainsString('data-open-player', $html);
        self::assertStringContainsString('allowfullscreen=""', $html);
    }

    public function testEditorialYoutubePlayerPrecedesTheFreeAndSubscriberBodies(): void
    {
        $template = (string) file_get_contents(dirname(__DIR__) . '/templates/blog/pages/article.html.twig');
        self::assertSame(1, preg_match('~<div class="show_links">.*?</div>~s', $template, $body));
        $renderer = $this->renderer(new Translator('fr'));
        $twig = new Environment(new \Twig\Loader\ArrayLoader(['body' => $body[0]]));
        $twig->addExtension(new StringLoaderExtension());
        $twig->addFilter(new TwigFilter('article_markdown', $renderer->render(...), ['is_safe' => ['html']]));
        $twig->addFilter(new TwigFilter('markdown_to_html', $renderer->render(...), ['is_safe' => ['html']]));
        $twig->addFilter(new TwigFilter('limit_markdown_source', static fn (string $source): string => $source));
        $twig->addFunction(new TwigFunction('is_granted', static fn (): bool => false));

        foreach ([false, true] as $premium) {
            $html = $twig->render('body', [
                'articleVideo' => self::block('youtube', 'https://www.youtube.com/watch?v=x-LXimv_jJA'),
                'article' => ['isPremium' => true],
                'isPremiumArticle' => true,
                'isPremiumUser' => $premium,
                'articleBody' => 'Free paragraph',
                'premiumBody' => 'Premium paragraph',
            ]);
            $visible = $premium ? 'Premium paragraph' : 'Free paragraph';
            $hidden = $premium ? 'Free paragraph' : 'Premium paragraph';
            self::assertSame(1, substr_count($html, '<iframe'));
            self::assertMatchesRegularExpression('~https://www.youtube.com/embed/x-LXimv_jJA.*<p>' . $visible . '</p>~s', $html);
            self::assertStringNotContainsString($hidden, $html);
        }
    }

    public function testYouTubeEmbedsUseOnlyValidatedVideoIds(): void
    {
        $renderer = $this->renderer(new Translator('fr'));
        $html = $renderer->render(
            self::block('youtube', 'https://www.youtube.com/watch?v=x-LXimv_jJA')
            . self::block('youtube', 'https://www.youtube.com.example/watch?v=x-LXimv_jJA')
            . self::block('youtube', 'https://www.youtube.com/watch?v=x-LXimv_jJA&autoplay=1')
        );

        self::assertSame(1, substr_count($html, '<iframe'));
        self::assertStringContainsString('<template><iframe src="https://www.youtube.com/embed/x-LXimv_jJA" title="&lt;em&gt;Titre&lt;/em&gt;"', $html);
        self::assertStringContainsString('href="https://www.youtube.com/watch?v=x-LXimv_jJA"', $html);
        self::assertStringContainsString('data-open-player', $html);
        self::assertStringContainsString('https://www.youtube.com/embed/', DarkwoodEmbedExtension::FRAME_POLICY);
    }

    public function testSlideAndPageAreClickableCardsWithOptionalCatalogMetadata(): void
    {
        $translator = new Translator('en');
        $translator->addLoader('array', new ArrayLoader());
        $translator->addResource('array', [
            'blog.embed.slide_count' => '%count% slide|%count% slides',
            'blog.embed.page_kind' => 'Kind: %value%',
            'blog.embed.page_status' => 'Status: %value%',
            'blog.embed.page_topics' => 'Topics: %value%',
        ], 'en');
        $renderer = $this->renderer($translator);
        $slide = 'https://slide.darkwood.com/?presentation=laravel-pipeline-flow';
        $page = 'https://page.darkwood.com/cards/content-adventofcode/';
        $html = $renderer->render(
            self::block('slide', $slide, ['slide_count' => 19, 'cover' => 'https://slide.darkwood.com/images/flow/cover.webp'])
            . self::block('page', $page, ['kind' => 'content', 'status' => 'working', 'topics' => ['algorithms', 'php', '<script>']])
            . self::block('slide', $slide . '&other=1')
            . self::block('slide', str_replace('slide.darkwood.com', 'slide.darkwood.com.evil.example', $slide))
            . self::block('page', $page . '?next=/')
            . self::block('page', $page . '#fragment')
        );

        self::assertSame(2, substr_count($html, '<section class="dw-embed '));
        self::assertSame(4, substr_count($html, '<code class="language-darkwood-embed">'));
        self::assertSame(2, substr_count($html, 'data-open-player'));
        self::assertStringContainsString('<template><iframe src="' . $slide . '"', $html);
        self::assertStringContainsString('<template><iframe src="' . $page . '"', $html);
        self::assertStringNotContainsString('src="https://example.org', $html);
        self::assertStringContainsString('https://page.darkwood.com/assets/mark.svg', $html);
        self::assertStringContainsString('src="https://slide.darkwood.com/images/flow/cover.webp"', $html);
        self::assertStringContainsString('href="' . $slide . '"', $html);
        self::assertStringContainsString('href="' . $page . '"', $html);
        self::assertStringContainsString('19 slides', $html);
        self::assertStringContainsString('Kind: content', $html);
        self::assertStringContainsString('Status: working', $html);
        self::assertStringContainsString('Topics: algorithms, php', $html);
        self::assertStringNotContainsString('<script>', $html);

        $fallback = $renderer->render(self::block('slide', $slide));
        self::assertStringContainsString('/assets/darkwood/images/products/slide.svg', $fallback);
        self::assertStringNotContainsString('<img', $fallback);
        self::assertStringNotContainsString('dw-embed-meta', $fallback);
    }

    public function testPodcastUsesOnlyCanonicalEpisodeUrls(): void
    {
        $renderer = $this->renderer(new Translator('fr'));
        $id = '01a28910-1800-7111-b501-127abca18006';
        $base = 'https://podcast.darkwood.com/';
        foreach (['fr/', '', 'de/'] as $prefix) {
            $url = $base . $prefix . $id;
            $html = $renderer->render(self::block('podcast', $url));
            self::assertStringContainsString('dw-embed--podcast', $html);
            self::assertStringContainsString('href="' . $url . '"', $html);
            self::assertStringContainsString('<template><audio controls', $html);
            self::assertStringContainsString('src="/daily-audio/levier-sous-verre.mp3"', $html);
            self::assertStringNotContainsString('autoplay', $html);
            self::assertStringContainsString('products/podcast.svg', $html);
        }
        foreach ([$base . 'fr/latest', $base . $id . '?src=other', 'https://example.org/fr/' . $id, $base . 'daily-audio/file.mp3'] as $url) {
            self::assertStringNotContainsString('data-darkwood-embed', $renderer->render(self::block('podcast', $url)));
        }
    }

    public function testMissingMappedLogoKeepsTheProductName(): void
    {
        $html = $this->renderer(new Translator('en'), false)->render(
            self::block('slide', 'https://slide.darkwood.com/?presentation=laravel-pipeline-flow')
        );

        self::assertStringContainsString('<span>Darkwood Slide</span>', $html);
        self::assertStringNotContainsString('dw-embed-logo', $html);
    }

    public function testFlowUsesTheSharedProductHeaderAndLinksToCanonicalDocumentation(): void
    {
        $url = 'https://flow.darkwood.com/docs/getting-started/inventory-intelligence/';
        $html = $this->renderer(new Translator('en'))->render(
            self::block('flow', $url, ['title' => 'Inventory Intelligence', 'description' => 'Aggregate stock by item.'])
            . self::block('flow', $url . '?next=/')
            . self::block('flow', str_replace('flow.darkwood.com', 'flow.darkwood.com.example', $url))
        );

        self::assertSame(1, substr_count($html, 'dw-embed--flow'));
        self::assertSame(2, substr_count($html, '<code class="language-darkwood-embed">'));
        self::assertStringContainsString('/assets/darkwood/images/products/flow.svg', $html);
        self::assertStringContainsString('href="' . $url . '"', $html);
        self::assertStringContainsString('Aggregate stock by item.', $html);
        self::assertStringContainsString('<template><iframe src="' . $url . '"', $html);
        self::assertStringContainsString('data-open-player', $html);
    }

    private function renderer(Translator $translator, bool $assetsAvailable = true): ArticleMarkdown
    {
        $mapper = self::createStub(AssetMapperInterface::class);
        $mapper->method('getAsset')->willReturnCallback(static fn (string $path): ?MappedAsset => $assetsAvailable
            ? new MappedAsset($path, $path, publicPath: '/assets/' . $path)
            : null);

        return new ArticleMarkdown(new DarkwoodEmbedExtension($translator, $mapper));
    }

    private static function block(string $type, string $url, array $metadata = []): string
    {
        return "\n\x60\x60\x60darkwood-embed\n" . json_encode($metadata + [
            'type' => $type,
            'url' => $url,
            'title' => '<em>Titre</em>',
            'cover' => 'https://example.org/image.png',
        ], JSON_THROW_ON_ERROR) . "\n\x60\x60\x60\n";
    }
}
