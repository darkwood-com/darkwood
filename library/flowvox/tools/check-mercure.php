<?php

declare(strict_types=1);

use App\Infrastructure\Mercure\MercureSubscribeUrlFactory;
use App\Kernel;
use Symfony\Component\HttpFoundation\Request;

require dirname(__DIR__).'/vendor/autoload.php';

// Exercise the real Symfony services without contacting the hub or using credentials.
$_SERVER['MERCURE_JWT_SECRET'] = bin2hex(random_bytes(32));
$_SERVER['MERCURE_URL'] = $_SERVER['MERCURE_PUBLIC_URL'] = 'http://localhost:3000/.well-known/mercure';
$kernel = new Kernel('test', true);
$kernel->boot();
$services = $kernel->getContainer()->get('test.service_container');
$topics = ['https://example.test/one', 'https://example.test/two'];
$url = $services->get(MercureSubscribeUrlFactory::class)->create(Request::create('http://localhost'), $topics);
parse_str((string) parse_url($url, PHP_URL_QUERY), $query);

$permissions = static function (#[\SensitiveParameter] string $token): array {
    $payload = base64_decode(strtr(explode('.', $token)[1], '-_', '+/'), true);

    return json_decode($payload, true, flags: JSON_THROW_ON_ERROR)['mercure'];
};

if (2 !== substr_count($url, 'topic=') || ['subscribe' => $topics] !== $permissions($query['authorization'])) {
    throw new RuntimeException('Unexpected EventSource subscription permissions.');
}

$publisher = $services->get('mercure.hub.default')->getProvider();
if (['*'] !== $permissions($publisher->getJwt())['publish']) {
    throw new RuntimeException('Missing server publish permission.');
}

echo "Mercure subscription and publication grants OK\n";
