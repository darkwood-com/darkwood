<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $rows): array {
        $grid = implode('', $rows);
        $scores = [];
        $visit = static function (string $state, int $points) use (&$visit, &$scores): void {
            $i = strspn($state, '#');
            if ($i === 36) {
                $scores[] = $points;
                return;
            }
            foreach ([$i + 1, $i + 6] as $j) {
                if ($j >= 36 || ($j === $i + 1 && $i % 6 === 5) || $state[$j] === '#') {
                    continue;
                }
                $next = $state;
                $next[$i] = $next[$j] = '#';
                $visit($next, $points + (int) ($state[$i] === $state[$j]));
            }
        };
        $visit($grid, 0);
        return $scores;
    };
    yield static function (array $scores): array {
        $bins = array_count_values($scores);
        ksort($bins);
        return $bins;
    };
    yield static function (array $bins): void {
        foreach ($bins as $score => $count) {
            printf("%2d points %2d %s\n", $score, $count, str_repeat('*', $count));
        }
        printf("%d windows\n", array_sum($bins));
    };
});

$pipeline(new Ip(['BBCAAC', 'C#CA#A', 'CACACB', 'BACAAA', 'C#BC#A', 'CBBCCB']));
$pipeline->await();
