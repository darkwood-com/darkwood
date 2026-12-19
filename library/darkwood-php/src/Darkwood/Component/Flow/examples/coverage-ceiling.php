<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $rows): array {
        $plans = [[0, 0, 0, 0]];
        foreach ($rows as $row) {
            [, $bm, $bc, $bp, $fm, $fc, $fp] = str_getcsv($row, escape: '');
            $next = $plans; // Skip this product.
            foreach ($plans as [$minutes, $credits, $points, $count]) {
                foreach ([[$bm, $bc, $bp], [$fm, $fc, $fp]] as [$m, $c, $p]) {
                    if ($minutes + $m <= 100 && $credits + $c <= 24) {
                        $next[] = [$minutes + $m, $credits + $c, $points + $p, $count + 1];
                    }
                }
            }
            $plans = $next;
        }

        return $plans;
    };
    yield static function (array $plans): array {
        $best = [];
        foreach ($plans as [, , $points, $count]) {
            $best[$count] = max($best[$count] ?? 0, $points);
        }
        ksort($best);

        return $best;
    };
    yield static function (array $best): void {
        foreach ($best as $count => $points) {
            printf("%d products: %d points\n", $count, $points);
        }
    };
});

$csv = $argv[1] ?? dirname(__DIR__, 6).'/content-adventofcode/2026/darkwood/day19/options.csv';
$pipeline(new Ip(array_slice(file($csv, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES), 1)));
$pipeline->await();
