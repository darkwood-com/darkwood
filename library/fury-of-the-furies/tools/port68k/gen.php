<?php

declare(strict_types=1);

namespace Fury\Port68k;

use InvalidArgumentException;
use Throwable;

use function Fury\Mac\readFile;
use function Fury\Mac\writeFile;
use function Fury\Tools\makeDirectory;

require_once __DIR__.'/php_emitter.php';
require_once dirname(__DIR__).'/cli.php';

function generatorUsage(): string
{
    return <<<'USAGE'
Usage: php tools/port68k/gen.php EDITION [SEG:OFFSET ...] [--recipe FILE]
           [--sources DIR] [--stub SEG:OFFSET] [--stop SEG:OFFSET]
           [--idle SEG:OFFSET] [--native SEG:OFFSET=NAME] [--write NAME]

Analyze the routines reachable from the supplied entry points. The report
includes their instruction counts, calls that depend on flags and A-line traps.
By default, the extracted CODE resources and function index are read from sources/.
Use --write - with a recipe to write its named PHP and Godot ports.
USAGE;
}

/** Collect the same recipe overrides as the original generator's analysis mode. */
function generatorArguments(array $arguments): array
{
    $positionals = [];
    $options = ['stub' => [], 'stop' => [], 'idle' => [], 'native' => []];
    $parseOptions = true;
    while ($arguments !== []) {
        $argument = array_shift($arguments);
        if ($parseOptions && $argument === '--') {
            $parseOptions = false;
            continue;
        }
        if ($parseOptions && in_array($argument, ['-h', '--help'], true)) {
            return [[], ['help' => true]];
        }
        if (!$parseOptions || !str_starts_with($argument, '--')) {
            if ($parseOptions && str_starts_with($argument, '-')) {
                throw new InvalidArgumentException("Unrecognized option: $argument");
            }
            $positionals[] = $argument;
            continue;
        }
        [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, null);
        if (!in_array($name, ['recipe', 'sources', 'write', 'stub', 'stop', 'idle', 'native'], true)) {
            throw new InvalidArgumentException("Unrecognized option: --$name");
        }
        $value ??= array_shift($arguments);
        if ($value === null || $value === '' || str_starts_with($value, '--')) {
            throw new InvalidArgumentException("--$name requires a value.");
        }
        if (in_array($name, ['recipe', 'sources', 'write'], true)) {
            $options[$name] = $value;
        } else {
            $options[$name][] = $value;
        }
    }

    return [$positionals, $options];
}

/** @return array{Program, list<int>, ?string} */
function generatorProgram(string $edition, array $roots, array $options): array
{
    $recipe = isset($options['recipe'])
        ? json_decode(readFile($options['recipe']), true, flags: JSON_THROW_ON_ERROR)
        : [];
    if (!is_array($recipe) || ($recipe !== [] && array_is_list($recipe))) {
        throw new InvalidArgumentException('Expected an object for the generator recipe.');
    }
    $program = new Program($options['sources'] ?? dirname(__DIR__, 2).'/sources', $edition);
    $parse = parseAddress(...);
    foreach (['stubs' => 'stub', 'stops' => 'stop', 'idles' => 'idle'] as $field => $option) {
        $entries = $recipe[$field] ?? [];
        $entries = array_is_list($entries) ? $entries : array_keys($entries);
        $program->{$field} = array_fill_keys(array_map($parse, [...$entries, ...$options[$option]]), true);
    }
    foreach (($recipe['natives'] ?? []) as $address => $name) {
        $program->natives[$parse($address)] = $name;
    }
    foreach ($options['native'] as $override) {
        [$address, $name] = array_pad(explode('=', $override, 2), 2, '');
        if ($name === '') {
            throw new InvalidArgumentException("--native expects SEG:OFFSET=NAME, got '$override'.");
        }
        $program->natives[$parse($address)] = $name;
    }
    foreach (($recipe['unreached'] ?? []) as $address => $reason) {
        $program->unreached[$parse($address)] = $reason;
    }
    $retained = $recipe['keep_flags'] ?? [];
    $retained = array_is_list($retained) ? $retained : array_keys($retained);
    $program->keepFlags = array_fill_keys(array_map($parse, $retained), true);
    $program->unwind = (bool) ($recipe['unwind'] ?? false);

    return [$program, array_map($parse, [...($recipe['roots'] ?? []), ...$roots]), $recipe['name'] ?? null];
}

function generatorSummary(array $functions, array $reads): string
{
    $reports = [];
    foreach ($reads as $entry => $mask) {
        if ($mask !== 0) {
            $reports[] = sprintf('%d:0x%x %s', ...[...segmentOf($entry), flagNames($mask)]);
        }
    }
    sort($reports, SORT_STRING);
    $traps = [];
    $counts = [];
    $total = 0;
    ksort($functions, SORT_NUMERIC);
    foreach ($functions as $entry => $body) {
        $count = count($body);
        $total += $count;
        $counts[] = sprintf('  %d:0x%x  %d instructions', ...[...segmentOf($entry), $count]);
        foreach ($body as $instruction) {
            if ($instruction->op === 'trap_a') {
                $traps[sprintf("'0x%04x'", $instruction->extra['word'])] = true;
            }
        }
    }
    ksort($traps, SORT_STRING);
    $trapReport = $traps === [] ? 'none' : '['.implode(', ', array_keys($traps)).']';

    return 'routines that read the caller\'s flags: '.($reports === [] ? 'none' : implode(', ', $reports))."\n"
        .count($functions)." routines, $total instructions; traps: $trapReport\n"
        .($counts === [] ? '' : implode("\n", $counts)."\n");
}

function generatorMain(array $arguments): int
{
    try {
        [$positionals, $options] = generatorArguments($arguments);
        if (isset($options['help'])) {
            echo generatorUsage()."\n";

            return 0;
        }
        if ($positionals === []) {
            throw new InvalidArgumentException('A Macintosh edition is required.');
        }
        $edition = array_shift($positionals);
        [$program, $roots, $recipeName] = generatorProgram($edition, $positionals, $options);
        $functions = $program->closure($roots);
        $reads = entryFlags($program, $functions);
        echo generatorSummary($functions, $reads);
        if (isset($options['write'])) {
            $name = $options['write'] === '-' ? $recipeName : $options['write'];
            if ($name === null || !preg_match('/^[A-Za-z0-9_][A-Za-z0-9_.-]*$/D', $name)) {
                throw new InvalidArgumentException('Use a filename for --write, or use --write - with a named recipe.');
            }
            $root = dirname(__DIR__, 2);
            $phpPort = renderPhpPort($program, $name, $functions, $reads);
            // Each replay backend starts from the same pre-emission flag analysis.
            foreach ($functions as $body) {
                foreach ($body as $instruction) {
                    unset($instruction->extra['keep_flags']);
                }
            }
            $outputs = [
                "$root/godot/original/port/gen/$name.gd" => renderGodotPort($program, $name, $functions, $reads),
                "$root/tools/port68k/out/$name.php" => $phpPort,
            ];
            foreach ($outputs as $path => $content) {
                makeDirectory(dirname($path));
                writeFile($path, $content);
                echo "-> $path\n";
            }
        }

        return 0;
    } catch (InvalidArgumentException $error) {
        fwrite(STDERR, generatorUsage()."\n\n".$error->getMessage()."\n");

        return 2;
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");

        return 1;
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    exit(generatorMain(array_slice($argv, 1)));
}
