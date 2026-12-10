<?php

declare(strict_types=1);

$regionMinimum = static function (string $region): int {
    $rows = explode("\n", $region);
    $width = strlen($rows[0]);
    $size = count($rows) * $width;
    $grid = implode('', $rows);
    $robots = [];
    $shelters = [];
    foreach (str_split($grid) as $position => $tile) {
        if ($tile === '@') {
            $robots[] = $position;
        } elseif ($tile === 'S') {
            $shelters[] = $position;
        }
    }

    $assignments = [0 => 0];
    foreach ($robots as $robot) {
        $distances = [$robot => 0];
        $queue = [$robot];
        for ($i = 0; $i < count($queue); ++$i) {
            $position = $queue[$i];
            $column = $position % $width;
            $neighbors = [
                $position - $width,
                $position + $width,
                $column > 0 ? $position - 1 : -1,
                $column + 1 < $width ? $position + 1 : -1,
            ];
            foreach ($neighbors as $neighbor) {
                if ($neighbor < 0 || $neighbor >= $size || $grid[$neighbor] === '#' || isset($distances[$neighbor])) {
                    continue;
                }
                $distances[$neighbor] = $distances[$position] + 1;
                $queue[] = $neighbor;
            }
        }

        // Each mask remembers which shelters have already been assigned.
        $next = [];
        foreach ($shelters as $index => $shelter) {
            if (!isset($distances[$shelter])) {
                continue;
            }
            $bit = 1 << $index;
            foreach ($assignments as $used => $cost) {
                if (($used & $bit) !== 0) {
                    continue;
                }
                $mask = $used | $bit;
                $next[$mask] = min($next[$mask] ?? PHP_INT_MAX, $cost + $distances[$shelter]);
            }
        }
        if ($next === []) {
            throw new RuntimeException('No distinct reachable shelter assignment exists.');
        }
        $assignments = $next;
    }

    return min($assignments);
};

$regionProduct = static function (string $input, callable $minimum): int {
    $regions = explode("\n\n", trim(str_replace("\r\n", "\n", $input)));
    $product = 1;
    foreach ($regions as $region) {
        $product *= $minimum($region);
    }

    return $product;
};
$broadcastMinimum = require __DIR__.'/broadcast.php';

return [
    'part1' => static fn (string $input): int => $regionProduct($input, $regionMinimum),
    'part2' => static fn (string $input): int => $regionProduct($input, $broadcastMinimum),
];
