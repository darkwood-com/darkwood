<?php

declare(strict_types=1);

$solve = static function (string $input, bool $requireSingleLoop): int {
    $rows = preg_split('/\R/', trim($input));
    $height = count($rows);
    $width = strlen($rows[0]);
    $tiles = '#|-F7LJ';
    $shapes = [0, 5, 10, 6, 12, 3, 9];
    $costs = [0, 2, 3, 5, 7, 11, 13];
    $allTraces = (1 << count($shapes)) - 2;
    $edgeDomains = [0, 0, 0, 0];
    foreach ($shapes as $shapeId => $mask) {
        for ($edge = 0; $edge < 4; ++$edge) {
            if ($mask & (1 << $edge)) {
                $edgeDomains[$edge] |= 1 << $shapeId;
            }
        }
    }

    $domains = [];
    $neighbours = [];
    $traceCount = 0;
    foreach ($rows as $y => $row) {
        if (strlen($row) !== $width || !preg_match('/^[.#|F7LJ-]+$/D', $row)) {
            throw new InvalidArgumentException('Malformed circuit board.');
        }
        foreach (str_split($row) as $x => $tile) {
            $index = $y * $width + $x;
            $domains[$index] = $tile === '.' ? $allTraces : 1 << strpos($tiles, $tile);
            $neighbours[$index] = [
                $y > 0 ? $index - $width : -1,
                $x + 1 < $width ? $index + 1 : -1,
                $y + 1 < $height ? $index + $width : -1,
                $x > 0 ? $index - 1 : -1,
            ];
            $traceCount += (int) ($tile !== '#');
        }
    }

    $findRoot = static function (array &$parents, int $index): int {
        while ($parents[$index] !== $index) {
            $parents[$index] = $parents[$parents[$index]];
            $index = $parents[$index];
        }

        return $index;
    };

    $reduce = static function (array &$domains) use ($edgeDomains, $neighbours, $requireSingleLoop, $traceCount, $findRoot): bool {
        do {
            $changed = false;
            foreach ($neighbours as $index => $adjacent) {
                $domain = $domains[$index];
                foreach ($adjacent as $edge => $neighbour) {
                    $opposite = $edgeDomains[($edge + 2) % 4];
                    $other = $neighbour === -1 ? 1 : $domains[$neighbour];
                    if (($other & $opposite) === 0) {
                        $domain &= ~$edgeDomains[$edge];
                    }
                    if (($other & ~$opposite) === 0) {
                        $domain &= $edgeDomains[$edge];
                    }
                }
                if ($domain === 0) {
                    return false;
                }
                if ($domain !== $domains[$index]) {
                    $domains[$index] = $domain;
                    $changed = true;
                }
            }

            if ($changed || !$requireSingleLoop) {
                continue;
            }

            // Forced edges form paths. A connection between the ends of the same
            // path can only close the circuit once it includes every trace.
            $parents = array_keys($domains);
            $sizes = array_fill(0, count($domains), 1);
            foreach ($neighbours as $index => $adjacent) {
                foreach ([1, 2] as $edge) {
                    $neighbour = $adjacent[$edge];
                    if ($neighbour === -1 || ($domains[$index] & ~$edgeDomains[$edge]) !== 0) {
                        continue;
                    }
                    $left = $findRoot($parents, $index);
                    $right = $findRoot($parents, $neighbour);
                    if ($left === $right) {
                        if ($sizes[$left] !== $traceCount) {
                            return false;
                        }
                        continue;
                    }
                    if ($sizes[$left] < $sizes[$right]) {
                        [$left, $right] = [$right, $left];
                    }
                    $parents[$right] = $left;
                    $sizes[$left] += $sizes[$right];
                }
            }
            foreach ($neighbours as $index => $adjacent) {
                $domain = $domains[$index];
                $root = $findRoot($parents, $index);
                if (($domain & ($domain - 1)) === 0 || $sizes[$root] === $traceCount) {
                    continue;
                }
                foreach ($adjacent as $edge => $neighbour) {
                    if ($neighbour !== -1 && ($domain & ~$edgeDomains[$edge]) !== 0 && $findRoot($parents, $neighbour) === $root) {
                        $domain &= ~$edgeDomains[$edge];
                    }
                }
                if ($domain !== $domains[$index]) {
                    $domains[$index] = $domain;
                    $changed = true;
                }
            }
        } while ($changed);

        return true;
    };

    $search = static function (array $candidate) use (&$search, $reduce): ?array {
        if (!$reduce($candidate)) {
            return null;
        }
        $choice = null;
        $fewest = PHP_INT_MAX;
        foreach ($candidate as $index => $domain) {
            $count = substr_count(decbin($domain), '1');
            if ($count > 1 && $count < $fewest) {
                $choice = $index;
                $fewest = $count;
            }
        }
        if ($choice === null) {
            return $candidate;
        }
        for ($options = $candidate[$choice]; $options !== 0; $options &= $options - 1) {
            $candidate[$choice] = $options & -$options;
            $solution = $search($candidate);
            if ($solution !== null) {
                return $solution;
            }
        }

        return null;
    };

    if ($requireSingleLoop) {
        $domains = $search($domains) ?? throw new RuntimeException('The traces cannot form a single circuit.');
    } elseif (!$reduce($domains)) {
        throw new RuntimeException('The board contains inconsistent trace constraints.');
    }

    $total = 0;
    foreach ($domains as $index => $domain) {
        if (($domain & ($domain - 1)) === 0) {
            $shapeId = strlen(decbin($domain)) - 1;
            $total += $costs[$shapeId] * (1 + intdiv($index, $width) + 1000 * ($index % $width));
        }
    }

    return $total;
};

return [
    'part1' => static fn (string $input): int => $solve($input, false),
    'part2' => static fn (string $input): int => $solve($input, true),
];
