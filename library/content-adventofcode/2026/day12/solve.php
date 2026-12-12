<?php

declare(strict_types=1);

$parseRooms = static function (string $input): array {
    $rooms = [];
    foreach (preg_split('/\R(?=Room ")/', trim($input)) as $block) {
        $lines = preg_split('/\R+/', trim($block));
        $header = array_shift($lines);
        if (!preg_match('/^Room "(.)":$/D', $header, $match) || count($lines) % 2 !== 0) {
            throw new InvalidArgumentException('Malformed room definition.');
        }

        $half = intdiv(count($lines), 2);
        $rooms[$match[1]] = [array_slice($lines, 0, $half), array_slice($lines, $half)];
    }

    return $rooms;
};

// A connected component with fewer than two outer doors cannot carry a
// path through this room. Keep exact costs between the remaining doors.
$summarize = static function (array $graph, array $outerDoors): array {
    $summary = [];
    $claimed = [];
    foreach ($outerDoors as $source => $door) {
        if (isset($claimed[$source])) {
            continue;
        }

        $frontier = [$source];
        $claimed[$source] = true;
        for ($i = 0; $i < count($frontier); ++$i) {
            foreach ($graph[$frontier[$i]] as [$neighbor]) {
                if (!isset($claimed[$neighbor])) {
                    $claimed[$neighbor] = true;
                    $frontier[] = $neighbor;
                }
            }
        }

        $ports = array_values(array_filter($frontier, static fn (int $node): bool => isset($outerDoors[$node])));
        if (count($ports) < 2) {
            continue;
        }

        $edges = [];
        foreach ($ports as $index => $start) {
            $targets = array_flip(array_slice($ports, $index + 1));
            if ($targets === []) {
                break;
            }
            $queue = new SplPriorityQueue();
            $queue->setExtractFlags(SplPriorityQueue::EXTR_BOTH);
            $queue->insert($start, 0);
            $distances = [$start => 0];
            while ($targets !== [] && !$queue->isEmpty()) {
                ['data' => $node, 'priority' => $priority] = $queue->extract();
                $distance = -$priority;
                if ($distance !== $distances[$node]) {
                    continue;
                }
                if (isset($targets[$node])) {
                    $edges[] = [$index, $index + 1 + $targets[$node], $distance];
                    unset($targets[$node]);
                }
                foreach ($graph[$node] as [$neighbor, $cost]) {
                    $next = $distance + $cost;
                    if ($next < ($distances[$neighbor] ?? PHP_INT_MAX)) {
                        $distances[$neighbor] = $next;
                        $queue->insert($neighbor, -$next);
                    }
                }
            }
        }

        $summary[] = [array_map(static fn (int $node): array => $outerDoors[$node], $ports), $edges];
    }

    return $summary;
};

$crossingDistance = static function (string $input, int $expansions) use ($parseRooms, $summarize): int {
    $rooms = $parseRooms($input);
    $layoutSize = count($rooms['T'][0]);
    $size = count($rooms['T'][1]);
    $tables = [];

    foreach ($rooms as $type => [, $floor]) {
        $graph = $doors = [];
        foreach ($floor as $y => $row) {
            for ($x = 0; $x < $size; ++$x) {
                if ($row[$x] !== '.') {
                    continue;
                }
                $node = $y * $size + $x;
                $graph[$node] ??= [];
                foreach ([$x > 0 ? $node - 1 : -1, $node - $size] as $neighbor) {
                    if (isset($graph[$neighbor])) {
                        $graph[$node][] = [$neighbor, 1];
                        $graph[$neighbor][] = [$node, 1];
                    }
                }
                $door = match (true) {
                    $y === 0 => [0, $x],
                    $x === $size - 1 => [1, $y],
                    $y === $size - 1 => [2, $x],
                    $x === 0 => [3, $y],
                    default => null,
                };
                if ($door !== null) {
                    $doors[$node] = $door;
                }
            }
        }
        $tables[$type] = $summarize($graph, $doors);
    }

    for ($level = 0; $level <= $expansions; ++$level) {
        $final = $level === $expansions;
        $next = [];
        foreach ($rooms as $type => [$layout]) {
            if ($final && $type !== 'T') {
                continue;
            }

            $graph = $doors = $neighbors = [];
            foreach ($layout as $y => $row) {
                for ($x = 0; $x < $layoutSize; ++$x) {
                    $cell = $y * $layoutSize + $x;
                    foreach ($tables[$row[$x]] as [$ports, $edges]) {
                        $first = count($graph);
                        foreach ($ports as [$side, $offset]) {
                            $node = count($graph);
                            $graph[] = [];
                            $outside = match ($side) {
                                0 => $y === 0,
                                1 => $x === $layoutSize - 1,
                                2 => $y === $layoutSize - 1,
                                3 => $x === 0,
                            };
                            if ($outside) {
                                if (!$final || $side % 2 === 1) {
                                    $doors[$node] = [$side, ($side % 2 === 1 ? $y : $x) * $size + $offset];
                                }
                                continue;
                            }

                            $neighbors[$cell][$side][$offset] = $node;
                            $adjacentCell = $cell + [-$layoutSize, 1, $layoutSize, -1][$side];
                            $peer = $neighbors[$adjacentCell][($side + 2) % 4][$offset] ?? null;
                            if ($peer !== null) {
                                $graph[$node][] = [$peer, 1];
                                $graph[$peer][] = [$node, 1];
                            }
                        }
                        foreach ($edges as [$left, $right, $cost]) {
                            $graph[$first + $left][] = [$first + $right, $cost];
                            $graph[$first + $right][] = [$first + $left, $cost];
                        }
                    }
                }
            }
            $next[$type] = $summarize($graph, $doors);
        }
        $tables = $next;
        $size *= $layoutSize;
    }

    $best = PHP_INT_MAX;
    foreach ($tables['T'] as [$ports, $edges]) {
        foreach ($edges as [$left, $right, $cost]) {
            if ($ports[$left][0] !== $ports[$right][0]) {
                $best = min($best, $cost);
            }
        }
    }

    return $best < PHP_INT_MAX ? $best : throw new RuntimeException('There is no path across the workshop.');
};

return [
    'part1' => static fn (string $input): int => $crossingDistance($input, 8),
    'part2' => static fn (string $input): null => null,
];
