<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

require getenv('FLOW_AUTOLOAD') ?: dirname(__DIR__) . '/vendor/autoload.php';

// Inject one shared HttpClient for trusted URLs in an application.
/**
 * @param list<string> $urls
 *
 * @return Generator<int, string>
 */
function readWindow(HttpClientInterface $client, array $urls, int $width): Generator
{
    foreach (array_chunk($urls, $width, true) as $window) {
        $pending = [];

        try {
            foreach ($window as $key => $url) {
                $pending[$key] = $client->request('GET', $url, [
                    'user_data' => $key, 'timeout' => 2, 'max_duration' => 5, 'buffer' => false,
                ]);
            }
            $bodies = [];
            foreach ($client->stream($pending) as $response => $chunk) {
                $key = $response->getInfo('user_data');
                if ($chunk->isTimeout()) {
                    throw new RuntimeException("Idle timeout for request {$key}");
                }
                if ($chunk->isFirst() && 200 !== $response->getStatusCode()) {
                    throw new RuntimeException("Unexpected HTTP status for request {$key}");
                }
                $bodies[$key] = ($bodies[$key] ?? '') . $chunk->getContent();
                if (strlen($bodies[$key]) > 65536) {
                    throw new LengthException("Response {$key} too large");
                }
                if ($chunk->isLast()) {
                    unset($pending[$key]);
                    yield $key => $bodies[$key];
                    unset($bodies[$key]);
                }
            }
        } finally {
            foreach ($pending as $response) {
                $response->cancel();
            }
        }
    }
}

$client = new MockHttpClient(static fn () => new MockResponse(['{"price":', '12}']));
$totals = [];
$pipeline = (new FlowFactory())->create(static function () use (&$totals) {
    yield static fn (array $row): array => [$row[0], json_decode($row[1], true, flags: JSON_THROW_ON_ERROR)['price']];
    yield static function (array $quote) use (&$totals): void {
        $totals[$quote[0]] = $quote[1] * 2;
    };
});

try {
    foreach (readWindow($client, array_fill(0, 7, 'https://example.invalid/quote'), 3) as $id => $body) {
        $pipeline(new Ip([$id, $body]));
        $pipeline->await();
    }
} catch (TransportExceptionInterface $error) {
    throw new RuntimeException('Quote transport failed', previous: $error);
}
ksort($totals);
if (array_fill(0, 7, 24) !== $totals) {
    throw new LogicException('Incomplete quote pipeline');
}
echo "Seven totals checked.\n";
