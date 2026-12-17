<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $runs): array {
        $totals = [];
        foreach ($runs as [$desk, $cost, $count]) {
            $totals[$desk] ??= [0, 0];
            $totals[$desk][0] += $cost;
            $totals[$desk][1] += $count;
        }

        return $totals;
    };
    yield static function (array $totals): void {
        foreach ($totals as $desk => [$cost, $count]) {
            printf("%s %s\n", $desk, $count ? number_format($cost / $count, 2).' cents' : 'undefined');
        }
    };
});

$pipeline(new Ip([['A', 300, 0], ['B', 800, 10], ['A', 300, 5], ['C', 200, 0]]));
$pipeline->await();
