<?php

declare(strict_types=1);

$components = static function (string $region): array {
    $rows = explode("\n", $region);
    $width = strlen($rows[0]);
    $grid = implode('', $rows);
    $size = strlen($grid);
    $seen = [];
    $models = [];

    foreach (str_split($grid) as $position => $tile) {
        if ($tile !== '@' || isset($seen[$position])) {
            continue;
        }

        $cells = [$position];
        $ids = [$position => 0];
        $moves = [];
        $goal = null;
        for ($i = 0; $i < count($cells); ++$i) {
            $cell = $cells[$i];
            $column = $cell % $width;
            if ($grid[$cell] === 'S') {
                if ($goal !== null) {
                    throw new RuntimeException('Expected one shelter per connected component.');
                }
                $goal = $i;
            }
            if ($i > 0 && $grid[$cell] === '@') {
                throw new RuntimeException('Expected one robot per connected component.');
            }

            $neighbors = [
                $cell - $width,
                $cell + $width,
                $column > 0 ? $cell - 1 : -1,
                $column + 1 < $width ? $cell + 1 : -1,
            ];
            foreach ($neighbors as $direction => $neighbor) {
                if ($neighbor < 0 || $neighbor >= $size || $grid[$neighbor] === '#') {
                    $moves[$i][$direction] = $i;
                    continue;
                }
                if (!isset($ids[$neighbor])) {
                    $ids[$neighbor] = count($cells);
                    $cells[] = $neighbor;
                }
                $moves[$i][$direction] = $ids[$neighbor];
            }
            $seen[$cell] = true;
        }

        if ($goal === null) {
            throw new RuntimeException('A robot cannot reach any shelter.');
        }

        $previous = [];
        foreach ($moves as $from => $destinations) {
            foreach ($destinations as $direction => $to) {
                $previous[$to][$direction][] = $from;
            }
        }
        $models[] = ['goal' => $goal, 'moves' => $moves, 'previous' => $previous];
    }

    return $models;
};

// Store distance + 1 in two bytes. Zero means the goal is unreachable.
$readDistance = static function (string $distances, int $index): int {
    $offset = 2 * $index;

    return (ord($distances[$offset]) | (ord($distances[$offset + 1]) << 8)) - 1;
};

$distancesToGoal = static function (array $a, array $b, array $c) use ($readDistance): array {
    $sizeB = count($b['moves']);
    $sizeC = count($c['moves']);
    $goal = ($a['goal'] * $sizeB + $b['goal']) * $sizeC + $c['goal'];
    $distances = str_repeat("\0", 2 * count($a['moves']) * $sizeB * $sizeC);
    $distances[2 * $goal] = "\1";
    $queue = [$goal];

    // Every predecessor in a transition must use the same broadcast direction.
    for ($i = 0; $i < count($queue); ++$i) {
        $state = $queue[$i];
        $cPosition = $state % $sizeC;
        $pair = intdiv($state, $sizeC);
        $bPosition = $pair % $sizeB;
        $aPosition = intdiv($pair, $sizeB);
        $nextDistance = $readDistance($distances, $state) + 2;
        if ($nextDistance > 65535) {
            throw new RuntimeException('The broadcast distance exceeds the table capacity.');
        }
        $low = chr($nextDistance & 255);
        $high = chr($nextDistance >> 8);
        for ($direction = 0; $direction < 4; ++$direction) {
            foreach ($a['previous'][$aPosition][$direction] ?? [] as $fromA) {
                foreach ($b['previous'][$bPosition][$direction] ?? [] as $fromB) {
                    foreach ($c['previous'][$cPosition][$direction] ?? [] as $fromC) {
                        $next = ($fromA * $sizeB + $fromB) * $sizeC + $fromC;
                        $offset = 2 * $next;
                        if ($distances[$offset] === "\0" && $distances[$offset + 1] === "\0") {
                            $distances[$offset] = $low;
                            $distances[$offset + 1] = $high;
                            $queue[] = $next;
                        }
                    }
                }
            }
        }
    }

    return [$sizeB, $sizeC, $distances];
};

return static function (string $region) use ($components, $distancesToGoal, $readDistance): int {
    $models = $components($region);
    $count = count($models);
    if ($count === 0) {
        return 0;
    }
    if ($count <= 3) {
        $dummy = ['goal' => 0, 'moves' => [[0, 0, 0, 0]], 'previous' => [[[0], [0], [0], [0]]]];
        [, , $distances] = $distancesToGoal($models[0], $models[1] ?? $dummy, $models[2] ?? $dummy);
        $minimum = $readDistance($distances, 0);
        if ($minimum < 0) {
            throw new RuntimeException('No broadcast reaches every shelter.');
        }

        return $minimum;
    }

    $tables = [];
    for ($a = 0; $a < $count - 2; ++$a) {
        for ($b = $a + 1; $b < $count - 1; ++$b) {
            for ($c = $b + 1; $c < $count; ++$c) {
                $tables[] = [$a, $b, $c, ...$distancesToGoal($models[$a], $models[$b], $models[$c])];
            }
        }
    }

    // The maximum exact distance over triples lower-bounds the full distance.
    $estimate = static function (array $state) use ($tables, $readDistance): int {
        $minimum = 0;
        foreach ($tables as [$a, $b, $c, $sizeB, $sizeC, $distances]) {
            $index = ($state[$a] * $sizeB + $state[$b]) * $sizeC + $state[$c];
            $distance = $readDistance($distances, $index);
            if ($distance < 0) {
                return PHP_INT_MAX;
            }
            $minimum = max($minimum, $distance);
        }

        return $minimum;
    };

    $search = static function (array $state, int $remaining, array &$visited, int &$nextIncrease) use (&$search, $models, $estimate): bool {
        $minimum = $estimate($state);
        if ($minimum === PHP_INT_MAX) {
            return false;
        }
        if ($minimum > $remaining) {
            $nextIncrease = min($nextIncrease, $minimum - $remaining);

            return false;
        }
        if ($minimum === 0) {
            return true;
        }

        $key = pack('V*', ...$state);
        if (($visited[$key] ?? -1) >= $remaining) {
            return false;
        }
        $visited[$key] = $remaining;

        for ($direction = 0; $direction < 4; ++$direction) {
            $next = [];
            foreach ($state as $i => $position) {
                $next[] = $models[$i]['moves'][$position][$direction];
            }
            if ($next !== $state && $search($next, $remaining - 1, $visited, $nextIncrease)) {
                return true;
            }
        }

        return false;
    };

    $start = array_fill(0, $count, 0);
    $limit = $estimate($start);
    if ($limit === PHP_INT_MAX) {
        throw new RuntimeException('No broadcast reaches every shelter.');
    }

    // Increasing the depth bound ensures the first solution is optimal.
    while (true) {
        $visited = [];
        $nextIncrease = PHP_INT_MAX;
        if ($search($start, $limit, $visited, $nextIncrease)) {
            return $limit;
        }
        if ($nextIncrease === PHP_INT_MAX) {
            throw new RuntimeException('No broadcast reaches every shelter.');
        }
        $limit += $nextIncrease;
    }
};
