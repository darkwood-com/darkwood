<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Api;

use InvalidArgumentException;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use UnexpectedValueException;

use function count;
use function in_array;
use function is_array;
use function is_bool;
use function is_string;

/** Anonymous reads only. The origin belongs to the application configuration. */
final readonly class PublicReadingClient
{
    private ApiClient $urls;

    public function __construct(private HttpClientInterface $http, string $origin)
    {
        $this->urls = new ApiClient($http, $origin);
    }

    /**
     * @param array<string,int|string> $filters
     *
     * @return list<array<string,mixed>>
     */
    public function read(string $collection, string $locale, array $filters = [], ?string $id = null): array
    {
        if (!in_array($collection, ['articles', 'products'], true)
            || !in_array($locale, ['fr', 'en', 'de'], true)
            || (null !== $id && !preg_match('/^[a-z0-9-]+$/D', $id))) {
            throw new InvalidArgumentException('Invalid reading request.');
        }
        $url = $this->urls->url('/api/public/' . $collection . (null === $id ? '' : '/' . $id));
        $response = $this->http->request('GET', $url, [
            'query' => ['locale' => $locale] + $filters,
            'headers' => ['Accept' => 'application/json'],
            'max_redirects' => 0,
            'max_duration' => 5.0,
            'timeout' => 3.0,
            'on_progress' => static function (int $bytes): void {
                if ($bytes > 4194304) {
                    throw new UnexpectedValueException('Reading response too large.');
                }
            },
        ]);
        if (200 !== $response->getStatusCode() || !str_starts_with($response->getHeaders()['content-type'][0] ?? '', 'application/json')) {
            throw new UnexpectedValueException('Reading service unavailable.', $response->getStatusCode());
        }
        $body = $response->getContent();
        if (null === $id && !str_starts_with(ltrim($body), '[')) {
            throw new UnexpectedValueException('Expected a JSON collection.');
        }
        $rows = json_decode($body, true, 12, JSON_THROW_ON_ERROR);
        $rows = null === $id ? $rows : [$rows];
        if (!is_array($rows) || !array_is_list($rows) || count($rows) > 24) {
            throw new UnexpectedValueException('Invalid public collection.');
        }
        $seen = [];
        foreach ($rows as $item) {
            foreach (['id', 'title', 'type', 'content', 'excerpt', 'url', 'cover', 'published', 'modified'] as $field) {
                if (!is_string($item[$field] ?? null)) {
                    throw new UnexpectedValueException('Invalid public field.');
                }
            }
            if (($item['locale'] ?? null) !== $locale || isset($seen[$item['id']])
                || !preg_match('articles' === $collection ? '/^[1-9][0-9]{0,9}$/D' : '/^[a-z][a-z0-9-]{0,50}$/D', $item['id'])
                || (null !== $id && $item['id'] !== $id)
                || !is_array($item['illustrations'] ?? null) || !is_array($item['related'] ?? null)
                || !is_bool($item['available'] ?? null)) {
                throw new UnexpectedValueException('Invalid public reading.');
            }
            $seen[$item['id']] = true;
        }

        return $rows;
    }
}
