<?php

declare(strict_types=1);

namespace Fury\Port68k;

use Closure;
use Fury\Emu\MacMemory;
use InvalidArgumentException;
use RuntimeException;
use Throwable;

use function Fury\Emu\parseGameKeys;
use function Fury\Mac\writeFile;
use function Fury\Tools\makeDirectory;
use function Fury\Tools\options;

require_once __DIR__.'/boot_cache.php';
require_once __DIR__.'/replay.php';

function bootUsage(): string
{
    return <<<'USAGE'
Usage: php tools/port68k/boot.php EDITION LEVEL [--frames N] [--keys SCRIPT]
           [--free] [--lockstep] [--new-game NAME] [--time idle|cpu]
           [--dump PATH] [--wav DIR] [--show N] [--fresh] [--cache DIR] [--sources DIR]
           [--startup NAME_OR_PATH] [--frame NAME_OR_PATH] [--native] [--native-module FILE ...]

Compare the generated PHP port with the original's Macintosh start-up and play.
USAGE;
}

function compareBootState(string $label, array $port, array $original, array $dirty, int $decoder, int $show): bool
{
    [$mine, $md, $ma] = $port;
    [$theirs, $td, $ta] = $original;
    $sp = min($ma[7], $ta[7]);
    $count = 0;
    $runs = [];
    $start = $last = null;
    foreach (bootMemoryDifferences($mine, $theirs) as $address) {
        if (isset($dirty[$address]) || ($address >= 0x16a && $address < 0x16e)
            || ($address >= MacMemory::STACK - 0x20000 && $address < $sp)
            || ($address >= $decoder && $address < $decoder + 30000)) {
            continue;
        }
        ++$count;
        if ($last === null || $address > $last + 8) {
            if ($start !== null && count($runs) < $show) {
                $runs[] = [$start, $last];
            }
            $start = $address;
        }
        $last = $address;
    }
    if ($start !== null && count($runs) < $show) {
        $runs[] = [$start, $last];
    }
    $registers = [];
    foreach (['d' => [$md, $td], 'a' => [$ma, $ta]] as $bank => [$values, $expected]) {
        foreach ($values as $register => $value) {
            if ($value !== $expected[$register]) {
                $registers[] = sprintf('%s%d 0x%x/0x%x', $bank, $register, $value, $expected[$register]);
            }
        }
    }
    printf("%s: registers %s; %d bytes differ (%d written by the original's VBL tasks left out)\n",
        $label, $registers === [] ? 'identical' : implode(', ', $registers), $count, count($dirty));
    foreach ($runs as [$start, $last]) {
        $length = $last - $start + 1;
        printf("  0x%x..0x%x (%d): port %s original %s\n", $start, $last, $length,
            bin2hex(substr($mine, $start, min($length, 12))), bin2hex(substr($theirs, $start, min($length, 12))));
    }

    return $count === 0 && $registers === [];
}

function reportBootEntries(array $port, array $original): void
{
    $j = 0;
    foreach ($port as $i => [$address, $registers, $loose]) {
        for ($k = $j; $k < min($j + 4, count($original)) && $original[$k][0] !== $address; ++$k) {
            // The original also logs entries reached by a branch.
        }
        [$expectedAddress, $expected] = ($original[$k][0] ?? null) === $address
            ? $original[$k] : ($original[$j] ?? [0, $registers]);
        $differences = [];
        foreach ($registers as $index => $value) {
            if ($value !== $expected[$index] && !in_array($index, [1, 8, 9], true) && ($index !== 0 || !$loose)) {
                $name = $index < 8 ? 'd'.$index : 'a'.($index - 8);
                $differences[] = sprintf('%s 0x%x/0x%x', $name, $value, $expected[$index]);
            }
        }
        if ($address !== $expectedAddress || $differences !== []) {
            printf("routine entry %d: port 0x%x, original 0x%x; registers %s\n",
                $i, $address, $expectedAddress, implode(', ', $differences));
            foreach (array_slice($port, max(0, $i - 6), min(6, $i)) as [$previous]) {
                printf("   before: 0x%x\n", $previous);
            }

            return;
        }
        $j = $k + 1;
    }
    printf("lockstep: %d routine entries alike (%d logged in the original)\n", count($port), count($original));
}

