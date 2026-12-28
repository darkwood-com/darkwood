<?php

declare(strict_types=1);

namespace App\Tests;

use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Twig\Environment;

final class ChangelogTest extends KernelTestCase
{
    public function testHistory(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $stack = $container->get('request_stack');
        $twig = $container->get(Environment::class);
        foreach (['fr' => 'Versions', 'en' => 'Versions', 'de' => 'Versionen'] as $locale => $label) {
            $request = Request::create('/changelog');
            $request->setLocale($locale);
            $stack->push($request);

            try {
                $html = $twig->render('@Darkwood/components/changelog.html.twig', [
                    'releases' => [['tag' => 'v1.0.0', 'label' => '<script>alert(1)</script>', 'url' => 'javascript:alert(1)']],
                ]);
                $crawler = new Crawler($html);
                self::assertCount(0, $crawler->filter('.dw-log nav'));
                self::assertCount(1, $crawler->filter('article > .dw-log-body'));
                self::assertSame($label, $crawler->filter('.dw-log-track')->attr('aria-label'));
                self::assertSame('#' . $crawler->filter('article')->attr('id'), $crawler->filter('.dw-log-version h2 a')->attr('href'));
                self::assertStringNotContainsString('javascript:alert', $html);
                self::assertStringNotContainsString('<script>alert', $html);
            } finally {
                $stack->pop();
            }
        }
    }
}
