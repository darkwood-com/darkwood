<?php

declare(strict_types=1);

$productOfThree = static function (string $input, bool $leastCommon): int {
    $counts = array_count_values(preg_split('/\s+/', trim($input), -1, PREG_SPLIT_NO_EMPTY));
    if (count($counts) < 3) {
        throw new InvalidArgumentException('Expected at least three distinct inventory IDs.');
    }

    if ($leastCommon) {
        asort($counts, SORT_NUMERIC);
    } else {
        arsort($counts, SORT_NUMERIC);
    }

    return array_product(array_slice(array_keys($counts), 0, 3));
};

return [
    'part1' => static fn (string $input): int => $productOfThree($input, false),
    'part2' => static fn (string $input): int => $productOfThree($input, true),
];
