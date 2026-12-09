<?php

declare(strict_types=1);

namespace Fury\Port68k;

use Fury\Emu\Game;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

use function Fury\Emu\parseGameKeys;
use function Fury\Mac\readFile;
use function Fury\Mac\writeFile;
use function Fury\Tools\makeDirectory;

require_once __DIR__.'/runtime.php';
require_once dirname(__DIR__).'/cli.php';
require_once dirname(__DIR__).'/emu/game.php';
require_once dirname(__DIR__).'/mac/hfs.php';

const FRAME_ENTRY = 0x130812;
const LEVEL_OVER = 0x130dfe;
const WORLD = 0x400000;
const FRAME_FIELDS = ['x' => -0x51bc, 'y' => -0x51ba, 'vx' => -0x542a, 'vy' => -0x5428, 'form' => -0x585a];

function replayUsage(): string
{
    return <<<'USAGE'
Usage: php tools/port68k/replay.php EDITION LEVEL [--frames N] [--keys SCRIPT]
           [--start N] [--dump PATH] [--module NAME_OR_PATH] [--sources DIR]
       php tools/port68k/replay.php --snapshot PATH [--frames N] [--module NAME_OR_PATH]

Compare the PHP frame module with the original's trace. In snapshot mode PATH is
the base of an existing .mem/.json pair from replay or boot; no emulator is started.
USAGE;
}

function replayArguments(array $arguments): array
{
    $positionals = [];
    $options = [];
    $readOptions = true;
    for ($i = 0; $i < count($arguments); ++$i) {
        $argument = $arguments[$i];
        if ($readOptions && $argument === '--') {
            $readOptions = false;
            continue;
        }
        if ($readOptions && in_array($argument, ['-h', '--help'], true)) {
            return [[], ['help' => true]];
        }
        if (!$readOptions || !str_starts_with($argument, '--')) {
            if ($readOptions && str_starts_with($argument, '-') && !preg_match('/^-\d+$/D', $argument)) {
                throw new InvalidArgumentException("Unrecognized option: $argument");
            }
            $positionals[] = $argument;
            continue;
        }
        [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, null);
        if (!in_array($name, ['frames', 'keys', 'start', 'dump', 'module', 'sources', 'snapshot'], true)) {
            throw new InvalidArgumentException("Unrecognized option: --$name");
        }
        $value ??= $arguments[++$i] ?? null;
        if ($value === null || str_starts_with($value, '--') || ($value === '' && $name !== 'keys')) {
            throw new InvalidArgumentException("--$name requires a value.");
        }
        $options[$name] = $value;
    }

    return [$positionals, $options];
}

function replayInteger(string $value, string $label): int
{
    if (!preg_match('/^[+-]?\d+$/D', $value)) {
        throw new InvalidArgumentException("$label must be an integer.");
    }

    return (int) $value;
}

/** Load one generated module so frame and startup can retain overlapping routine names. */
function replayPort(string $module): GeneratedPort
{
    $port = loadGeneratedPort($module);
    if (!$port::hasRoutine(FRAME_ENTRY)) {
        throw new RuntimeException("$module does not contain the generated frame entry.");
    }

    return $port;
}

function loadGeneratedPort(string $module): GeneratedPort
{
    $path = str_contains($module, '/') || str_ends_with($module, '.php')
        ? $module
        : __DIR__."/out/$module.php";
    if (!is_file($path)) {
        throw new RuntimeException("No generated PHP module at $path. Run tools/port68k/gen.php --write with the appropriate recipe.");
    }
    $port = require $path;
    if (!$port instanceof GeneratedPort) {
        throw new RuntimeException("$path does not contain a generated port.");
    }

    return $port;
}

