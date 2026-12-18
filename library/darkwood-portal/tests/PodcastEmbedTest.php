<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

final class PodcastEmbedTest extends WebTestCase
{
    public function testPublishedEpisodeHasNativeControlsAndNoAutoplay(): void
    {
        $client = self::createClient();
        $base = 'https://' . self::getContainer()->getParameter('blog_host') . '/embed/episodes/';
        $client->request('GET', $base . '01a28910-1800-7111-b501-127abca18006');
        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Le levier sous verre');
        self::assertSelectorExists('audio[controls][src="/daily-audio/levier-sous-verre.mp3"]:not([autoplay])');
        $client->catchExceptions(false);
        self::expectException(NotFoundHttpException::class);
        $client->request('GET', $base . '00000000-0000-0000-0000-000000000000');
    }
}
