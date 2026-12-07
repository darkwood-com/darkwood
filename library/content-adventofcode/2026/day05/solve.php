<?php

declare(strict_types=1);

$normalize = static fn (string $display): string => ltrim($display, '0') ?: '0';

$buttonsFor = static function (string $input) use ($normalize): array {
    $labels = preg_split('/\s+/', trim($input), -1, PREG_SPLIT_NO_EMPTY);
    $buttons = [];

    foreach ($labels as $label) {
        if ($label === '[oct]') {
            $buttons[] = static fn (string $value): string => gmp_strval(gmp_init($value, 10), 8);
        } elseif ($label === '[bksp]') {
            $buttons[] = static fn (string $value): string => $normalize(substr($value, 0, -1));
        } elseif (preg_match('/^\[(\d+)\]$/D', $label, $match)) {
            $digits = $match[1];
            $buttons[] = static fn (string $value): string => $normalize($value.$digits);
        } elseif (preg_match('/^\[([*\/])(\d+)\]$/D', $label, $match)) {
            $number = gmp_init($match[2], 10);
            $buttons[] = $match[1] === '*'
                ? static fn (string $value): string => gmp_strval(gmp_mul(gmp_init($value, 10), $number))
                : static fn (string $value): string => gmp_strval(gmp_div_q(gmp_init($value, 10), $number));
        } elseif (preg_match('/^\[(\d+)->(\d+)\]$/D', $label, $match)) {
            [, $from, $to] = $match;
            $buttons[] = static fn (string $value): string => $normalize(str_replace($from, $to, $value));
        } else {
            throw new InvalidArgumentException('Malformed button label.');
        }
    }

    return $buttons;
};

$reachable = static function (array $buttons, ?int $maxPresses = null, ?int $maxDigits = null): array {
    $seen = [0 => true];
    $frontier = ['0'];
    for ($depth = 0; $frontier !== [] && ($maxPresses === null || $depth < $maxPresses); ++$depth) {
        $nextFrontier = [];
        foreach ($frontier as $value) {
            foreach ($buttons as $button) {
                $next = $button($value);
                // A result too wide for the screen leaves the current state unchanged.
                if (($maxDigits === null || strlen($next) <= $maxDigits) && !isset($seen[$next])) {
                    $seen[$next] = true;
                    $nextFrontier[] = $next;
                }
            }
        }

        $frontier = $nextFrontier;
    }

    return array_keys($seen);
};

return [
    'part1' => static function (string $input) use ($buttonsFor, $reachable): string {
        $sum = gmp_init(0);
        foreach ($reachable($buttonsFor($input), maxPresses: 3) as $value) {
            $sum = gmp_add($sum, gmp_init((string) $value, 10));
        }

        return gmp_strval($sum);
    },
    'part2' => static fn (string $input): int => array_sum($reachable($buttonsFor($input), maxDigits: 4)),
];
