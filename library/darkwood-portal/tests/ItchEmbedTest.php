<?php

declare(strict_types=1);

namespace App\Tests;

use App\Markdown\ArticleMarkdown;
use App\Markdown\DarkwoodEmbedExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\AssetMapper\AssetMapperInterface;
use Symfony\Contracts\Translation\TranslatorInterface;

final class ItchEmbedTest extends TestCase
{
    public function testPlayableCardUsesVerifiedUploadAndEscapesMetadata(): void
    {
        $html = $this->render([
            'type' => 'itch',
            'url' => 'https://darkwoodcom.itch.io/knotwild-the-next-adventure',
            'upload_id' => 21184546,
            'title' => '<em>Knotwild</em>',
            'description' => '<img src=x onerror=alert(1)>',
        ]);

        self::assertStringContainsString('dw-embed--landscape', $html);
        self::assertStringContainsString('<template><iframe src="https://itch.io/embed-upload/21184546?color=333333"', $html);
        self::assertStringContainsString('sandbox="allow-scripts allow-same-origin"', $html);
        self::assertStringContainsString('allowfullscreen=""', $html);
        self::assertStringContainsString('/blog/itch-io.svg', $html);
        self::assertStringContainsString('href="https://darkwoodcom.itch.io/knotwild-the-next-adventure"', $html);
        self::assertStringContainsString('&lt;em&gt;Knotwild&lt;/em&gt;', $html);
        self::assertStringNotContainsString('<img src=x', $html);
        self::assertStringContainsString('https://itch.io/embed-upload/', DarkwoodEmbedExtension::FRAME_POLICY);
    }

    public function testUntrustedUrlsAndInvalidUploadIdsStayCode(): void
    {
        $base = [
            'type' => 'itch',
            'url' => 'https://darkwoodcom.itch.io/knotwild-the-next-adventure',
            'upload_id' => 21184546,
            'title' => 'Knotwild',
        ];
        foreach ([
            'https://darkwoodcom.itch.io.evil.example/game',
            'https://darkwoodcom.itch.io@evil.example/game',
            'https://darkwoodcom.itch.io/game?next=x',
            'http://darkwoodcom.itch.io/game',
            'https://itch.io/embed-upload/12',
        ] as $url) {
            self::assertStringNotContainsString('<iframe', $this->render(['url' => $url] + $base), $url);
        }
        foreach (['21184546', 0, -1, 10000000000, '12?x=y'] as $id) {
            self::assertStringNotContainsString('<iframe', $this->render(['upload_id' => $id] + $base));
        }
        self::assertStringNotContainsString('<iframe', $this->render(['title' => ''] + $base));
    }

    private function render(array $data): string
    {
        $translator = $this->createStub(TranslatorInterface::class);
        $translator->method('trans')->willReturnArgument(0);
        $mapper = $this->createStub(AssetMapperInterface::class);
        $renderer = new ArticleMarkdown(new DarkwoodEmbedExtension($translator, $mapper));

        return $renderer->render("```darkwood-embed\n" . json_encode($data, JSON_THROW_ON_ERROR) . "\n```\n");
    }
}
