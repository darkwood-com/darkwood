<?php

declare(strict_types=1);

$minimumPeriod = static function (string $barcode): int {
    $knownColors = array_filter(str_split($barcode), static fn (string $color): bool => $color !== '?');
    $length = strlen($barcode);

    for ($period = 1; $period < $length; ++$period) {
        $pattern = [];
        foreach ($knownColors as $position => $color) {
            $slot = $position % $period;
            if (isset($pattern[$slot]) && $pattern[$slot] !== $color) {
                continue 2;
            }

            $pattern[$slot] = $color;
        }

        return $period;
    }

    return $length;
};

return [
    'part1' => static function (string $input) use ($minimumPeriod): int {
        $barcodes = preg_split('/\R/', trim($input), -1, PREG_SPLIT_NO_EMPTY);

        return array_sum(array_map($minimumPeriod, $barcodes));
    },
    'part2' => static function (string $input) use ($minimumPeriod): int {
        return $minimumPeriod(str_replace(["\r", "\n"], '', trim($input)));
    },
];
