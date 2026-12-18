<?php

declare(strict_types=1);

namespace App\Service;

use SimpleXMLElement;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

use function count;
use function dirname;

final readonly class PublishedPodcasts
{
    public const string FEED_URL = 'https://anchor.fm/s/1010b56b0/podcast/rss';
    public const string COVER_URL = 'https://d3t3ozftmdmh3i.cloudfront.net/staging/podcast_uploaded_nologo/43024876/43024876-1739202516738-8015743dd02f1.jpg';

    private const string ITUNES_NAMESPACE = 'http://www.itunes.com/dtds/podcast-1.0.dtd';

    public function __construct(
        private HttpClientInterface $httpClient,
        private CacheInterface $cache,
    ) {}

    /** @return ?array<string, array{id: string, title: string, description: string, audio_file: string, audio_bytes: int, cover: string, published: int, duration: string}> */
    public function episodes(): ?array
    {
        $external = $this->cache->get('darkwood_podcast_published_episodes', function (ItemInterface $cacheItem): ?array {
            $cacheItem->expiresAfter(60);

            try {
                $response = $this->httpClient->request('GET', self::FEED_URL, ['max_duration' => 6]);
                $xml = $response->getContent();
            } catch (ExceptionInterface) {
                return null;
            }

            $feed = @simplexml_load_string($xml, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
            if ($feed === false || !isset($feed->channel) || strcasecmp(trim((string) $feed->channel->title), 'Darkwood Podcast') !== 0) {
                return null;
            }

            $episodes = [];
            foreach ($feed->channel->item as $item) {
                $guid = trim((string) $item->guid);
                $title = trim((string) $item->title);
                $audio = (string) $item->enclosure['url'];
                $published = strtotime((string) $item->pubDate);
                $length = (int) $item->enclosure['length'];
                if ($guid === '' || $title === '' || !self::isHttpsUrl($audio) || $published === false || $length <= 0) {
                    continue;
                }

                $itunes = $item->children(self::ITUNES_NAMESPACE);
                $cover = (string) $itunes->image->attributes()?->href;
                $episodes[$guid] = [
                    'id' => $guid,
                    'title' => $title,
                    'description' => trim(html_entity_decode(strip_tags((string) $item->description), ENT_QUOTES | ENT_HTML5, 'UTF-8')),
                    'audio_file' => $audio,
                    'audio_bytes' => $length,
                    'cover' => self::isHttpsUrl($cover) ? $cover : self::COVER_URL,
                    'published' => $published,
                    'duration' => (string) $itunes->duration,
                ];
            }

            if ($episodes === [] && count($feed->channel->item) > 0) {
                return null;
            }

            $cacheItem->expiresAfter(3600);

            return $episodes;
        });

        $local = self::dailyEpisodes();
        if (null === $external && [] === $local) {
            return null;
        }

        $episodes = ($external ?? []) + $local;
        uasort($episodes, static fn (array $a, array $b): int => $b['published'] <=> $a['published']);

        return $episodes;
    }

    /** @return array<string, array{id: string, title: string, description: string, audio_file: string, audio_bytes: int, cover: string, published: int, duration: string}> */
    public static function dailyEpisodes(): array
    {
        $directory = dirname(__DIR__, 2);
        $catalogue = json_decode(file_get_contents($directory . '/config/daily-podcasts.json'), true, flags: JSON_THROW_ON_ERROR);
        $local = [];
        foreach ($catalogue as $id => $entry) {
            $name = basename($entry['file']);
            $path = $directory . '/public/daily-audio/' . $name;
            $published = strtotime($entry['publishedAt']);
            if (!$published || $published > time() || !is_file($path) || !filesize($path)) {
                continue;
            }

            $local[$id] = [
                'id' => $id,
                'title' => $entry['title'],
                'description' => $entry['description'],
                'audio_file' => 'https://podcast.darkwood.com/daily-audio/' . rawurlencode($name),
                'audio_bytes' => filesize($path),
                'cover' => self::COVER_URL,
                'published' => $published,
                'duration' => $entry['duration'],
            ];
        }

        return $local;
    }

    private static function isHttpsUrl(string $url): bool
    {
        return filter_var($url, FILTER_VALIDATE_URL) !== false && parse_url($url, PHP_URL_SCHEME) === 'https';
    }
}
