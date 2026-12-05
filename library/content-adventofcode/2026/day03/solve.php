<?php

declare(strict_types=1);

return [
    'part1' => static function (string $input): int {
        $grid = preg_split('/\R/', trim($input));
        $height = count($grid);
        $width = strlen($grid[0]);
        $squares = 0;

        foreach ($grid as $row => $top) {
            for ($side = 1; $side < min($height - $row, $width); ++$side) {
                $bottom = $grid[$row + $side];
                for ($left = 0; $left + $side < $width; ++$left) {
                    $right = $left + $side;
                    if ($top[$left] === '#' && $bottom[$left] === '#'
                        && $top[$right] === '#' && $bottom[$right] === '#'
                    ) {
                        ++$squares;
                    }
                }
            }
        }

        return $squares;
    },
    'part2' => static function (string $input): int {
        $grid = preg_split('/\R/', trim($input));
        $trees = [];

        foreach ($grid as $y => $row) {
            for ($x = 0, $width = strlen($row); $x < $width; ++$x) {
                if ($row[$x] === '#') {
                    $trees[] = [$x, $y];
                }
            }
        }

        $diagonals = 0;
        $treeCount = count($trees);
        foreach ($trees as $i => [$x1, $y1]) {
            for ($j = $i + 1; $j < $treeCount; ++$j) {
                [$x2, $y2] = $trees[$j];
                $sumX = $x1 + $x2;
                $sumY = $y1 + $y2;
                $dx = $x2 - $x1;
                $dy = $y2 - $y1;

                if (($sumX + $dy) % 2 !== 0) {
                    continue;
                }

                // Both diagonals share a midpoint. Rotate the first one by 90 degrees.
                $leftX = intdiv($sumX - $dy, 2);
                $leftY = intdiv($sumY + $dx, 2);
                $rightX = intdiv($sumX + $dy, 2);
                $rightY = intdiv($sumY - $dx, 2);
                // PHP string offsets wrap around for negative indices.
                if (min($leftX, $leftY, $rightX, $rightY) < 0) {
                    continue;
                }
                if (($grid[$leftY][$leftX] ?? '.') === '#' && ($grid[$rightY][$rightX] ?? '.') === '#') {
                    ++$diagonals;
                }
            }
        }

        return intdiv($diagonals, 2);
    },
];
