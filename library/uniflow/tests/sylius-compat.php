<?php

declare(strict_types=1);

use Behat\Transliterator\Transliterator;
use Doctrine\Common\Comparable;
use Gedmo\Sluggable\Util\Urlizer;
use Http\Discovery\MessageFactoryDiscovery;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\StreamFactoryDiscovery;
use Sylius\Component\Core\Formatter\StringInflector;
use Sylius\Component\Core\Model\ProductVariant;
use Sylius\Component\Core\Model\Taxon;

require dirname(__DIR__) . '/vendor/autoload.php';

$check = static function (bool $valid, string $message): void {
    if (!$valid) {
        throw new RuntimeException($message);
    }
};

// These contracts are intentionally limited to the audited consumers.
$lock = json_decode(file_get_contents(dirname(__DIR__) . '/composer.lock'), true, flags: JSON_THROW_ON_ERROR);
foreach (['behat/transliterator', 'doctrine/common', 'php-http/message-factory'] as $name) {
    $consumers = [];
    foreach ([...$lock['packages'], ...$lock['packages-dev']] as $package) {
        $check($package['name'] !== $name, "Unexpected installation of {$name}");
        if (isset($package['require'][$name])) {
            $consumers[] = $package['name'];
        }
    }
    $check(['sylius/sylius'] === $consumers, "Review the compatibility layer for {$name}");
}

foreach ([Taxon::class, ProductVariant::class] as $class) {
    $first = new $class();
    $second = new $class();
    $first->setCode('blue');
    $second->setCode('blue');
    $check($first instanceof Comparable && 0 === $first->compareTo($second), $class);
    $second->setCode('green');
    $check(0 !== $first->compareTo($second), $class);
}

$check('creme-brulee' === StringInflector::nameToSlug('Crème brûlée'), 'Sylius slug');
$check('muenchen-oel' === Urlizer::urlize('München & Öl'), 'Gedmo URL');
$check('munchen-ol' === Transliterator::transliterate('München & Öl'), 'German slug');
$check('lete_a_paris' === Transliterator::transliterate("L'été_à Paris", '_'), 'French slug');

// Construct messages only. No transport, account or payment credentials.
$factory = MessageFactoryDiscovery::find();
$body = StreamFactoryDiscovery::find()->createStream('sample');
$request = $factory->createRequest('POST', 'https://example.invalid/', ['X-Check' => 'ok'], $body);
$check('sample' === (string) $request->getBody() && 'ok' === $request->getHeaderLine('X-Check'), 'Payum request');
$check(201 === $factory->createResponse(201)->getStatusCode(), 'Payum response');
$check('GET' === Psr17FactoryDiscovery::findRequestFactory()->createRequest('GET', '/')->getMethod(), 'PSR-17');

echo "Sylius compatibility checks passed.\n";
