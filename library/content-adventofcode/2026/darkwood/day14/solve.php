<?php

declare(strict_types=1);

function graph(array $cards, ?string $ignored = null): array
{
    $edges = array_fill_keys(array_keys($cards), []);
    $index = [];
    foreach ($cards as $card => $topics) {
        foreach ($topics as $topic) {
            if ($topic === $ignored) {
                continue;
            }
            foreach ($index[$topic] ?? [] as $other) {
                $edges[$card][$other] = $edges[$other][$card] = true;
            }
            $index[$topic][] = $card;
        }
    }
    foreach ($edges as $card => $neighbors) {
        $edges[$card] = array_keys($neighbors);
        sort($edges[$card], SORT_STRING);
    }

    return $edges;
}

// BFS discovers each card at its minimum distance from the start.
function shortestPath(array $edges, string $start, string $target): array
{
    $queue = new SplQueue();
    $queue->enqueue($start);
    $parent = [$start => null];
    while (!$queue->isEmpty()) {
        $card = $queue->dequeue();
        if ($card === $target) {
            $path = [];
            while ($card !== null) {
                $path[] = $card;
                $card = $parent[$card];
            }

            return array_reverse($path);
        }
        foreach ($edges[$card] as $next) {
            if (!array_key_exists($next, $parent)) {
                $parent[$next] = $card;
                $queue->enqueue($next);
            }
        }
    }

    return [];
}

// Each DFS consumes one connected component, including isolated cards.
function componentSizes(array $edges): array
{
    $sizes = [];
    $seen = [];
    foreach ($edges as $start => $_) {
        if (isset($seen[$start])) {
            continue;
        }
        $stack = [$start];
        $seen[$start] = true;
        $size = 0;
        while ($stack !== []) {
            $card = array_pop($stack);
            ++$size;
            foreach ($edges[$card] as $next) {
                if (!isset($seen[$next])) {
                    $seen[$next] = true;
                    $stack[] = $next;
                }
            }
        }
        $sizes[] = $size;
    }
    rsort($sizes);

    return $sizes;
}

$cards = json_decode(file_get_contents(__DIR__.'/topics.json'), true, flags: JSON_THROW_ON_ERROR);
$full = graph($cards);
$filtered = graph($cards, 'php');
$start = 'content-adventofcode';
$target = 'slide';
$path = shortestPath($full, $start, $target);
printf("Part 1: %d hops: %s\n", count($path) - 1, implode(' -> ', $path));
foreach (['all topics' => $full, 'without php' => $filtered] as $label => $edges) {
    $sizes = componentSizes($edges);
    printf("Part 2 (%s): %d groups, largest %d, isolated %d, reachable: %s\n",
        $label, count($sizes), $sizes[0], count(array_keys($sizes, 1, true)),
        shortestPath($edges, $start, $target) ? 'yes' : 'no');
}
