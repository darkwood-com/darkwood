<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\ArticleTranslation;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;

use function array_slice;
use function dirname;

final class ArticleCoverTest extends WebTestCase
{
    public function testPortalImageFiltersPreserveTheirDimensionsInWebp(): void
    {
        $client = self::createClient();
        $public = self::getContainer()->getParameter('kernel.project_dir') . '/public';
        $filesystem = new Filesystem();
        $name = 'imagine-test-' . bin2hex(random_bytes(6));
        $source = $public . '/media/' . $name . '.png';
        $filters = [
            'admin_vichy' => [250, 250],
            'admin_list' => [50, 50],
            'user' => [50, 50],
            'user_profile' => [256, 256],
            'rss_cover' => [320, 200],
            'app_cover' => [768, 115],
            'hello_blog' => [350, 350],
        ];
        $generated = [];

        try {
            $filesystem->mkdir(dirname($source));
            $image = imagecreatetruecolor(800, 500);
            self::assertNotFalse($image);
            self::assertTrue(imagepng($image, $source));

            foreach ($filters as $filter => [$width, $height]) {
                $cacheUrl = '/media/cache/' . $filter . '/media/' . $name . '.webp';
                $cache = $public . $cacheUrl;
                $generated[] = $cache;

                $client->request('GET', '/media/cache/resolve/' . $filter . '/media/' . $name . '.png');
                self::assertResponseRedirects();
                self::assertStringEndsWith($cacheUrl, $client->getResponse()->headers->get('Location'));
                self::assertFileExists($cache);
                $size = getimagesize($cache);
                self::assertNotFalse($size);
                self::assertSame([$width, $height, IMAGETYPE_WEBP], array_slice($size, 0, 3), $filter);
            }
        } finally {
            $filesystem->remove([$source, ...$generated]);
        }
    }

    public function testArticleCardResolvesAndCachesASquareWebpCover(): void
    {
        $client = self::createClient();
        $projectDir = self::getContainer()->getParameter('kernel.project_dir');
        $twig = self::getContainer()->get(Environment::class);
        $filesystem = new Filesystem();
        $name = 'article-cover-test-' . bin2hex(random_bytes(6));
        $source = $projectDir . '/public/media/articles/' . $name . '.png';
        $cacheUrl = '/media/cache/article_cover_square/' . $name . '.webp';
        $cache = $projectDir . '/public' . $cacheUrl;
        $translation = new ArticleTranslation();
        $translation->setTitle('Article cover test');
        $translation->setImageName($name . '.png');

        try {
            $filesystem->mkdir(dirname($source));
            $image = imagecreatetruecolor(800, 500);
            self::assertNotFalse($image);
            self::assertTrue(imagepng($image, $source));

            $context = ['translation' => $translation, 'thumbnail' => true];
            $cover = (new Crawler($twig->render('blog/partials/article-cover.html.twig', $context)))->filter('img');
            self::assertSame('320', $cover->attr('width'));
            self::assertSame('320', $cover->attr('height'));
            self::assertSame('Article cover test', $cover->attr('alt'));
            self::assertSame('lazy', $cover->attr('loading'));
            self::assertNull($cover->attr('fetchpriority'));
            self::assertStringContainsString('/resolve/article_cover_square/', $cover->attr('src'));

            $client->request('GET', $cover->attr('src'));
            self::assertResponseRedirects();
            $location = $client->getResponse()->headers->get('Location');
            self::assertStringEndsWith($cacheUrl, $location);
            self::assertFileExists($cache);
            $size = getimagesize($cache);
            self::assertNotFalse($size);
            self::assertSame([320, 320, IMAGETYPE_WEBP], array_slice($size, 0, 3));

            $cover = (new Crawler($twig->render('blog/partials/article-cover.html.twig', $context)))->filter('img');
            self::assertStringEndsWith($cacheUrl, $cover->attr('src'));

            $priority = (new Crawler($twig->render('blog/partials/article-cover.html.twig', $context + ['prioritize_cover' => true])))->filter('img');
            self::assertSame('eager', $priority->attr('loading'));
            self::assertSame('high', $priority->attr('fetchpriority'));

            $detail = new Crawler($twig->render('blog/partials/article-cover.html.twig', ['translation' => $translation]));
            self::assertStringEndsWith('/media/articles/' . $name . '.png', $detail->filter('img')->attr('src'));
        } finally {
            $filesystem->remove([$source, $cache]);
        }
    }
}
