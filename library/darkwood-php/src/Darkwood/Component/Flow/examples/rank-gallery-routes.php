<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$routes = [
    'North' => [3, 1, 12],
    'South' => [6, 1, 2],
];

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $routes): array {
        return array_map(array_sum(...), $routes);
    };
    yield static function (array $totals): array {
        asort($totals, SORT_NUMERIC);

        return $totals;
    };
    yield static function (array $totals): void {
        foreach ($totals as $route => $steps) {
            printf("%s: %d steps\n", $route, $steps);
        }
    };
});

$pipeline(new Ip($routes));
$pipeline->await();
