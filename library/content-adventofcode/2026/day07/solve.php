<?php

declare(strict_types=1);

$parseLocations = static function (string $input): array {
    $rules = [];
    foreach (preg_split('/\R/', trim($input), -1, PREG_SPLIT_NO_EMPTY) as $line) {
        if (preg_match('/^([A-Z]+) is at ([+-]?\d+),([+-]?\d+)$/D', $line, $match)) {
            [, $name, $x, $y] = $match;
            $rules[$name][] = ['at', (int) $x, (int) $y];
        } elseif (preg_match('/^([A-Z]+) is ([+-]?\d+),([+-]?\d+) from ([A-Z]+)$/D', $line, $match)) {
            [, $name, $x, $y, $base] = $match;
            $rules[$name][] = ['offset', $base, (int) $x, (int) $y];
        } elseif (preg_match('/^([A-Z]+) is between ([A-Z]+) and ([A-Z]+)$/D', $line, $match)) {
            [, $name, $first, $second] = $match;
            $rules[$name][] = ['middle', $first, $second];
        } else {
            throw new InvalidArgumentException('Malformed location rule.');
        }
    }

    return $rules;
};

$solveLocation = static function (array $rules, string $target): string {
    $rules = array_map(static fn (array $choices): array => $choices[array_key_last($choices)], $rules);
    $positions = [];
    $visiting = [];
    $resolve = static function (string $name) use (&$resolve, &$positions, &$visiting, $rules): array {
        if (isset($positions[$name])) {
            return $positions[$name];
        }
        if (!isset($rules[$name]) || isset($visiting[$name])) {
            throw new InvalidArgumentException('Target depends on a missing or circular rule.');
        }

        $visiting[$name] = true;
        [$type, $first, $second] = $rules[$name];

        if ($type === 'at') {
            $result = [$first, $second];
        } elseif ($type === 'offset') {
            [$baseX, $baseY] = $resolve($first);
            $result = [$baseX + $second, $baseY + $rules[$name][3]];
        } else {
            [$x1, $y1] = $resolve($first);
            [$x2, $y2] = $resolve($second);
            $result = [($x1 + $x2) / 2, ($y1 + $y2) / 2];
        }

        unset($visiting[$name]);

        return $positions[$name] = $result;
    };

    return implode(',', $resolve($target));
};

$solveConstraints = static function (array $rules, string $target): string {
    $equations = [];
    $byLocation = [];
    foreach ($rules as $name => $definitions) {
        foreach ($definitions as $rule) {
            [$type, $first, $second] = $rule;
            $coefficients = [$name => $type === 'middle' ? 2 : 1];
            $coordinates = [0, 0];
            if ($type === 'at') {
                $coordinates = [$first, $second];
            } elseif ($type === 'offset') {
                $coefficients[$first] = ($coefficients[$first] ?? 0) - 1;
                $coordinates = [$second, $rule[3]];
            } else {
                foreach ([$first, $second] as $location) {
                    $coefficients[$location] = ($coefficients[$location] ?? 0) - 1;
                }
            }

            $coefficients = array_filter($coefficients);
            foreach ($coefficients as $location => $_) {
                $byLocation[$location][] = count($equations);
            }
            $equations[] = [$coefficients, $coordinates];
        }
    }

    // Ignore equations in disconnected components of the location graph.
    $relevant = [];
    $seen = [$target => true];
    $pending = [$target];
    while ($pending !== []) {
        $location = array_pop($pending);
        foreach ($byLocation[$location] ?? [] as $index) {
            if (isset($relevant[$index])) {
                continue;
            }

            [$coefficients] = $relevant[$index] = $equations[$index];
            foreach ($coefficients as $dependency => $_) {
                if (!isset($seen[$dependency])) {
                    $seen[$dependency] = true;
                    $pending[] = $dependency;
                }
            }
        }
    }

    // Eliminate with integer row operations. Treat the requested location as the last column.
    $basis = [];
    usort($relevant, static fn (array $a, array $b): int => count($a[0]) <=> count($b[0]));
    foreach ($relevant as [$coefficients, $coordinates]) {
        while ($coefficients !== []) {
            $otherLocations = array_diff_key($coefficients, [$target => true]);
            $pivot = $otherLocations === [] ? $target : min(array_keys($otherLocations));
            $coefficient = $coefficients[$pivot];
            if (!isset($basis[$pivot])) {
                $basis[$pivot] = [$coefficients, $coordinates];
                continue 2;
            }

            [$row, $offset] = $basis[$pivot];
            $gcd = gmp_gcd($coefficient, $row[$pivot]);
            $left = gmp_div_q($row[$pivot], $gcd);
            $right = gmp_div_q($coefficient, $gcd);
            $combined = [];
            foreach ($coefficients + $row as $location => $_) {
                $value = gmp_sub(gmp_mul($coefficients[$location] ?? 0, $left), gmp_mul($row[$location] ?? 0, $right));
                if (gmp_cmp($value, 0) !== 0) {
                    $combined[$location] = $value;
                }
            }

            $coordinates = [
                gmp_sub(gmp_mul($coordinates[0], $left), gmp_mul($offset[0], $right)),
                gmp_sub(gmp_mul($coordinates[1], $left), gmp_mul($offset[1], $right)),
            ];
            $coefficients = $combined;
        }

        if (gmp_cmp($coordinates[0], 0) !== 0 || gmp_cmp($coordinates[1], 0) !== 0) {
            throw new InvalidArgumentException('Conflicting location rules.');
        }
    }

    if (!isset($basis[$target])) {
        throw new InvalidArgumentException('The location rules do not determine the target.');
    }

    [[$target => $coefficient], [$x, $y]] = $basis[$target];
    [$qx, $rx] = gmp_div_qr($x, $coefficient);
    [$qy, $ry] = gmp_div_qr($y, $coefficient);
    if (gmp_cmp($rx, 0) !== 0 || gmp_cmp($ry, 0) !== 0) {
        throw new InvalidArgumentException('The target does not have integer coordinates.');
    }

    return gmp_strval($qx).','.gmp_strval($qy);
};

return [
    'part1' => static fn (string $input): string => $solveLocation($parseLocations($input), 'SHOVEL'),
    'part2' => static fn (string $input): string => $solveConstraints($parseLocations($input), 'X'),
];
