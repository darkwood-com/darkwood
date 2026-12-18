<?php

declare(strict_types=1);

namespace App;

use Composer\CaBundle\CaBundle;
use Darkwood\Bundle\DarkwoodBundle\Api\PublicReadingClient;
use LengthException;
use RuntimeException;
use Symfony\Component\HttpClient\HttpClient;
use Symfony\Contracts\HttpClient\HttpClientInterface;
use Throwable;
use UnexpectedValueException;

use function array_slice;
use function count;
use function dirname;
use function in_array;
use function is_string;

final readonly class Sync
{
    public const int PAGE = 6;
    public string $target;
    private string $origin;
    private HttpClientInterface $http;
    private PublicReadingClient $client;

    public function __construct(private Library $library)
    {
        [$this->target,$this->origin] = require dirname(__DIR__) . '/config/target.php';
        $options = ['max_redirects' => 0, 'max_duration' => 3.0, 'timeout' => 2.0];
        if (isset($_SERVER['NATIVELLA_DATA_DIR'])) {
            $options['cafile'] = CaBundle::getBundledCaBundlePath();
        }
        $this->http = HttpClient::create($options);
        $this->client = new PublicReadingClient($this->http, $this->origin);
    }

    public function update(string $locale, int $page, ?string $detail = null): void
    {
        $old = $this->library->edition($locale);
        $current = $this->client->read('articles', $locale, ['offset' => ($page - 1) * self::PAGE, 'limit' => self::PAGE]);
        $products = $this->client->read('products', $locale);
        $items = array_column($current, null, 'id');
        $ids = array_keys($old['articles']);
        if ($detail !== null) {
            array_unshift($ids, $detail);
        }
        $missing = array_slice(array_diff(array_unique($ids), array_keys($items)), 0, 24);
        if ($missing !== []) {
            $items += array_column($this->client->read('articles', $locale, ['ids' => implode(',', $missing)]), null, 'id');
        }
        if ($detail !== null && isset($items[$detail])) {
            $items = [$detail => $items[$detail]] + $items;
        }
        $items = array_slice($items, 0, 24, true);
        $pages = [$page => array_column($current, 'id')] + $old['pages'];
        foreach ($pages as $number => $list) {
            $pages[$number] = array_values(array_intersect($list, array_keys($items)));
            if (!$pages[$number] && $number !== $page) {
                unset($pages[$number]);
            }
        }
        $images = [];
        $deadline = microtime(true) + 5;
        foreach ($items as $id => &$item) {
            $item['files'] = [];
            foreach (array_unique([$item['cover'], ...$item['illustrations']]) as $url) {
                if (!is_string($url) || !preg_match('~^https://blog\.darkwood\.com/media/articles/[A-Za-z0-9_-]+\.(png|webp|jpe?g|avif)$~iD', $url)) {
                    continue;
                }
                $key = hash('sha256', $url . "\n" . $item['modified']);
                if (!isset($images[$key]) && !$this->library->image($key)) {
                    try {
                        if (microtime(true) > $deadline || count($images) >= 10) {
                            throw new RuntimeException();
                        }
                        $images[$key] = $this->download($url);
                    } catch (Throwable) {
                        $key = $old['articles'][$id]['files'][$url] ?? null;
                    }
                }
                if ($key) {
                    $item['files'][$url] = $key;
                }
            }
        }
        unset($item);
        $this->library->replace($locale, ['articles' => $items, 'products' => array_column($products, null, 'id'),
            'time' => time(), 'pages' => $pages], $images);
    }

    private function download(string $url): array
    {
        if ($this->target === 'development') {
            $url = $this->origin . parse_url($url, PHP_URL_PATH);
        }
        $response = $this->http->request('GET', $url, ['on_progress' => static function (int $size): void {
            if ($size > 2097152) {
                throw new LengthException();
            }
        }]);
        $bytes = $response->getContent();
        $image = @getimagesizefromstring($bytes);
        if (!$image || $image[0] * $image[1] > 16000000 || !in_array($image['mime'], ['image/png', 'image/jpeg', 'image/webp', 'image/avif'], true)) {
            throw new UnexpectedValueException();
        }

        return [$image['mime'], $bytes];
    }
}
