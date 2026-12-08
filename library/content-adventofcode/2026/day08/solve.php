<?php

declare(strict_types=1);

$parse = static function (string $input): array {
    if (!preg_match('/^Seed: ([a-z]{2,})\RPassword start: ([1-9]\d*)\RPassword length: (\d+)$/D', trim($input), $matches)) {
        throw new InvalidArgumentException('Malformed seed or password parameters.');
    }

    return [$matches[1], (int) $matches[2], (int) $matches[3]];
};

$triangular = static fn (int $step): int => intdiv($step * ($step + 1), 2);

$readPassword = static function (string $input, int $offset) use ($parse, $triangular): string {
    [$seed, $start, $length] = $parse($input);
    $seedLength = strlen($seed);
    $start += $offset;
    $password = '';
    for ($i = 0; $i < $length; ++$i) {
        $index = $start - 1 + $i;
        while ($index >= $seedLength) {
            $appendedPosition = $index - $seedLength + 1;
            // Each block ends at a triangular number. Correct the square-root estimate with exact arithmetic.
            $step = (int) ceil((sqrt(8 * $appendedPosition + 1) - 1) / 2);
            while ($triangular($step - 1) >= $appendedPosition) {
                --$step;
            }
            while ($triangular($step) < $appendedPosition) {
                ++$step;
            }

            // The first new letter comes from source index 2*step-2. Later letters run backwards.
            $inBlock = $appendedPosition - 1 - $triangular($step - 1);
            $index = 2 * $step - 2 - $inBlock;
        }

        $password .= $seed[$index];
    }

    return $password;
};

return [
    'part1' => static fn (string $input): string => $readPassword($input, 0),
    'part2' => static fn (string $input): string => $readPassword($input, 100000000000000),
];
