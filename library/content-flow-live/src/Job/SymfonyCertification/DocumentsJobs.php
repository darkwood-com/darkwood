<?php

declare(strict_types=1);

namespace App\Job\SymfonyCertification;

use App\EnumType\SymfonyCertification\CertificationEnumType;
use Flow\JobInterface;
use PharData;
use Symfony\AI\Store\Document\Metadata;
use Symfony\AI\Store\Document\TextDocument;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\Finder\Finder;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use ValueError;

use function sprintf;

/**
 * @implements JobInterface<CertificationEnumType, array<TextDocument>>
 */
class DocumentsJobs implements JobInterface
{
    public function __construct(
        private readonly HttpClientInterface $httpClient,
        private readonly HttpClientInterface $githubClient,
        private readonly CacheInterface $cache,
        #[Autowire('%kernel.cache_dir%/symfony_certification')]
        private readonly string $cacheDir,
    ) {}

    /** @param mixed $certificationType */
    public function __invoke($certificationType): array
    {
        if (!$certificationType instanceof CertificationEnumType) {
            throw new ValueError('Unsupported certification type');
        }

        return match ($certificationType) {
            CertificationEnumType::SYMFONY_7 => array_merge(
                $this->retrieveGithubDocuments('symfony', 'symfony', '', '7.0'),
                $this->retrieveGithubDocuments('symfony', 'symfony-docs', '', '7.0'),
                $this->retrieveGzDocuments('https://www.php.net/distributions/manual/php_manual_en.tar.gz'),
            ),
            CertificationEnumType::TWIG_3 => $this->retrieveGithubDocuments('twigphp', 'Twig', '', '3.x'),
            CertificationEnumType::SYLIUS_1 => $this->retrieveGithubDocuments('Sylius', 'Sylius', '', '1.14'),
        };
    }

    /**
     * Retrieves documents from GitHub repositories.
     * Note: GitHub API is rate limited:
     * - For authenticated requests: 5,000 requests per hour
     * - For unauthenticated requests: 60 requests per hour.
     *
     * @see https://docs.github.com/en/rest/using-the-rest-api/rate-limits-for-the-rest-api
     *
     * @return array<TextDocument>
     */
    private function retrieveGithubDocuments(string $owner, string $repo, string $path = '', string $ref = 'main'): array
    {
        $documents = [];
        $items = $this->cache->get('github_contents_' . md5(sprintf('/repos/%s/%s/contents/%s?ref=%s', $owner, $repo, $path, $ref)), function () use ($owner, $repo, $path, $ref): array {
            $response = $this->githubClient->request('GET', sprintf('/repos/%s/%s/contents/%s?ref=%s', $owner, $repo, $path, $ref));

            return $response->toArray();
        });

        foreach ($items as $item) {
            if ($item['type'] === 'file' && (
                str_ends_with($item['name'], '.php')
                || str_ends_with($item['name'], '.yml')
                || str_ends_with($item['name'], '.rst')
            )) {
                // Get file content
                $fileData = $this->cache->get('github_contents_' . md5($item['url']), function () use ($item): array {
                    $fileResponse = $this->githubClient->request('GET', $item['url']);

                    return $fileResponse->toArray();
                });

                $content = base64_decode($fileData['content'], true);
                if (false === $content) {
                    throw new ValueError('Invalid GitHub document encoding.');
                }
                $source = $item['url'];
                $documents[] = new TextDocument($source, $content, new Metadata([Metadata::KEY_SOURCE => $source]));
            }
            if ($item['type'] === 'dir') {
                $documents = array_merge(
                    $documents,
                    $this->retrieveGithubDocuments($owner, $repo, $item['path'], $ref)
                );
            }
        }

        return $documents;
    }

    /**
     * @return array<TextDocument>
     */
    private function retrieveGzDocuments(string $url): array
    {
        $documents = [];

        $filesystem = new Filesystem();

        // Download and save gz file
        $response = $this->httpClient->request('GET', $url);
        $gzContent = $response->getContent();
        $tempGzPath = $this->cacheDir . '/temp_' . uniqid() . '.tar.gz';
        $filesystem->dumpFile($tempGzPath, $gzContent);

        // Extract gz file
        $extractPath = $this->cacheDir . '/extract_' . uniqid();
        $filesystem->mkdir($extractPath);

        $phar = new PharData($tempGzPath);
        $phar->extractTo($extractPath);

        // Read files recursively
        $finder = new Finder();
        $finder->files()
            ->in($extractPath)
            ->name('*.html')
        ;

        foreach ($finder as $file) {
            $content = $filesystem->readFile($file->getPathname());

            $source = $url . '#' . $file->getFilename();
            $documents[] = new TextDocument($source, $content, new Metadata([Metadata::KEY_SOURCE => $source]));
        }

        // Cleanup
        $filesystem->remove($tempGzPath);
        $filesystem->remove($extractPath);

        return $documents;
    }
}
