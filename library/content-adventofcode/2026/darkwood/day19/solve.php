<?php

declare(strict_types=1);

const MINUTES = 100;
const CREDITS = 24;

$input = fopen(__DIR__.'/options.csv', 'r');
fgetcsv($input, escape: '');
$products = [];
while ($row = fgetcsv($input, escape: '')) {
    $name = array_shift($row);
    [$brief, $full] = array_chunk(array_map('intval', $row), 3);
    $products[$name] = ['skip' => [0, 0, 0], 'brief' => $brief, 'full' => $full];
}
fclose($input);

// At a fixed time, cost and coverage, only the highest score can improve a future plan.
$states = ['0:0:0' => [0, 0, 0, []]];
foreach ($products as $name => $options) {
    $next = [];
    foreach ($states as [$minutes, $credits, $score, $plan]) {
        foreach ($options as $format => [$time, $cost, $points]) {
            $m = $minutes + $time;
            $c = $credits + $cost;
            if ($m > MINUTES || $c > CREDITS) {
                continue;
            }
            $chosen = $plan;
            if ($format !== 'skip') {
                $chosen[$name] = $format;
            }
            $key = $m.':'.$c.':'.count($chosen);
            if ($score + $points > ($next[$key][2] ?? -1)) {
                $next[$key] = [$m, $c, $score + $points, $chosen];
            }
        }
    }
    $states = $next;
}

$best = max(array_column($states, 2));
$quality = $coverage = null;
foreach ($states as [$minutes, $credits, $score, $plan]) {
    if ($score * 100 < 95 * $best) {
        continue;
    }
    $candidate = [count($plan), -$credits, -$minutes, $score, $plan];
    // Compare numerical priorities only. Any plan tied on all criteria is valid.
    if ($score === $best && ($quality === null || [-$credits, -$minutes] > [$quality[1], $quality[2]])) {
        $quality = $candidate;
    }
    if ($coverage === null || array_slice($candidate, 0, 4) > array_slice($coverage, 0, 4)) {
        $coverage = $candidate;
    }
}

foreach ([1 => $quality, 2 => $coverage] as $part => [$count, $cost, $time, $points, $plan]) {
    printf("Part %d: %d points, %d products, %d credits, %d minutes\n", $part, $points, $count, -$cost, -$time);
    foreach ($plan as $name => $format) {
        printf("  %s: %s\n", $name, $format);
    }
}
