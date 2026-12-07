<?php

declare(strict_types=1);

$parseGrid = static function (string $input): array {
    $adjacent = [];
    foreach (preg_split('/\R/', trim($input), -1, PREG_SPLIT_NO_EMPTY) as $line) {
        if (!preg_match('/^(\d+)-(\d+(?:,\d+)*)$/D', $line, $match)) {
            throw new InvalidArgumentException('Malformed connection in the grid.');
        }

        $light = (int) $match[1];
        foreach (explode(',', $match[2]) as $id) {
            $neighbor = (int) $id;
            $adjacent[$light][$neighbor] = true;
            $adjacent[$neighbor][$light] = true;
        }
    }

    return $adjacent;
};

$distancesFrom = static function (array $grid, int $start): array {
    $queue = new SplQueue();
    $queue->enqueue($start);
    $distances = [$start => 0];

    while (!$queue->isEmpty()) {
        $current = $queue->dequeue();
        foreach ($grid[$current] as $neighbor => $_) {
            if (!isset($distances[$neighbor])) {
                $distances[$neighbor] = $distances[$current] + 1;
                $queue->enqueue($neighbor);
            }
        }
    }

    return $distances;
};

$gridCorners = static function (array $grid): array {
    $corners = array_keys(array_filter($grid, static fn (array $neighbors): bool => count($neighbors) === 2));
    if (count($corners) !== 4) {
        throw new InvalidArgumentException('Expected four corners in the grid.');
    }

    return $corners;
};

$locateLight = static function (string $input, array $anchors, int $target) use ($parseGrid, $gridCorners, $distancesFrom): string {
    $grid = $parseGrid($input);
    $otherCorners = $gridCorners($grid);
    $origin = array_shift($otherCorners);
    $fromOrigin = $distancesFrom($grid, $origin);
    $sideCorner = $otherCorners[0];
    foreach ($otherCorners as $corner) {
        if ($fromOrigin[$corner] < $fromOrigin[$sideCorner]) {
            $sideCorner = $corner;
        }
    }

    $sideLength = $fromOrigin[$sideCorner];
    $fromSide = $distancesFrom($grid, $sideCorner);
    $local = [];
    foreach ([...array_keys($anchors), $target] as $light) {
        // With adjacent corners at (0,0) and (sideLength,0), d0 = x+y and d1 = sideLength-x+y.
        $x = intdiv($fromOrigin[$light] - $fromSide[$light] + $sideLength, 2);
        $local[$light] = [$x, $fromOrigin[$light] - $x];
    }

    $reference = array_key_first($anchors);
    [$baseX, $baseY] = $local[$reference];
    [$referenceX, $referenceY] = $anchors[$reference];

    // Axis swaps and sign changes give the eight rotations and reflections of the grid.
    foreach ([false, true] as $swapAxes) {
        foreach ([[1, 1], [1, -1], [-1, 1], [-1, -1]] as [$signX, $signY]) {
            $transform = static function (array $position) use ($baseX, $baseY, $referenceX, $referenceY, $swapAxes, $signX, $signY): array {
                $dx = $position[0] - $baseX;
                $dy = $position[1] - $baseY;
                if ($swapAxes) {
                    [$dx, $dy] = [$dy, $dx];
                }

                return [$referenceX + $signX * $dx, $referenceY + $signY * $dy];
            };

            foreach ($anchors as $light => $expected) {
                if ($transform($local[$light]) !== $expected) {
                    continue 2;
                }
            }

            return implode(',', $transform($local[$target]));
        }
    }

    throw new InvalidArgumentException('No grid orientation matches the anchor coordinates.');
};

return [
    'part1' => static function (string $input) use ($parseGrid, $gridCorners, $distancesFrom): int {
        $grid = $parseGrid($input);
        $corners = $gridCorners($grid);

        // Every farthest light is at most as distant as the farthest corner.
        $eccentricities = array_fill_keys(array_keys($grid), 0);
        foreach ($corners as $corner) {
            $distances = $distancesFrom($grid, $corner);
            if (count($distances) !== count($grid)) {
                throw new InvalidArgumentException('Expected a connected grid.');
            }

            foreach ($distances as $light => $distance) {
                $eccentricities[$light] = max($eccentricities[$light], $distance);
            }
        }

        $centers = array_keys($eccentricities, min($eccentricities), true);
        if (count($centers) !== 1) {
            throw new InvalidArgumentException('Expected a unique grid center.');
        }

        return $centers[0];
    },
    'part2' => static fn (string $input): string => $locateLight($input, [1 => [47, 30], 2 => [29, 59], 3 => [56, 35]], 2026),
];
