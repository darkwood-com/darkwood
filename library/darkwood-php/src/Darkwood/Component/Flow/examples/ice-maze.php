<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $map): array {
        $degrees = [];
        for ($y = 1; $y < count($map) - 1; $y += 2) {
            for ($x = 1; $x < strlen($map[$y]) - 1; $x += 2) {
                $walls = $map[$y - 1][$x].$map[$y + 1][$x].$map[$y][$x - 1].$map[$y][$x + 1];
                $degrees[] = 4 - substr_count($walls, '#');
            }
        }

        return $degrees;
    };
    yield static function (array $degrees): array {
        return [count($degrees), intdiv(array_sum($degrees), 2), array_count_values($degrees)[1] ?? 0];
    };
    yield static function (array $summary): void {
        printf("%d rooms, %d passages, %d dead ends\n", ...$summary);
    };
});

$pipeline(new Ip(file(__DIR__.'/ice-maze.txt', FILE_IGNORE_NEW_LINES)));
$pipeline->await();
