<?php

declare(strict_types=1);

const SIZE = 23;
const MASK = (1 << SIZE) - 1;
const TICKS = 1_000_000_000_000;

function advance(int $state): int
{
    $left = (($state << 1) & MASK) | ($state >> (SIZE - 1));
    $right = ($state >> 1) | (($state & 1) << (SIZE - 1));

    return $left ^ $state ^ $right;
}

$state = 0;
foreach ([0, 1, 4, 9, 16] as $lamp) {
    $state |= 1 << $lamp;
}

$seen = [];
$prefix = [0];
while (!isset($seen[$state])) {
    $tick = count($seen);
    $seen[$state] = $tick;
    $lit = substr_count(decbin($state), '1');
    if ($lit % 2 !== 1) {
        throw new LogicException('Lamp parity changed.');
    }
    $prefix[] = $prefix[$tick] + $lit;
    $state = advance($state);
}

$start = $seen[$state];
$period = count($seen) - $start;
$cycles = intdiv(TICKS - $start, $period);
$tail = (TICKS - $start) % $period;
$energy = $cycles * ($prefix[$start + $period] - $prefix[$start]) + $prefix[$start + $tail];

if (($argv[1] ?? '') === '--html') {
    $frames = array_keys($seen);
    require __DIR__.'/wreath.php';
    exit;
}

printf("Part 1: tick %d repeats tick %d (period %d)\n", count($seen), $start, $period);
printf("Part 2: %d lamp-ticks over %d ticks\n", $energy, TICKS);
printf("%d cycles of %d lamp-ticks, then %d ticks costing %d\n",
    $cycles, $prefix[$start + $period] - $prefix[$start], $tail, $prefix[$start + $tail] - $prefix[$start]);
