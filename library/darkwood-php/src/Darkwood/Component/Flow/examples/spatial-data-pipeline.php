<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__) . '/vendor/autoload.php';

// Synthetic survey measurements in metres relative to a trail marker.
$readings = [[-3, 1, 8], [-1, 3, 12], [0, 0, 5], [2, 1, 15], [3, 2, 9], [4, 1, 7]];

$flow = (new FlowFactory())->create(static function () {
    yield static function (array $readings): array {
        return array_map(static fn (array $point): array => [-$point[1], $point[0], $point[2]], $readings);
    };

    yield static function (array $readings): array {
        $cells = [];
        foreach ($readings as [$x, $y, $brightness]) {
            $cell = sprintf('(%d, %d)', floor($x / 4), floor($y / 4));
            $cells[$cell][] = $brightness;
        }

        ksort($cells);

        return $cells;
    };

    yield static function (array $cells): void {
        foreach ($cells as $cell => $samples) {
            printf("Cell %s: %d readings, mean %.1f\n", $cell, count($samples), array_sum($samples) / count($samples));
        }
    };
});

$flow(new Ip($readings));
$flow->await();
