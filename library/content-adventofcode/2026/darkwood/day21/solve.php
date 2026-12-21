<?php

declare(strict_types=1);

$grid = file(__DIR__.'/districts.txt', FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);

// Each level fixes one row. Copies keep a failed branch local to its caller.
function placements(array $grid, array $columns = [], array $districts = []): Generator
{
    $row = count($columns);
    if ($row === count($grid)) {
        yield $columns;
        return;
    }

    foreach (str_split($grid[$row]) as $column => $district) {
        if (in_array($column, $columns, true) || isset($districts[$district])) {
            continue;
        }
        if ($row > 0 && abs($column - $columns[$row - 1]) === 1) {
            continue;
        }
        yield from placements($grid, [...$columns, $column], $districts + [$district => true]);
    }
}

$solutions = [];
$singles = [];
$pairs = [];
foreach (placements($grid) as $columns) {
    $cells = [];
    foreach ($columns as $row => $column) {
        $cell = chr(65 + $column).($row + 1);
        $singles[$cell] = ($singles[$cell] ?? 0) + 1;
        foreach ($cells as $earlier) {
            // Row order gives each unordered pair a single key.
            $pairs[$earlier.' '.$cell][] = count($solutions);
        }
        $cells[] = $cell;
    }
    $solutions[] = $cells;
}

$uniquePairs = array_filter($pairs, static fn (array $ids): bool => count($ids) === 1);
printf("Part 1: %d layouts\n", count($solutions));
printf("Smallest positive single-clue count: %d\n", min($singles));
printf("Part 2: %d pairs with a unique completion\n", count($uniquePairs));
printf("E2 alone: %d, C6 alone: %d\n", $singles['E2'], $singles['C6']);
foreach ($pairs['E2 C6'] as $id) {
    echo 'E2 + C6: '.implode(' ', $solutions[$id]).PHP_EOL;
}
