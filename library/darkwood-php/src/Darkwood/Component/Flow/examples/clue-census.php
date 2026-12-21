<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $grid): array {
        $plans = [[]];
        foreach ($grid as $row => $line) {
            $next = [];
            foreach ($plans as $plan) {
                foreach (str_split($line) as $column => $district) {
                    if (isset($plan[$column]) || in_array($district, $plan, true)) {
                        continue;
                    }
                    if ($row && abs(array_key_last($plan) - $column) === 1) {
                        continue;
                    }
                    $next[] = $plan + [$column => $district];
                }
            }
            $plans = $next;
        }

        return $plans;
    };
    yield static function (array $plans): array {
        $pairs = [];
        foreach ($plans as $plan) {
            $prior = [];
            foreach (array_keys($plan) as $row => $column) {
                $cell = chr(65 + $column).($row + 1);
                foreach ($prior as $first) {
                    $key = $first.' '.$cell;
                    $pairs[$key] = ($pairs[$key] ?? 0) + 1;
                }
                $prior[] = $cell;
            }
        }

        return array_count_values($pairs);
    };
    yield static function (array $histogram): void {
        ksort($histogram);
        foreach ($histogram as $count => $pairs) {
            printf("%d completions per pair: %d pairs\n", $count, $pairs);
        }
    };
});

$pipeline(new Ip(['AAABBCC', 'AABBBCC', 'ADDBBCC', 'DDDEECC', 'DDFEEGG', 'FFFEGGG', 'FFFEGGG']));
$pipeline->await();
