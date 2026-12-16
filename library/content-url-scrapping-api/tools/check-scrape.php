<?php

declare(strict_types=1);

use App\Kernel;
use App\Service\PageSummary;
use Symfony\Component\HttpFoundation\Request;

if ('cli' !== PHP_SAPI || 'test' !== getenv('APP_ENV')) {
    throw new RuntimeException('Run in test mode only.');
}

require dirname(__DIR__).'/vendor/autoload.php';

$kernel = new Kernel('test', false);
$kernel->boot();
$service = new class extends PageSummary {
    public int $calls = 0;

    public function __construct() {}

    public function generate(string $url): string
    {
        ++$this->calls;
        if ('https://unavailable.example.test/' === $url) {
            throw new RuntimeException('private diagnostic');
        }

        return 'Sample TAGS: alpha, beta';
    }
};
$kernel->getContainer()->get('test.service_container')->set(PageSummary::class, $service);

foreach ([
    ['{"url":"https://example.test/"}', 200],
    ['{"url":"https://unavailable.example.test/"}', 500],
    ['{}', 422],
    ['{"url":"file:///invalid"}', 422],
    ['{"url":"https://a:b@example.test/"}', 422],
    ['{', 400],
] as [$body, $status]) {
    $request = Request::create('/api/scrape-url', 'POST', server: [
        'CONTENT_TYPE' => 'application/json',
        'HTTP_ACCEPT' => 'application/json',
    ], content: $body);
    $response = $kernel->handle($request);
    $payload = json_decode($response->getContent(), true, flags: JSON_THROW_ON_ERROR);
    if ($status !== $response->getStatusCode()
        || (200 === $status && ['url' => 'https://example.test/', 'summary' => 'Sample', 'tags' => ['alpha', 'beta']] !== $payload)
        || (500 === $status && (!isset($payload['error']) || str_contains($response->getContent(), 'private diagnostic')))) {
        throw new RuntimeException('Unexpected summary contract.');
    }
    echo "OK POST $status\n";
}
if (2 !== $service->calls) {
    throw new RuntimeException('Unexpected number of upstream calls.');
}
