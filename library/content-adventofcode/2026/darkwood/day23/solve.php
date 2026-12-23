<?php
declare(strict_types=1);

$rows = file(__DIR__.'/mosaic.txt', FILE_IGNORE_NEW_LINES);
if (count($rows) !== 6 || array_filter($rows, fn ($row) => !preg_match('/^[ABC#]{6}$/D', $row))) {
    throw new UnexpectedValueException('Expected a 6 by 6 mosaic.');
}
$grid = implode('', $rows);

// Each state records all completions, the best score, its multiplicity and one witness.
function solve(string $grid): array
{
    static $memo = [];
    if (isset($memo[$grid])) {
        return $memo[$grid];
    }
    $i = strspn($grid, '#');
    if ($i === 36) {
        return [1, 0, 1, []];
    }
    $total = $ways = 0;
    $best = -1;
    $plan = [];
    foreach ([$i + 1, $i + 6] as $j) {
        if (($j === $i + 1 && $i % 6 === 5) || $j >= 36 || $grid[$j] === '#') {
            continue;
        }
        $next = $grid;
        $next[$i] = $next[$j] = '#';
        [$count, $score, $ties, $tail] = solve($next);
        if (!$count) {
            continue;
        }
        $total += $count;
        $score += (int) ($grid[$i] === $grid[$j]);
        if ($score > $best) {
            $best = $score;
            $ways = $ties;
            $plan = [[$i, $j], ...$tail];
        } elseif ($score === $best) {
            $ways += $ties;
        }
    }
    return $memo[$grid] = [$total, $best, $ways, $plan];
}

function cell(int $i): string
{
    return chr(65 + $i % 6).(1 + intdiv($i, 6));
}

[$total, $best, $ways, $plan] = solve($grid);
printf("Part 1: %d tilings\n", $total);
if ($total) {
    printf("Part 2: %d matching panes, %d optimal tiling(s)\n", $best, $ways);
    foreach ($plan as [$i, $j]) {
        printf("%s-%s %s%s\n", cell($i), cell($j), $grid[$i], $grid[$j]);
    }
}