function loadNativeHandlers(array $paths): array
{
    $handlers = [];
    foreach ($paths as $path) {
        if (!is_file($path)) {
            throw new InvalidArgumentException("Native module does not exist: $path.");
        }
        $module = (static fn (string $file): mixed => require $file)($path);
        if (!is_array($module)) {
            throw new InvalidArgumentException("Native module must return named handlers: $path.");
        }
        foreach ($module as $name => $handler) {
            if (!is_string($name) || !is_callable($handler) || isset($handlers[$name])) {
                throw new InvalidArgumentException("Invalid or duplicate native handler in $path.");
            }
            $handlers[$name] = $handler;
        }
    }

    return $handlers;
}

function defaultNativeModules(): array
{
    $directory = dirname(__DIR__).'/native';

    return array_map(static fn (string $name): string => "$directory/$name.php",
        ['objects', 'tiny', 'behaviour', 'sound']);
}

/** @return array{string, array} Compressed memory and the retained snapshot metadata. */
function captureReplay(string $edition, int $level, int $frames, int $start, string $keys, ?string $sources): array
{
    $game = new Game($edition, $level, sources: $sources);

    return $game->captureFrameReplay($frames, $start, $keys);
}

function replayBase(string $path): string
{
    $suffix = pathinfo($path, PATHINFO_EXTENSION);
    $name = basename($path);

    return $suffix !== '' && $name !== '.'.$suffix ? substr($path, 0, -strlen($suffix) - 1) : $path;
}

function loadReplayFiles(string $base): array
{
    $compressed = readFile("$base.mem");
    $metadata = json_decode(readFile("$base.json"), true, flags: JSON_THROW_ON_ERROR);
    if (!is_array($metadata) || !is_int($metadata['frame'] ?? null) || !is_array($metadata['trace'] ?? null)
        || count($metadata['d'] ?? []) !== 8 || count($metadata['a'] ?? []) !== 8) {
        throw new RuntimeException("Invalid replay metadata in $base.json.");
    }

    return [$compressed, $metadata];
}

function replayCpu(GeneratedPort $port, string $compressed, array $metadata): Cpu68k
{
    $memory = @gzuncompress($compressed, 0x1000000);
    if ($memory === false || strlen($memory) !== 0x1000000) {
        throw new RuntimeException('The replay snapshot must contain exactly 16 MiB of emulated memory.');
    }
    $cpu = new Cpu68k($memory);
    $cpu->d = $metadata['d'];
    $cpu->a = $metadata['a'];
    $cpu->ticks = $metadata['ticks'];
    $cpu->vblTasks = $metadata['vbl_tasks'];
    $cpu->timeTasks = $metadata['time_tasks'];
    $cpu->blockSizes = $metadata['block_sizes'];
    $cpu->colours = $metadata['colours'];
    foreach (['x', 'n', 'z', 'v', 'c'] as $name) {
        $cpu->{'f'.$name} = $metadata['flags'][$name] ?? 0;
    }
    $cpu->dispatch = $port::dispatch(...);
    $cpu->onTrap = macTrap(...);

    return $cpu;
}

function replayFrame(Cpu68k $cpu, bool $withScreen): array
{
    $frame = [];
    foreach (FRAME_FIELDS as $name => $offset) {
        $value = $cpu->r16(WORLD + $offset);
        $frame[$name] = $name === 'form' ? $value : Cpu68k::signed($value, 2);
    }
    if ($withScreen) {
        $screen = $cpu->r32(WORLD - 0x10a);
        $width = $cpu->r32(WORLD - 0x112);
        $height = $cpu->r32(WORLD - 0x10e);
        if ($screen > strlen($cpu->mem) || ($height > 0 && $width > intdiv(strlen($cpu->mem) - $screen, $height))) {
            throw new RuntimeException('The replay screen is outside the emulated memory.');
        }
        $frame['screen'] = md5(substr($cpu->mem, $screen, $width * $height));
    }

    return $frame;
}

