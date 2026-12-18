<?php

declare(strict_types=1);

$input = fopen(__DIR__.'/routes.csv', 'r');
fgetcsv($input, escape: '');
$routes = [];
while ($row = fgetcsv($input, escape: '')) {
    [$from, $to, $minutes] = $row;
    $routes[$from][$to] = (int) $minutes;
}
fclose($input);

// SplPriorityQueue returns the highest priority first, so negate elapsed minutes.
function fastest(array $routes): array
{
    $queue = new SplPriorityQueue();
    $queue->insert('source', 0);
    $queue->setExtractFlags(SplPriorityQueue::EXTR_BOTH);
    $times = ['source' => 0];
    $previous = [];
    while (!$queue->isEmpty()) {
        ['data' => $node, 'priority' => $priority] = $queue->extract();
        if (-$priority !== $times[$node]) {
            continue;
        }
        if ($node === 'readers') {
            $path = [$node];
            while (isset($previous[$node])) {
                $node = $previous[$node];
                $path[] = $node;
            }

            return [$times['readers'], array_reverse($path)];
        }
        foreach ($routes[$node] ?? [] as $next => $cost) {
            $arrival = $times[$node] + $cost;
            if ($arrival < ($times[$next] ?? PHP_INT_MAX)) {
                $times[$next] = $arrival;
                $previous[$next] = $node;
                $queue->insert($next, -$arrival);
            }
        }
    }

    throw new RuntimeException('Readers unreachable.');
}

[$normal, $path] = fastest($routes);
printf("Part 1: %d min via %s\n", $normal, implode(' -> ', $path));

// Losing any link outside this path leaves an optimal route intact.
$worst = $normal;
$failures = [];
for ($i = 1; $i < count($path); ++$i) {
    $from = $path[$i - 1];
    $to = $path[$i];
    $remaining = $routes;
    unset($remaining[$from][$to]);
    [$time, $backup] = fastest($remaining);
    if ($time > $worst) {
        $worst = $time;
        $failures = [];
    }
    if ($time === $worst) {
        $failures["$from -> $to"] = $backup;
    }
}
printf("Part 2: %d min (+%d min)\n", $worst, $worst - $normal);
foreach ($failures as $failure => $backup) {
    printf("Without %s: %s\n", $failure, implode(' -> ', $backup));
}