function compareBootSound(Bootstrap $boot, array $original, ?string $wav): bool
{
    $sound = $boot->glue->game->sound;
    $channels = $sound->out;
    ksort($channels, SORT_NUMERIC);
    $ok = true;
    foreach ($channels as $channel => $samples) {
        [$expected] = $original[$channel] ?? [''];
        $length = min(strlen($samples), strlen($expected));
        $matches = $length > 0 && strncmp($samples, $expected, $length) === 0;
        $histogram = count_chars($samples);
        $loud = strlen($samples) - array_sum(array_slice($histogram, 0x7e, 5));
        $rate = ($sound->rates[$channel] ?? 0) / 65536;
        printf("sound, channel 0x%x at %.1f Hz: %d samples (%d not silent), %s the original's over %d\n",
            $channel, $rate, strlen($samples), $loud, $matches ? 'the same as' : 'DIFFERENT from', $length);
        $ok = $matches && $ok;
        if ($wav !== null) {
            makeDirectory($wav);
            $size = strlen($samples);
            $padding = $size % 2;
            $hz = (int) round($rate) ?: 11127;
            $header = 'RIFF'.pack('V', 36 + $size + $padding).'WAVEfmt '.pack('VvvVVvv', 16, 1, 1, $hz, $hz, 1, 8);
            writeFile(sprintf('%s/channel_%x.wav', $wav, $channel), $header.'data'.pack('V', $size).$samples.str_repeat("\0", $padding));
        }
    }

    return $ok;
}

function playBootFrames(Bootstrap $boot, Closure $keys, array $reference, array $trace, array $dirty, int $show): array
{
    $cpu = $boot->cpu;
    $cpu->trapLog = $boot->glue->qLog = null;
    $ended = null;
    $played = 0;
    foreach ($trace as $frame => $expected) {
        $boot->playFrame($keys($frame));
        ++$played;
        $actual = replayFrame($cpu, isset($expected['screen']));
        if ($actual !== $expected) {
            printf("frame %d: port %s\n         original %s\n",
                $frame, json_encode($actual, JSON_THROW_ON_ERROR), json_encode($expected, JSON_THROW_ON_ERROR));

            return [$frame, $ended, $played];
        }
        if (!$boot->levelOver()) {
            continue;
        }
        if (!in_array($frame, $reference['level_over'], true)) {
            printf("frame %d: the port leaves the loop; the original leaves at frames %s\n", $frame, implode(', ', $reference['level_over']));

            return [$frame, $ended, $played];
        }
        $cpu->keymap = keymapOf($keys($frame + 1));
        if ($boot->resume(LEVEL_OVER_ENTRY)) {
            printf("frame %d: next pass of the frame loop at tick %d\n", $frame, $cpu->ticks);

            continue;
        }
        printf("frame %d: setup_level returns\n", $frame);
        $ended = ['frame' => $frame, 'md5' => md5($cpu->mem), 'd' => $cpu->d, 'a' => $cpu->a];
        if (!isset($reference['end']) || !compareBootState('where setup_level returns',
            [$cpu->mem, $cpu->d, $cpu->a], $reference['end'], $dirty, $cpu->r32(WORLD - 0x6ece), $show)) {
            return [$frame, $ended, $played];
        }
        if (!$boot->resume(0x13214c)) {
            break;
        }
        printf("frame %d: main's event loop returned to play at tick %d\n", $frame, $cpu->ticks);
    }

    return [null, $ended, $played];
}

