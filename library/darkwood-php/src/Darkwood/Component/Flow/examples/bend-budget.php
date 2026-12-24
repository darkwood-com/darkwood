<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $paths): array {
        $groups = [];
        foreach ($paths as $path) {
            $steps = array_map(static fn ($a, $b) => $b - $a, array_slice($path, 0, -1), array_slice($path, 1));
            $turns = 0;
            foreach ($steps as $i => $step) {
                if ($i && $step !== $steps[$i - 1]) {
                    ++$turns;
                }
            }
            $groups[$steps[0] === 1 ? 'Right' : 'Up'][] = $turns;
        }
        return $groups;
    };
    yield static function (array $groups): void {
        foreach ($groups as $start => $values) {
            printf("%s: %d routes, %d bends at best\n", $start, count($values), min($values));
        }
    };
});

// Twelve complete walks, numbered from 0 at A1 to 24 at E5 in row order.
$pipeline(new Ip([
    [20, 21, 22, 23, 24, 19, 14, 9, 4, 3, 2, 1, 0, 5, 6, 11, 10, 15, 16, 17, 18, 13, 8, 7],
    [20, 15, 10, 11, 6, 5, 0, 1, 2, 3, 4, 9, 14, 19, 24, 23, 22, 21, 16, 17, 18, 13, 8, 7],
    [20, 21, 22, 23, 24, 19, 14, 9, 4, 3, 8, 13, 18, 17, 16, 15, 10, 11, 6, 5, 0, 1, 2, 7],
    [20, 21, 22, 17, 16, 15, 10, 11, 6, 5, 0, 1, 2, 3, 4, 9, 14, 19, 24, 23, 18, 13, 8, 7],
    [20, 21, 22, 23, 24, 19, 14, 13, 18, 17, 16, 15, 10, 11, 6, 5, 0, 1, 2, 3, 4, 9, 8, 7],
    [20, 21, 22, 23, 24, 19, 18, 17, 16, 15, 10, 11, 6, 5, 0, 1, 2, 3, 4, 9, 14, 13, 8, 7],
    [20, 15, 10, 5, 0, 1, 2, 3, 4, 9, 8, 13, 14, 19, 24, 23, 18, 17, 22, 21, 16, 11, 6, 7],
    [20, 15, 10, 5, 0, 1, 6, 11, 16, 21, 22, 17, 18, 23, 24, 19, 14, 13, 8, 9, 4, 3, 2, 7],
    [20, 21, 16, 15, 10, 11, 6, 5, 0, 1, 2, 3, 4, 9, 14, 19, 24, 23, 22, 17, 18, 13, 8, 7],
    [20, 21, 22, 17, 18, 23, 24, 19, 14, 13, 8, 9, 4, 3, 2, 1, 0, 5, 10, 15, 16, 11, 6, 7],
    [20, 15, 10, 11, 16, 21, 22, 17, 18, 23, 24, 19, 14, 13, 8, 9, 4, 3, 2, 1, 0, 5, 6, 7],
    [20, 15, 16, 21, 22, 17, 18, 23, 24, 19, 14, 13, 8, 9, 4, 3, 2, 1, 0, 5, 10, 11, 6, 7],
]));
$pipeline->await();
