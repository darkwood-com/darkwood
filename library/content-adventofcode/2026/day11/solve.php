<?php

declare(strict_types=1);

$parse = static function (string $input): array {
    $instructions = [];
    foreach (preg_split('/\R/', trim($input)) as $index => $line) {
        $pattern = '/^acc = (?:acc \+ (-?\d+)|(-?\d+) - acc)(?: if acc ([<>]) (-?\d+))?$/D';
        if (!preg_match($pattern, trim($line), $match, PREG_UNMATCHED_AS_NULL)) {
            throw new InvalidArgumentException(sprintf('Invalid instruction on line %d.', $index + 1));
        }

        [, $addition, $reflection, $operator, $threshold] = $match;
        $instructions[] = [
            $addition === null ? -1 : 1,
            (int) ($addition ?? $reflection),
            $operator,
            $threshold === null ? null : (int) $threshold,
        ];
    }

    return $instructions;
};

$execute = static function (array $instructions, int $accumulator): int {
    foreach ($instructions as [$sign, $offset, $operator, $threshold]) {
        if (($operator === '<' && $accumulator >= $threshold)
            || ($operator === '>' && $accumulator <= $threshold)) {
            continue;
        }

        $accumulator = $sign * $accumulator + $offset;
    }

    return $accumulator;
};

$countLocations = static function (array $instructions, int $item): int {
    $intervals = [[$item, $item]];
    foreach (array_reverse($instructions) as [$sign, $offset, $operator, $threshold]) {
        $predecessors = [];
        foreach ($intervals as [$low, $high]) {
            // The instruction leaves the accumulator unchanged where its guard is false.
            if ($operator === '<' && $high >= $threshold) {
                $predecessors[] = [max($low, $threshold), $high];
            } elseif ($operator === '>' && $low <= $threshold) {
                $predecessors[] = [$low, min($high, $threshold)];
            }

            // Invert the update, then restrict its preimage to the true branch.
            [$first, $last] = $sign === 1
                ? [$low - $offset, $high - $offset]
                : [$offset - $high, $offset - $low];
            if ($operator === '<') {
                $last = min($last, $threshold - 1);
            } elseif ($operator === '>') {
                $first = max($first, $threshold + 1);
            }
            if ($first <= $last) {
                $predecessors[] = [$first, $last];
            }
        }

        unset($intervals);
        usort($predecessors, static fn (array $a, array $b): int => $a[0] <=> $b[0]);
        $intervals = [];
        $lastIndex = -1;
        foreach ($predecessors as [$low, $high]) {
            if ($lastIndex >= 0 && $low <= $intervals[$lastIndex][1] + 1) {
                $intervals[$lastIndex][1] = max($intervals[$lastIndex][1], $high);
            } else {
                $intervals[++$lastIndex] = [$low, $high];
            }
        }
        unset($predecessors);
    }

    $count = 0;
    foreach ($intervals as [$low, $high]) {
        $count += $high - $low + 1;
    }

    return $count;
};

return [
    'part1' => static fn (string $input): int => $execute($parse($input), 2026),
    'part2' => static fn (string $input): int => $countLocations($parse($input), 2026),
];