function replayFrames(GeneratedPort $port, Cpu68k $cpu, array $metadata, ?int $limit = null): int
{
    $keysAt = parseGameKeys($metadata['keys']);
    $trace = $limit === null ? $metadata['trace'] : array_slice($metadata['trace'], 0, $limit);
    $start = $metadata['frame'];
    $firstDifference = null;
    foreach ($trace as $index => $expected) {
        $frame = $start + $index;
        $keys = $keysAt($frame);
        $cpu->keymap = keymapOf($keys);
        try {
            $port::dispatch($cpu, FRAME_ENTRY);
            $actual = replayFrame($cpu, isset($expected['screen']));
        } catch (RuntimeException $error) {
            throw new RuntimeException("frame $frame: ".$error->getMessage(), previous: $error);
        }
        $same = $actual == $expected;
        if (!$same) {
            $firstDifference ??= $frame;
        }
        if ($index % 30 === 0 || !$same) {
            printf("frame %d: keys %s %s", $frame, $keys === '' ? '-' : $keys, json_encode($actual, JSON_THROW_ON_ERROR));
            if (!$same) {
                echo '  original '.json_encode($expected, JSON_THROW_ON_ERROR);
            }
            echo "\n";
        }
        if ($cpu->stop === LEVEL_OVER || ($cpu->stop === 0x130df6 && $cpu->r8(WORLD - 0x5897) !== 0)
            || ($firstDifference !== null && $frame > $firstDifference + 3)) {
            break;
        }
    }
    echo $firstDifference === null ? "the port matches the original on every frame\n" : "first difference at frame $firstDifference\n";

    return $firstDifference === null ? 0 : 1;
}

function replayMain(array $arguments): int
{
    try {
        [$positionals, $options] = replayArguments($arguments);
        if (isset($options['help'])) {
            echo replayUsage()."\n";

            return 0;
        }
        $snapshot = $options['snapshot'] ?? null;
        if (($snapshot === null && count($positionals) !== 2) || ($snapshot !== null && $positionals !== [])) {
            throw new InvalidArgumentException('Provide EDITION LEVEL or --snapshot PATH.');
        }
        $frames = isset($options['frames']) ? replayInteger($options['frames'], '--frames') : null;
        $start = replayInteger($options['start'] ?? '1', '--start');
        if (($frames !== null && $frames < 0) || $start < 0) {
            throw new InvalidArgumentException('--frames and --start require non-negative values.');
        }
        if ($snapshot !== null && array_intersect(['keys', 'start', 'sources', 'dump'], array_keys($options)) !== []) {
            throw new InvalidArgumentException('A saved snapshot supplies its own keys and start frame.');
        }

        $port = replayPort($options['module'] ?? 'frame');
        [$compressed, $metadata] = $snapshot === null
            ? captureReplay($positionals[0], replayInteger($positionals[1], 'LEVEL'), $frames ?? 120, $start,
                $options['keys'] ?? '', $options['sources'] ?? null)
            : loadReplayFiles(replayBase($snapshot));
        $originalFrames = $metadata['original_frames'] ?? $metadata['frame'] + count($metadata['trace']);
        unset($metadata['original_frames']);
        printf("original: %d frames; the port starts at frame %d\n", $originalFrames, $metadata['frame']);

        if (isset($options['dump'])) {
            $base = replayBase($options['dump']);
            makeDirectory(dirname($base));
            writeFile("$base.mem", $compressed);
            $dump = $metadata;
            $dump['time_tasks'] = (object) $metadata['time_tasks'];
            $dump['block_sizes'] = (object) $metadata['block_sizes'];
            writeFile("$base.json", json_encode($dump, JSON_THROW_ON_ERROR)."\n");
            echo "start state -> {$options['dump']}.mem / .json\n";
        }

        return replayFrames($port, replayCpu($port, $compressed, $metadata), $metadata, $snapshot === null ? null : $frames);
    } catch (InvalidArgumentException $error) {
        fwrite(STDERR, replayUsage()."\n\n".$error->getMessage()."\n");

        return 2;
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");

        return 1;
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    exit(replayMain(array_slice($argv, 1)));
}
