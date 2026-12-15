<?php

declare(strict_types=1);

$queues = [];
$input = fopen(__DIR__.'/editions.csv', 'r');
$columns = fgetcsv($input, escape: '');
while (($row = fgetcsv($input, escape: '')) !== false) {
    $queues[$row[0][0]][] = array_combine($columns, $row);
}
fclose($input);

// A prefix length per series identifies exactly which editions have been sent.
function plan(array $queues, array $done, array &$memo): array
{
    $key = implode(',', $done);
    if (isset($memo[$key])) {
        return $memo[$key];
    }
    $slot = 1 + array_sum($done);
    if ($slot > 24) {
        return [1, 0, []];
    }

    $count = 0;
    $best = null;
    $order = [];
    foreach ($queues as $series => $queue) {
        $item = $queue[$done[$series]] ?? null;
        if (!$item || $slot < $item['first'] || $slot > $item['last']) {
            continue;
        }
        $need = $item['requires'];
        if ($need !== '-' && $done[$need[0]] < (int) substr($need, 1)) {
            continue;
        }

        $next = $done;
        ++$next[$series];
        [$ways, $cost, $suffix] = plan($queues, $next, $memo);
        if (!$ways) {
            continue;
        }
        $count += $ways;
        $total = $cost + (int) $item[$slot % 2 ? 'morning' : 'evening'];
        // A, B, C iteration keeps the first alphabetical optimum on a tie.
        if ($best === null || $total < $best) {
            $best = $total;
            $order = [$item['id'], ...$suffix];
        }
    }

    return $memo[$key] = [$count, $best, $order];
}

$memo = [];
[$ways, $cost, $order] = plan($queues, ['A' => 0, 'B' => 0, 'C' => 0], $memo);
printf("Part 1: %d schedules\n", $ways);
if (!$ways) {
    exit("Part 2: no feasible schedule\n");
}
printf("Part 2: %d credits\n", $cost);
foreach (array_chunk($order, 2) as $day => [$morning, $evening]) {
    printf("Day %02d: %s / %s\n", $day + 1, $morning, $evening);
}
