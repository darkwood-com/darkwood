<?php

declare(strict_types=1);

namespace App\Tests;

use App\Entity\Article;
use App\Entity\ArticleTranslation;
use App\Enum\ArticleType;
use App\Service\BlogArticleService;
use SplFileInfo;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\Filesystem\Filesystem;
use Twig\Environment;

use function array_slice;
use function dirname;

final class ArticleCoverTest extends WebTestCase
{
    public function testEditorialVideoUpdatesOnlyTheSharedMetadata(): void
    {
        $service = $this->getMockBuilder(BlogArticleService::class)
            ->disableOriginalConstructor()
            ->onlyMethods(['save'])
            ->getMock()
        ;
        $service->expects(self::exactly(2))->method('save')->willReturnArgument(0);
        foreach ([ArticleType::Watch, ArticleType::Creator] as $type) {
            $article = new Article();
            $article->setType($type);
            $translation = new ArticleTranslation();
            $translation->setLocale('fr');
            $translation->setContent('Free content');
            $translation->setPremiumContent('Premium content');
            $article->addTranslation($translation);
            $article->setMetadata(['generated_cover_files' => ['fr' => 'cover.webp']]);

            self::assertSame('x-LXimv_jJA', $service->updateEditorialVideo($article, $type, 'x-LXimv_jJA')['youtube_short_id']);
            $service->updateEditorialVideo($article, $type, 'x-LXimv_jJA');
            $service->setEditorialMetadata($article, ['editorial_note' => 'revised', 'youtube_short_id' => 'ignored']);

            self::assertSame('Free content', $translation->getContent());
            self::assertSame('Premium content', $translation->getPremiumContent());
            self::assertSame([
                'generated_cover_files' => ['fr' => 'cover.webp'],
                'youtube_short_id' => 'x-LXimv_jJA',
                'editorial_note' => 'revised',
            ], $article->getMetadata());
        }
    }

    public function testGeneratedCoverReplacesSourceCoversButKeepsValidGeneratedCovers(): void
    {
        self::bootKernel();
        $service = self::getContainer()->get(BlogArticleService::class);
        $media = self::getContainer()->getParameter('kernel.project_dir') . '/public/media/articles';
        $filesystem = new Filesystem();
        $name = 'editorial-cover-test-' . bin2hex(random_bytes(6)) . '.png';
        $original = $media . '/' . $name;
        $article = new Article();
        $article->setType(ArticleType::Creator);
        $translations = [];
        foreach (['fr', 'en'] as $locale) {
            $translation = new ArticleTranslation();
            $translation->setLocale($locale);
            $translation->setTitle('Editorial cover test');
            $translation->setImageName($name);
            $article->addTranslation($translation);
            $translations[$locale] = $translation;
        }
        $article->setMetadata(['generated_cover_files' => ['en' => $name]]);

        try {
            $filesystem->mkdir($media);
            $image = imagecreatetruecolor(32, 32);
            self::assertTrue(imagepng($image, $original));
            imagefill($image, 0, 0, 0x25445E);
            ob_start();
            imagepng($image);
            $generated = (string) ob_get_clean();
            $payload = ['editorial_cover' => base64_encode($generated)];
            $inspection = $service->updateEditorialCover($article, ArticleType::Creator, []);
            self::assertSame(['en'], $inspection['generated_cover_locales']);
            self::assertSame(['fr', 'en'], $inspection['translation_locales']);
            self::assertSame([], $service->applyEditorialCover($article, $payload));
            self::assertSame(['fr'], $service->applyEditorialCover($article, $payload + [
                'metadata' => ['cover_generation' => ['status' => 'generated']],
            ]));
            self::assertSame($generated, $translations['fr']->getImage()->getContent());
            self::assertNull($translations['en']->getImage());
        } finally {
            $file = $translations['fr']->getImage();
            $filesystem->remove($file instanceof SplFileInfo ? [$original, $file->getPathname()] : $original);
        }
    }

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
