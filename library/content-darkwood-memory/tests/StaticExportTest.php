<?php

declare(strict_types=1);

namespace App\Tests;

use App\Service\MemoryExamples;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\DomCrawler\Crawler;

final class StaticExportTest extends KernelTestCase
{
    public function testExportHasSevenPagesAndWorksAtBothBasePaths(): void
    {
        self::bootKernel();
        $application = new Application(self::$kernel);
        $tester = new CommandTester($application->find('app:export-static'));
        foreach (['', '/darkwood-memory'] as $prefix) {
            $tester->execute(['--base-path' => $prefix]);
            self::assertSame(Command::SUCCESS, $tester->getStatusCode());
            $files = ['index.html'];
            foreach (array_keys(MemoryExamples::DEMOS) as $slug) $files[] = 'demo/'.$slug.'/index.html';
            foreach ($files as $file) {
                $html = file_get_contents(self::$kernel->getProjectDir().'/dist/'.$file);
                $crawler = new Crawler($html);
                $canonical = 'https://memory-content.darkwood.com'.$prefix.'/'.('index.html' === $file ? '' : substr($file, 0, -strlen('index.html')));
                self::assertSame($canonical, $crawler->filter('link[rel="canonical"]')->attr('href'));
                self::assertSame($canonical, $crawler->filter('meta[property="og:url"]')->attr('content'));
                self::assertCount(1, $crawler->filter('body.theme-light[data-mode="static"]'));
                self::assertCount(1, $crawler->filter('header img[alt="Darkwood"]'));
                self::assertCount(0, $crawler->filter('#sidebar img, [data-theme], .sidebar-settings'));
                self::assertCount(1, $crawler->filter('#theme-switcher'));
                self::assertCount(1, $crawler->filter('#menu-close[aria-label="Fermer le menu"]'));
                self::assertCount(1, $crawler->filter('header a[aria-label="GitHub — code de Darkwood Memory"] svg'));
                self::assertStringNotContainsString('Votre ambiance', $html);
                self::assertStringNotContainsString('http://', str_replace('http://www.w3.org/2000/svg', '', $html));
                self::assertStringContainsString('href="'.$prefix.'/style.css"', $html);
                self::assertStringContainsString('href="'.$prefix.'/demo/djmatyo/"', $html);
                self::assertStringNotContainsString('name="form[_token]"', $html);
                self::assertStringNotContainsString('method="post"', strtolower($html));
                self::assertStringNotContainsString('app_secret', strtolower($html));
                foreach ($crawler->filter('[href], [src], [poster], [action]') as $element) {
                    self::assertInstanceOf(\DOMElement::class, $element);
                    foreach (['href', 'src', 'poster', 'action'] as $attribute) {
                        $url = $element->getAttribute($attribute);
                        if (!str_starts_with($url, 'https://') && !str_starts_with($url, 'http://') && !str_starts_with($url, '//')) continue;
                        $host = parse_url($url, PHP_URL_HOST);
                        $approvedLink = in_array($url, [
                            'https://github.com/matyo91/darkwood-memory',
                            'https://github.com/darkwood-com/flow',
                            'https://www.youtube.com/watch?v=Mm7xHmnJnKo',
                        ], true);
                        self::assertTrue(
                            str_starts_with($url, 'https://') && ($approvedLink || in_array($host, ['darkwaar.com', 'flow.darkwood.com', 'intent-content.darkwood.com', 'memory-content.darkwood.com'], true)),
                            'Unexpected external destination in '.$file.': '.$url,
                        );
                    }
                }
            }
            $flowHtml = file_get_contents(self::$kernel->getProjectDir().'/dist/demo/flow/index.html');
            self::assertStringContainsString('FlowFactory', $flowHtml);
            self::assertStringContainsString(\Composer\InstalledVersions::getPrettyVersion('darkwood/flow'), $flowHtml);
            self::assertStringContainsString('20', $flowHtml);
            $gameHtml = file_get_contents(self::$kernel->getProjectDir().'/dist/demo/darkwaar/index.html');
            $game = new Crawler($gameHtml);
            self::assertCount(1, $game->filter('iframe[title="Jouer à Aftertrace — Darkwaar"]'));
            self::assertStringContainsString('https://darkwaar.com/games/aftertrace', $gameHtml);
            self::assertStringContainsString('data-youtube-id="Mm7xHmnJnKo"', $gameHtml);
            self::assertStringContainsString('youtube-nocookie.com/embed/', $gameHtml);
            self::assertFileDoesNotExist(self::$kernel->getProjectDir().'/dist/aftertrace/teaser.mp4');
        }
        self::assertFileDoesNotExist(self::$kernel->getProjectDir().'/dist/index.php');
        self::assertFileDoesNotExist(self::$kernel->getProjectDir().'/dist/.env');
    }

    public function testExportRejectsUnsafeUrlPrefixes(): void
    {
        self::bootKernel();
        $tester = new CommandTester((new Application(self::$kernel))->find('app:export-static'));
        foreach (['/../private', '//external.example', '/x?token=foo', 'https://example.org'] as $path) {
            $tester->execute(['--base-path' => $path]);
            self::assertSame(Command::INVALID, $tester->getStatusCode());
        }
    }
}
