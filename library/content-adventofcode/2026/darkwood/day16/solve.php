<?php

declare(strict_types=1);

const WINDOW_MINUTES = 10;

$input = fopen(__DIR__.'/events.csv', 'r');
fgetcsv($input, escape: '');
$seen = [];
$lastSent = [];
$accepted = [];
$replays = $suppressed = 0;

while (($row = fgetcsv($input, escape: '')) !== false) {
    [$minute, $source, $run, $channel, $message] = $row;
    if (isset($seen[$source][$run])) {
        ++$replays;
        continue;
    }
    // Even a suppressed run cannot be processed a second time.
    $seen[$source][$run] = true;

    $minute = (int) $minute;
    $key = strtolower(preg_replace('/ +/', ' ', trim($message, ' ')));
    $previous = $lastSent[$channel][$key] ?? null;
    if ($previous !== null && $minute - $previous < WINDOW_MINUTES) {
        ++$suppressed;
        continue;
    }

    $lastSent[$channel][$key] = $minute;
    $accepted[] = $source.'-'.$run;
}
fclose($input);

printf("Part 1: %d distinct runs, %d replays\n", array_sum(array_map('count', $seen)), $replays);
printf("Part 2: %d deliveries, %d suppressed\n", count($accepted), $suppressed);
echo implode(', ', $accepted).PHP_EOL;
