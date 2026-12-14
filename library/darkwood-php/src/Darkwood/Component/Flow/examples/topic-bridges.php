<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

// A small snapshot of the catalog. Each card is a potential intermediate stop.
$cards = [
    'crypto-trade' => ['finance', 'php', 'web'],
    'darkwood-portal' => ['php', 'symfony', 'web'],
    'darkwood-showreel' => ['demo', 'php', 'showreel', 'symfony', 'web'],
    'uniflow' => ['php', 'platform', 'sylius', 'workflow'],
];
$ignored = $argv[1] ?? '';
$pipeline = (new FlowFactory())->create(static function () use ($ignored) {
    yield static function (array $cards) use ($ignored): array {
        return array_map(static fn (array $topics): array => array_diff($topics, [$ignored]), $cards);
    };
    yield static function (array $cards): array {
        $routes = [];
        foreach ($cards as $id => $topics) {
            $left = array_intersect(['algorithms', 'php', 'rust'], $topics);
            $right = array_intersect(['laravel', 'presentation', 'publication', 'web'], $topics);
            if ($left && $right) {
                $routes[] = implode(',', $left).' -> '.$id.' -> '.implode(',', $right);
            }
        }

        return $routes;
    };
    yield static function (array $routes): void {
        echo implode(PHP_EOL, $routes ?: ['No two-hop route']).PHP_EOL;
    };
});
$pipeline(new Ip($cards));
$pipeline->await();
