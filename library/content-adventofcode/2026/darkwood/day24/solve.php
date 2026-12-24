<?php
declare(strict_types=1);

$board = implode('', file(__DIR__.'/facade.txt', FILE_IGNORE_NEW_LINES));
if (!preg_match('/^[.SE#]{25}$/D', $board) || substr_count($board, 'S') !== 1
    || substr_count($board, 'E') !== 1 || substr_count($board, '#') !== 1) {
    throw new UnexpectedValueException('Expected 25 cells including S, E and one clock.');
}

function label(int $cell): string
{
    return chr(65 + $cell % 5).(1 + intdiv($cell, 5));
}

// Mark visited windows in the branch's copy of the facade.
function routes(string $board, array $path, int $turns = 0): Generator
{
    $i = end($path);
    if ($board[$i] === 'E') {
        if (count($path) === 24) {
            yield [$turns, $path];
        }
        return;
    }
    $board[$i] = '#';
    $previous = count($path) > 1 ? $i - $path[count($path) - 2] : null;
    foreach ([-5, 1, 5, -1] as $step) {
        $j = $i + $step;
        if ($j < 0 || $j >= 25 || $board[$j] === '#') {
            continue;
        }
        if (abs($step) === 1 && intdiv($i, 5) !== intdiv($j, 5)) {
            continue;
        }
        $bend = $previous !== null && $step !== $previous;
        yield from routes($board, [...$path, $j], $turns + (int) $bend);
    }
}

$solutions = iterator_to_array(routes($board, [strpos($board, 'S')]), false);
sort($solutions);
if (!$solutions) {
    throw new RuntimeException('No complete path.');
}
$histogram = array_count_values(array_column($solutions, 0));
[$minimum, $best] = $solutions[0];

if (realpath($_SERVER['SCRIPT_FILENAME']) === __FILE__) {
    printf("Part 1: %d routes\n", count($solutions));
    printf("Part 2: %d turns, %d optimal route(s)\n", $minimum, $histogram[$minimum]);
    echo implode(' ', array_map('label', $best)), PHP_EOL;
    foreach ($histogram as $turns => $count) {
        printf("%2d turns: %d\n", $turns, $count);
    }
}
