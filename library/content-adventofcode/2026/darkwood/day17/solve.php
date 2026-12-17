<?php

declare(strict_types=1);

const WIDTH = 17;
const HEIGHT = 12;

function maze(int $state): array
{
    $links = array_fill(0, WIDTH * HEIGHT, []);
    $stack = [0];
    $seen = [0 => true];
    while ($stack) {
        $room = end($stack);
        $x = $room % WIDTH;
        $y = intdiv($room, WIDTH);
        $choices = [];
        foreach ([[0, -1], [1, 0], [0, 1], [-1, 0]] as [$dx, $dy]) {
            $nx = $x + $dx;
            $ny = $y + $dy;
            $next = $ny * WIDTH + $nx;
            if ($nx >= 0 && $nx < WIDTH && $ny >= 0 && $ny < HEIGHT && !isset($seen[$next])) {
                $choices[] = $next;
            }
        }
        if (!$choices) {
            array_pop($stack);
            continue;
        }

        $state = ($state * 48271) % 2147483647;
        $next = $choices[$state % count($choices)];
        $links[$room][] = $next;
        $links[$next][] = $room;
        $seen[$next] = true;
        $stack[] = $next;
    }

    return $links;
}

function farthest(array $links, int $start): array
{
    $queue = new SplQueue();
    $queue->enqueue($start);
    $distance = [$start => 0];
    while (!$queue->isEmpty()) {
        $room = $queue->dequeue();
        foreach ($links[$room] as $next) {
            if (!isset($distance[$next])) {
                $distance[$next] = $distance[$room] + 1;
                $queue->enqueue($next);
            }
        }
    }

    $longest = max($distance);

    return [min(array_keys($distance, $longest, true)), $longest];
}

function draw(array $links, int $start, int $finish): string
{
    $rows = array_fill(0, HEIGHT * 2 + 1, str_repeat('#', WIDTH * 2 + 1));
    foreach ($links as $room => $neighbors) {
        $x = 2 * ($room % WIDTH) + 1;
        $y = 2 * intdiv($room, WIDTH) + 1;
        $rows[$y][$x] = match ($room) {
            $start => 'S',
            $finish => 'E',
            default => ' ',
        };
        foreach ($neighbors as $next) {
            $rows[intdiv($next, WIDTH) + intdiv($room, WIDTH) + 1][($next % WIDTH) + ($room % WIDTH) + 1] = ' ';
        }
    }

    return implode(PHP_EOL, $rows);
}

$seed = filter_var($argv[1] ?? 20261217, FILTER_VALIDATE_INT, [
    'options' => ['min_range' => 1, 'max_range' => 2147483646],
]);
if ($seed === false) {
    fwrite(STDERR, "Expected a seed from 1 to 2147483646.\n");
    exit(1);
}

$links = maze($seed);
$leaves = count(array_filter($links, static fn (array $neighbors): bool => count($neighbors) === 1));
// Each passage adds a new room, so the maze is a tree. Two sweeps give its diameter.
[$start] = farthest($links, 0);
[$finish, $steps] = farthest($links, $start);
printf("Seed: %d\nPart 1: %d dead ends\nPart 2: %d steps from (%d,%d) to (%d,%d)\n",
    $seed, $leaves, $steps, $start % WIDTH, intdiv($start, WIDTH), $finish % WIDTH, intdiv($finish, WIDTH));
echo draw($links, $start, $finish).PHP_EOL;
