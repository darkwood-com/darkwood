<?php

declare(strict_types=1);

namespace App\Tests;

use App\Markdown\ArticleMarkdown;
use App\Markdown\DarkwoodEmbedExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Translation\Translator;

final class ArticleMarkdownTest extends TestCase
{
    public function testOnlySupportedPublicUrlsCreateInertPlayersInLongMarkdown(): void
    {
        $renderer = new ArticleMarkdown(new DarkwoodEmbedExtension(new Translator('fr')));
        $body = str_repeat("Une phrase de l'article.\n\n", 400) . "## Créations\n";
        foreach ([
            ['game', 'https://darkwaar.com/games/prime-lanterns'],
            ['clip', 'https://heroclip.darkwood.com/clips/01a20241-c293-748f-9dd4-ccfead5f65d8'],
            ['set', 'https://djmatyo91.darkwood.com/sets/01a20241-c177-7ce9-a9a8-af260e305622'],
            ['workflow', 'https://uniflow.io/feed/public/lidar-canopy-classifier-2026-11-23'],
            ['job', 'https://job.darkwood.com/offers/104/backend-symfony-developer'],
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
        self::assertSame(5, substr_count($html, '<template><iframe'));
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

    public function testYouTubeEmbedsUseOnlyValidatedVideoIds(): void
    {
        $renderer = new ArticleMarkdown(new DarkwoodEmbedExtension(new Translator('fr')));
        $html = $renderer->render(
            self::block('youtube', 'https://www.youtube.com/watch?v=x-LXimv_jJA')
            . self::block('youtube', 'https://www.youtube.com.example/watch?v=x-LXimv_jJA')
            . self::block('youtube', 'https://www.youtube.com/watch?v=x-LXimv_jJA&autoplay=1')
        );

        self::assertSame(1, substr_count($html, '<iframe'));
        self::assertStringContainsString('<div class="ratio ratio-16x9"><iframe src="https://www.youtube.com/embed/x-LXimv_jJA" title="&lt;em&gt;Titre&lt;/em&gt;"', $html);
        self::assertStringContainsString('https://www.youtube.com/embed/', DarkwoodEmbedExtension::FRAME_POLICY);
    }

    private static function block(string $type, string $url): string
    {
        return "\n\x60\x60\x60darkwood-embed\n" . json_encode([
            'type' => $type,
            'url' => $url,
            'title' => '<em>Titre</em>',
            'cover' => 'https://example.org/image.png',
        ], JSON_THROW_ON_ERROR) . "\n\x60\x60\x60\n";
    }
}
