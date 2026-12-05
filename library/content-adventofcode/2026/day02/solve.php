<?php

declare(strict_types=1);

$colors = str_split('roygbv');

return [
    'part1' => static function (string $input) use ($colors): int {
        $colorPositions = array_flip($colors);
        $position = $colorPositions['r'];
        $distance = 0;

        foreach (str_split(trim($input)) as $color) {
            $next = $colorPositions[$color] ?? throw new InvalidArgumentException('Unknown waypoint color.');
            $steps = ($next - $position + 6) % 6;
            // Each instruction moves forward, even to another waypoint of the same color.
            $distance += $steps === 0 ? 6 : $steps;
            $position = $next;
        }

        return $distance;
    },
    'part2' => static function (string $input) use ($colors): int {
        $counts = array_count_values(str_split(trim($input)));
        $cycleLength = count($colors);
        $position = 0;
        $distance = 0;

        // Once a color is reached, the greedy rule uses all its remaining instructions.
        for ($offset = 0; $offset < $cycleLength; ++$offset) {
            $next = ($cycleLength - $offset) % $cycleLength;
            $count = $counts[$colors[$next]] ?? 0;
            if ($count === 0) {
                continue;
            }

            $firstSteps = ($next - $position + $cycleLength) % $cycleLength ?: $cycleLength;
            $distance += $firstSteps + ($count - 1) * $cycleLength;
            $position = $next;
        }

        return $distance;
    },
];
