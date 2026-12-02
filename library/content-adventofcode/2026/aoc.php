#!/usr/bin/env php
<?php

declare(strict_types=1);

const EVENT_YEAR = 2026;
const OFFICIAL_DAYS = 12;

$root = __DIR__;
$command = $argv[1] ?? 'help';

try {
    switch ($command) {
        case 'progress':
            showProgress($root);
            break;
        case 'init':
            initialiseDay($root, readDay($argv[2] ?? null));
            break;
        case 'run':
            runDay($root, readDay($argv[2] ?? null), $argv[3] ?? null);
            break;
        case 'open':
            openPuzzle(readDay($argv[2] ?? null));
            break;
        case 'help':
        case '--help':
        case '-h':
            usage();
            break;
        default:
            throw new InvalidArgumentException(sprintf('Unknown command: %s', $command));
    }
} catch (Throwable $exception) {
    fwrite(STDERR, sprintf("Error: %s\n", $exception->getMessage()));
    exit(1);
}

function readDay(?string $value): int
{
    if ($value === null || !ctype_digit($value)) {
        throw new InvalidArgumentException('DAY must be an integer from 1 to 12.');
    }

    $day = (int) $value;
    if ($day < 1 || $day > OFFICIAL_DAYS) {
        throw new InvalidArgumentException('DAY must be an integer from 1 to 12.');
    }

    return $day;
}

function dayDirectory(string $root, int $day): string
{
    return sprintf('%s/day%02d', $root, $day);
}

function progressData(string $root): array
{
    $contents = file_get_contents($root.'/progress.json');
    if ($contents === false) {
        throw new RuntimeException('Unable to read progress.json.');
    }

    return json_decode($contents, true, flags: JSON_THROW_ON_ERROR);
}

function showProgress(string $root): void
{
    $data = progressData($root);
    $account = $data['accountProgress'];
    printf("Advent of Code %d — account source: %s — confirmed stars: %s\n\n", EVENT_YEAR, $account['source'], $account['confirmedStars'] ?? 'unknown');
    printf("%-4s %-10s %-24s %-11s %-11s %-7s\n", 'Day', 'Release', 'Title', 'Part 1', 'Part 2', 'Stars');

    foreach ($data['days'] as $day) {
        printf(
            "%-4d %-10s %-24s %-11s %-11s %-7s\n",
            $day['day'],
            $day['releaseDate'],
            $day['title'] ?? '(unreleased)',
            $day['part1'],
            $day['part2'],
            $day['confirmedStars'] ?? 'unknown',
        );
    }
}

function initialiseDay(string $root, int $day): void
{
    $directory = dayDirectory($root, $day);
    if (is_dir($directory)) {
        throw new RuntimeException(sprintf('Day %02d already exists; nothing was overwritten.', $day));
    }

    if (!mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException(sprintf('Unable to create %s.', $directory));
    }

    $url = sprintf('https://adventofcode.com/%d/day/%d', EVENT_YEAR, $day);
    $dailyId = sprintf('darkwood-code-calendar-2026:%02d', $day);
    $solver = <<<'PHP'
<?php

declare(strict_types=1);

return [
    'part1' => static function (string $input): int|string|null {
        // Write the participant's own implementation here.
        return null;
    },
    'part2' => static function (string $input): int|string|null {
        // Write the participant's own implementation here.
        return null;
    },
];
PHP;
    $note = sprintf("# Day %02d learning notes\n\n- Official puzzle: <%s>\n- Darkwood Daily ID: `%s`\n\n## What I learned\n\n\n## Approach in my own words\n\n\n## Complexity and trade-offs\n\n\n## Product connections\n\n\n## Follow-up\n\n", $day, $url, $dailyId);
    $readme = sprintf("# Day %02d\n\n- Official puzzle: <%s>\n- Private input: `input.txt` (ignored by Git)\n- Run: `php 2026/aoc.php run %d` from the card root\n- Learning notes: `learning.md`\n\nThe title and completion fields remain unset until verified against the official event and authenticated account.\n", $day, $url, $day);

    file_put_contents($directory.'/solve.php', $solver."\n");
    file_put_contents($directory.'/learning.md', $note);
    file_put_contents($directory.'/README.md', $readme);

    printf("Initialised day %02d. Add the personal input locally at %s/input.txt.\n", $day, $directory);
}

function runDay(string $root, int $day, ?string $inputPath): void
{
    $directory = dayDirectory($root, $day);
    $solverPath = $directory.'/solve.php';
    $inputPath ??= $directory.'/input.txt';

    if (!is_file($solverPath)) {
        throw new RuntimeException(sprintf('Day %02d is not initialised. Run: php 2026/aoc.php init %d', $day, $day));
    }
    if (!is_file($inputPath)) {
        throw new RuntimeException(sprintf('Private input not found: %s', $inputPath));
    }

    $input = file_get_contents($inputPath);
    if ($input === false) {
        throw new RuntimeException(sprintf('Unable to read private input: %s', $inputPath));
    }

    $solvers = require $solverPath;
    foreach (['part1', 'part2'] as $part) {
        if (!isset($solvers[$part]) || !is_callable($solvers[$part])) {
            throw new RuntimeException(sprintf('%s must return callable part1 and part2 entries.', $solverPath));
        }
        $answer = $solvers[$part]($input);
        printf("%s: %s\n", ucfirst($part), $answer === null ? 'not implemented' : (string) $answer);
    }
}

function openPuzzle(int $day): void
{
    $url = sprintf('https://adventofcode.com/%d/day/%d', EVENT_YEAR, $day);
    $command = match (PHP_OS_FAMILY) {
        'Darwin' => ['open', $url],
        'Windows' => ['cmd', '/c', 'start', '', $url],
        default => ['xdg-open', $url],
    };

    $process = @proc_open($command, [STDIN, STDOUT, STDERR], $pipes);
    if (!is_resource($process) || proc_close($process) !== 0) {
        printf("Open this official URL: %s\n", $url);
        return;
    }

    printf("Opened %s\n", $url);
}

function usage(): void
{
    echo <<<'TXT'
Usage: php 2026/aoc.php COMMAND [DAY] [INPUT]

Commands:
  progress             Display the local participation tracker
  init DAY             Create an empty day without overwriting existing files
  run DAY [INPUT]      Run part1 and part2 using a private local input
  open DAY             Open the official puzzle URL
  help                 Display this help

This helper never downloads puzzles, submits answers or accesses credentials.
TXT;
    echo "\n";
}
