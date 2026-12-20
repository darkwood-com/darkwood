<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $lit): array {
        $state = array_fill(0, 23, 0);
        foreach ($lit as $i) {
            $state[$i] = 1;
        }
        $seen = [];
        $counts = [];
        while (!isset($seen[implode('', $state)])) {
            $seen[implode('', $state)] = true;
            $counts[] = array_sum($state);
            $next = [];
            foreach ($state as $i => $bit) {
                $next[] = ($state[($i + 22) % 23] + $bit + $state[($i + 1) % 23]) % 2;
            }
            $state = $next;
        }

        return $counts;
    };
    yield static function (array $counts): array {
        $histogram = array_count_values($counts);
        ksort($histogram);

        return $histogram;
    };
    yield static function (array $histogram): void {
        $energy = 0;
        foreach ($histogram as $lit => $frequency) {
            printf("%2d lamps: %d tick%s\n", $lit, $frequency, $frequency === 1 ? "" : "s");
            $energy += $lit * $frequency;
        }
        printf("%d ticks, %d lamp-ticks\n", array_sum($histogram), $energy);
    };
});

$pipeline(new Ip([0, 1, 4, 9, 16]));
$pipeline->await();
