<?php

declare(strict_types=1);

namespace Fury\Port68k;

use Fury\Emu\Game;
use InvalidArgumentException;
use RuntimeException;
use stdClass;
use Throwable;

use function Fury\Emu\parseGameKeys;
use function Fury\Mac\readFile;
use function Fury\Mac\writeFile;

require_once dirname(__DIR__).'/emu/game.php';
require_once dirname(__DIR__).'/mac/hfs.php';
require_once __DIR__.'/replay.php';

function discoverUsage(): void
{
    echo "Usage: php tools/port68k/discover.php RECIPE EDITION LEVEL[,LEVEL...]\n"
        ."       [--frames N] [--keys SCRIPT] [--startup] [--title] [--after-game]\n";
}

function discoveryArguments(array $arguments): array
{
    $positionals = [];
    $options = ['frames' => '300', 'keys' => '', 'startup' => false, 'title' => false, 'after-game' => false];
    $parseOptions = true;
    while ($arguments !== []) {
        $argument = array_shift($arguments);
        if ($parseOptions && $argument === '--') {
            $parseOptions = false;
            continue;
        }
        if (!$parseOptions || !str_starts_with($argument, '--')) {
            $positionals[] = $argument;
            continue;
        }
        [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, null);
        if (!array_key_exists($name, $options)) {
            throw new InvalidArgumentException("Unrecognized option: --$name");
        }
        if (is_bool($options[$name])) {
            if ($value !== null) {
                throw new InvalidArgumentException("--$name does not take a value");
            }
            $options[$name] = true;
        } else {
            $options[$name] = $value ?? array_shift($arguments);
            if ($options[$name] === null) {
                throw new InvalidArgumentException("--$name requires a value");
            }
        }
    }

    if (count($positionals) !== 3 || !preg_match('/^[+-]?\d+(?:,[+-]?\d+)*$/D', $positionals[2])
        || !preg_match('/^[+-]?\d+$/D', $options['frames'])) {
        throw new InvalidArgumentException('Expected a recipe, edition, comma-separated level numbers, and an integer frame limit.');
    }

    return [$positionals, $options];
}

function discoveryClosure(string $generated): array
{
    return is_file($generated)
        ? array_fill_keys(loadGeneratedPort($generated)::routineAddresses(), true)
        : [];
}

/** Read only the original emulator's frame count and observed routine entries. */
function discoveryTrace(string $root, string $edition, int $level, array $options): stdClass
{
    $game = new Game($edition, $level, $options['title'], "$root/sources");
    $game->keysForFrame = parseGameKeys($options['keys']);
    $game->afterGame = $options['after-game'];
    $addresses = $game->traceRoutineEntries((int) $options['frames'], $options['startup']);

    return (object) ['frames' => $game->frames, 'addresses' => $addresses];
}

function readDiscoveryRecipe(string $file): stdClass
{
    $recipe = json_decode(readFile($file), false, flags: JSON_THROW_ON_ERROR);
    if (!$recipe instanceof stdClass) {
        throw new RuntimeException('Expected a recipe JSON object.');
    }
    foreach (['roots', 'not_roots', 'discovered_by'] as $key) {
        if (property_exists($recipe, $key) && !is_array($recipe->$key)) {
            throw new RuntimeException("Expected $key to be an array.");
        }
    }

    return $recipe;
}

function appendDiscoveries(string $file, array $hits, string $levels, array $options): int
{
    // Serialize the read/merge/write step without leaving a lock in the card.
    $lockName = sys_get_temp_dir().'/fury-discover-'.hash('sha256', $file).'.lock';
    $lock = fopen($lockName, 'c');
    if ($lock === false) {
        throw new RuntimeException('Cannot open recipe lock.');
    }
    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot lock recipe.');
        }
        $recipe = readDiscoveryRecipe($file);
        $known = array_fill_keys(array_merge($recipe->roots ?? [], $recipe->not_roots ?? []), true);
        $new = [];
        ksort($hits, SORT_NUMERIC);
        foreach (array_keys($hits) as $address) {
            $name = sprintf('%d:0x%x', ($address - 0x100000) >> 16, $address & 0xFFFF);
            if (!isset($known[$name])) {
                $new[] = $name;
            }
        }
        $recipe->roots = array_merge($recipe->roots ?? [], $new);
        $recipe->discovered_by[] = [
            'level' => str_contains($levels, ',') ? $levels : (int) $levels,
            'frames' => (int) $options['frames'],
            'keys' => $options['keys'],
            'startup' => $options['startup'],
            'added' => count($new),
        ];
        $json = json_encode($recipe, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION);
        $json = preg_replace_callback('/^ +/m', static fn (array $match): string =>
            str_repeat(' ', intdiv(strlen($match[0]), 4)), $json);
        writeFile($file, $json."\n");

        return count($new);
    } finally {
        fclose($lock);
    }
}

function discoverRoutines(string $root, array $arguments): void
{
    [[$displayPath, $edition, $levels], $options] = discoveryArguments($arguments);
    $file = realpath($displayPath);
    if ($file === false || !is_file($file)) {
        throw new InvalidArgumentException("Recipe not found: $displayPath");
    }
    readDiscoveryRecipe($file);
    $generated = "$root/tools/port68k/out/".pathinfo($displayPath, PATHINFO_FILENAME).'.php';
    $closure = discoveryClosure($generated);
    $hits = [];
    foreach (explode(',', $levels) as $level) {
        $trace = discoveryTrace($root, $edition, (int) $level, $options);
        $seen = count($hits);
        $hits += array_fill_keys($trace->addresses, true);
        printf('level %d: %d frames, %d routines not seen before', (int) $level, $trace->frames, count($hits) - $seen);
        if ($closure !== []) {
            printf(', %d outside the generated %s', count(array_diff_key($hits, $closure)), basename($generated));
        }
        echo "\n";
    }
    $added = appendDiscoveries($file, $hits, $levels, $options);
    printf("%d routines ran; %d added -> %s\n", count($hits), $added, $displayPath);
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        $arguments = array_slice($argv, 1);
        if (in_array('--help', $arguments, true) || in_array('-h', $arguments, true)) {
            discoverUsage();
            exit(0);
        }
        discoverRoutines(dirname(__DIR__, 2), $arguments);
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit($error instanceof InvalidArgumentException ? 2 : 1);
    }
}