function bootMain(array $arguments): int
{
    try {
        if (array_intersect(['--help', '-h'], $arguments) !== []) {
            echo bootUsage()."\n";

            return 0;
        }
        if (count($arguments) < 2) {
            throw new InvalidArgumentException('EDITION and LEVEL are required.');
        }
        [$edition, $level] = array_slice($arguments, 0, 2);
        $level = replayInteger($level, 'LEVEL');
        $options = options(array_slice($arguments, 2), ['free', 'lockstep', 'fresh', 'native'],
            ['frames', 'keys', 'new-game', 'time', 'dump', 'wav', 'show', 'sources', 'startup', 'frame', 'cache', 'native-module'],
            ['native-module']);
        $frames = replayInteger($options['frames'] ?? '0', '--frames');
        $show = replayInteger($options['show'] ?? '12', '--show');
        $time = $options['time'] ?? 'idle';
        if ($frames < 0 || $show < 0 || !in_array($time, ['idle', 'cpu'], true)) {
            throw new InvalidArgumentException('Use non-negative frame and report counts and --time idle or cpu.');
        }
        $sources = $options['sources'] ?? dirname(__DIR__, 2).'/sources';
        $keys = parseGameKeys($options['keys'] ?? '');
        $startup = loadGeneratedPort($options['startup'] ?? 'startup');
        $frame = replayPort($options['frame'] ?? 'frame');
        $lockstep = isset($options['lockstep']);
        if ($lockstep && !$startup::TRACES_ROUTINES) {
            throw new RuntimeException('Regenerate startup.php with the current gen.php to record routine entries.');
        }
        [$initial, $ref, $log, $dirty, $trace, $originalEntries] = cachedBootReference(
            $edition, $level, $sources, $frames, $options['keys'] ?? '', $lockstep ? $startup::routineAddresses() : null,
            $time === 'idle', $options['new-game'] ?? null, isset($options['fresh']), $options['cache'] ?? null,
        );
        if (!isset($ref['mem'])) {
            throw new RuntimeException('The original did not reach the frame loop.');
        }
        printf("original: frame loop entered at tick %d, %d traps%s\n", $ref['ticks'], count($log),
            $time === 'idle' ? sprintf('; %d ticks from the CPU budget', $ref['budget_ticks']) : '');
        $boot = new Bootstrap($edition, $level, $sources, $startup, $frame);
        $cpu = $boot->cpu;
        if ($cpu->mem !== $initial) {
            throw new RuntimeException('The emulator and the port have different initial memory.');
        }
        unset($initial);
        $portEntries = [];
        if ($lockstep) {
            $cpu->onRoutine = static function (int $address) use ($boot, $cpu, &$portEntries): void {
                $portEntries[] = [$address, [...$cpu->d, ...$cpu->a], $boot->glue->loose];
                $boot->glue->loose = false;
            };
        }
        $free = isset($options['free']);
        $boot->start($keys(0), $free ? null : $log, $free ? null : $ref['q_log'], $options['new-game'] ?? null);
        $cpu->onRoutine = null;
        if ($lockstep) {
            reportBootEntries($portEntries, $originalEntries);
        }
        printf("port: frame loop entered at tick %d\n", $cpu->ticks);
        $decoder = $cpu->r32(WORLD - 0x6ece);
        $ok = compareBootState('after start-up (3:0x11d8 returned)', $boot->afterStartup, $ref['startup'], $dirty, $decoder, $show);
        $ok = compareBootState('at 3:0x812', [$cpu->mem, $cpu->d, $cpu->a], [$ref['mem'], $ref['d'], $ref['a']], $dirty, $decoder, $show) && $ok;
        unset($ref['mem'], $ref['startup']);

        if (isset($options['dump'])) {
            $base = replayBase($options['dump']);
            makeDirectory(dirname($base));
            writeFile("$base.mem", gzcompress($cpu->mem, 6));
            $metadata = [
                'about' => 'The PHP port at the first frame entry (tools/port68k/boot.php)',
                'level' => $level, 'frame' => 0, 'd' => $cpu->d, 'a' => $cpu->a,
                'flags' => ['x' => $cpu->fx, 'n' => $cpu->fn, 'z' => $cpu->fz, 'v' => $cpu->fv, 'c' => $cpu->fc],
                'ticks' => $cpu->ticks, 'vbl_tasks' => $cpu->vblTasks, 'time_tasks' => $cpu->timeTasks,
                'block_sizes' => $cpu->blockSizes, 'colours' => $cpu->colours, 'keys' => $options['keys'] ?? '',
                'trace' => $trace, 'new_game' => $options['new-game'] ?? null,
            ];
            writeFile("$base.json", json_encode($metadata, JSON_THROW_ON_ERROR)."\n");
            printf("start state -> %s.mem / .json\n", $base);
        }
        if ($frames > 0) {
            $modules = $options['native-module'] ?? (isset($options['native']) ? defaultNativeModules() : []);
            $cpu->nativeHandlers = loadNativeHandlers($modules);
            [$bad, $ended, $played] = playBootFrames($boot, $keys, $ref, $trace, $dirty, $show);
            echo $bad === null ? "frames: the port matches the original on all $played\n" : "frames: first difference at frame $bad\n";
            $framesOk = $bad === null && compareBootSound($boot, $ref['sound'], $options['wav'] ?? null);
            $ok = ($free || $ok) && $framesOk;
            if (isset($base, $ended)) {
                $metadata['end'] = $ended;
                writeFile("$base.json", json_encode($metadata, JSON_THROW_ON_ERROR)."\n");
            }
        }

        return $ok ? 0 : 1;
    } catch (InvalidArgumentException $error) {
        fwrite(STDERR, bootUsage()."\n\n".$error->getMessage()."\n");

        return 2;
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");

        return 1;
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    exit(bootMain(array_slice($argv, 1)));
}
