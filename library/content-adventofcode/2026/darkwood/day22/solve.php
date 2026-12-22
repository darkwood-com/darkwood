<?php
declare(strict_types=1);

// Search backwards from the sorted stack. Each flip is its own inverse.
function best(string $start, bool $weighted): array
{
    $goal = '12345678';
    $distance = [$goal => 0];
    $ways = [$goal => 1];
    $next = [];
    $queue = new SplPriorityQueue();
    $queue->setExtractFlags(SplPriorityQueue::EXTR_BOTH);
    $queue->insert($goal, 0);
    while (!$queue->isEmpty()) {
        ['data' => $stack, 'priority' => $priority] = $queue->extract();
        $cost = -$priority;
        if ($cost !== $distance[$stack]) {
            continue;
        }
        if ($stack === $start) {
            $moves = [];
            while ($stack !== $goal) {
                [$length, $stack] = $next[$stack];
                $moves[] = $length;
            }
            return [$cost, $ways[$start], $moves];
        }
        for ($k = 2; $k <= 8; ++$k) {
            $other = strrev(substr($stack, 0, $k)) . substr($stack, $k);
            $candidate = $cost + ($weighted ? $k : 1);
            if ($candidate < ($distance[$other] ?? PHP_INT_MAX)) {
                $distance[$other] = $candidate;
                $next[$other] = [$k, $stack];
                $ways[$other] = 0;
                $queue->insert($other, -$candidate);
            }
            if ($candidate === $distance[$other]) {
                $ways[$other] += $ways[$stack];
            }
        }
    }
    throw new RuntimeException('Invalid stack');
}

$start = trim(file_get_contents(__DIR__ . '/stack.txt'));
foreach ([false, true] as $weighted) {
    [$cost, $count, $moves] = best($start, $weighted);
    printf("Part %d: minimum %d, optimal sequences %d, flips [%s], total lifted %d kg\n",
        $weighted ? 2 : 1, $cost, $count, implode(', ', $moves), array_sum($moves));
}
