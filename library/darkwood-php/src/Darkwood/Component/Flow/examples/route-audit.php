<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $traces): array {
        return array_map(static fn (array $minutes): int => array_sum($minutes), $traces);
    };
    yield static function (array $totals): array {
        asort($totals);
        $best = min($totals);

        return array_map(static fn (int $time): array => [$time, $time - $best], $totals);
    };
    yield static function (array $report): void {
        foreach ($report as $channel => [$time, $delay]) {
            printf("%s: %d min (+%d)\n", $channel, $time, $delay);
        }
    };
});

$pipeline(new Ip([
    'Preview + RSS' => [2, 4, 5, 7, 1, 2],
    'Review + digest' => [2, 4, 2, 3, 4, 1],
    'Review + RSS' => [2, 4, 2, 3, 1, 2],
]));
$pipeline->await();
