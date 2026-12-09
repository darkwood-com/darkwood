<?php

declare(strict_types=1);

namespace Fury\Port68k;

use Closure;
use InvalidArgumentException;
use Random\Engine\Mt19937;
use Random\Randomizer;
use RuntimeException;
use Throwable;

use function Fury\Emu\parseGameKeys;
use function Fury\Mac\readFile;
use function Fury\Tools\options;

require_once dirname(__DIR__).'/port68k/boot_reference.php';
require_once dirname(__DIR__).'/port68k/program.php';
require_once dirname(__DIR__).'/port68k/replay.php';
require_once __DIR__.'/check_fixtures.php';

final class NativeCheckBudgetExceeded extends RuntimeException
{
}

final class NativeCheck
{
    private array $calls = [];
    private array $compared = [];
    private array $flagsOnly = [];
    private array $writes = [];
    private array $fuzzed = [];
    private array $direct = [];
    private array $budgetExceeded = [];
    private int $differences = 0;
    private ?int $directAddress = null;
    private readonly Randomizer $rng;

    public function __construct(
        private readonly GeneratedPort $frame,
        private readonly array $addresses,
        private readonly array $handlers,
        private readonly int $limit,
        private readonly int $every,
        private readonly int $fuzz,
        private readonly int $provoke,
        private readonly array $fuzzOnly,
        private readonly array $directOnly,
    ) {
        $this->rng = new Randomizer(new Mt19937(1));
    }

    public function attach(Cpu68k $cpu): void
    {
        $this->calls = $this->compared = $this->flagsOnly = $this->writes = [];
        $this->fuzzed = $this->direct = $this->budgetExceeded = [];
        foreach ($this->handlers as $name => $handler) {
            $cpu->nativeHandlers[$name] = fn (Cpu68k $cpu): bool => $this->compare($cpu, $name, $handler);
        }
        if ($this->provoke > 0) {
            $cpu->onRoutine = fn (int $address) => $this->provokeAt($cpu, $address);
        }
    }

    private function compare(Cpu68k $cpu, string $name, callable $handler): bool
    {
        $count = $this->calls[$name] = ($this->calls[$name] ?? 0) + 1;
        if ($count > $this->limit && ($this->every === 0 || $count % $this->every !== 0)) {
            return $handler($cpu);
        }

        $address = $this->addresses[$name];
        if ($this->fuzz > 0 && ($this->fuzzOnly === [] || isset($this->fuzzOnly[$address]))) {
            $this->fuzzCall($cpu, $address, $name, $handler);
        }
        $expected = $this->generatedState($cpu, $name);
        $before = $cpu->mem;
        $stack = $cpu->a[7];
        $liveHandlers = $cpu->nativeHandlers;
        $cpu->nativeHandlers = $this->handlers;
        try {
            $handled = $handler($cpu);
        } finally {
            $cpu->nativeHandlers = $liveHandlers;
        }
        if (!$handled) {
            return false;
        }
        $this->compared[$name] = ($this->compared[$name] ?? 0) + 1;
        if (substr($before, 0, $stack - 0x100) !== substr($expected->mem, 0, $stack - 0x100)
            || substr($before, $stack + 4) !== substr($expected->mem, $stack + 4)) {
            $this->writes[$name] = ($this->writes[$name] ?? 0) + 1;
        }
        // The native handler leaves the return address for the generated caller to pop.
        $expected->a[7] = ($expected->a[7] - 4) & 0xffffffff;
        $expectedFlags = self::flags($expected);
        $actualFlags = self::flags($cpu);
        if ($expected->mem !== $cpu->mem || $expected->d !== $cpu->d || $expected->a !== $cpu->a) {
            if (++$this->differences <= 5) {
                $bytes = [];
                foreach (bootMemoryDifferences($expected->mem, $cpu->mem) as $address) {
                    $bytes[] = sprintf('0x%x:%02x/%02x', $address, $expected->r8($address), $cpu->r8($address));
                    if (count($bytes) === 8) {
                        break;
                    }
                }
                $registers = [];
                foreach (['d', 'a'] as $bank) {
                    foreach ($expected->$bank as $index => $value) {
                        if ($value !== $cpu->{$bank}[$index]) {
                            $registers[] = sprintf('%s%d:%x/%x', $bank, $index, $value, $cpu->{$bank}[$index]);
                        }
                    }
                }
                printf("  %s call %d: generated/native memory [%s], registers [%s]\n",
                    routineName($this->addresses[$name]), $count, implode(', ', $bytes), implode(', ', $registers));
            }
            [$cpu->mem, $cpu->d, $cpu->a] = [$expected->mem, $expected->d, $expected->a];
        } elseif ($expectedFlags !== $actualFlags) {
            $this->flagsOnly[$name] = ($this->flagsOnly[$name] ?? 0) + 1;
        }

        // The generator omits dead flags. Carry its flags into subsequent reference comparisons.
        [$cpu->fx, $cpu->fn, $cpu->fz, $cpu->fv, $cpu->fc] = $expectedFlags;

        return true;
    }

    private function isolatedCpu(Cpu68k $cpu): Cpu68k
    {
        // A new CPU has no references into the live Macintosh runtime.
        $expected = new Cpu68k($cpu->mem);
        $sideEffect = static fn (): never => throw new RuntimeException('An isolated native check reached Macintosh I/O.');
        foreach (get_object_vars($cpu) as $property => $value) {
            if (!$value instanceof Closure && $property !== 'nativeHandlers') {
                $expected->$property = $value;
            }
        }
        $expected->onTrap = $expected->onStub = $expected->onSound = $sideEffect;
        $frame = $this->frame;
        $expected->dispatch = $frame::dispatch(...);
        $budget = $this->directAddress === null ? null : (NativeCheckFixtures::BUDGET[$this->directAddress] ?? null);
        if ($budget !== null) {
            [$watched, $left] = $budget;
            $expected->onRoutine = static function (int $entry) use ($watched, &$left): void {
                if ($entry === $watched && --$left < 0) {
                    throw new NativeCheckBudgetExceeded();
                }
            };
        }

        return $expected;
    }

    private function generatedState(Cpu68k $cpu, string $name): Cpu68k
    {
        $expected = $this->isolatedCpu($cpu);
        // Execute the generated body for the routine under test. Other subroutines run as in the Native path.
        $expected->nativeHandlers = $this->handlers;
        $expected->nativeHandlers[$name] = static fn (): bool => false;
        $this->frame::dispatch($expected, $this->addresses[$name]);

        return $expected;
    }

    private function fuzzCall(Cpu68k $cpu, int $address, string $name, callable $handler): void
    {
        $fields = NativeCheckFixtures::FUZZ[$address] ?? [];
        $setup = NativeCheckFixtures::FUZZ_SETUP[$address] ?? null;
        if ($fields === [] && $setup === null) {
            return;
        }
        for ($i = 0; $i < $this->fuzz; ++$i) {
            $trial = $this->isolatedCpu($cpu);
            foreach ($fields as [$at, $size]) {
                $trial->mem = substr_replace($trial->mem, $this->rng->getBytes($size), $at, $size);
            }
            if ($setup !== null) {
                NativeCheckFixtures::$setup($trial, $this->rng);
            }
            $trial->nativeHandlers = $this->handlers;
            $expected = $this->generatedState($trial, $name);
            if (!$handler($trial)) {
                continue;
            }
            $trial->a[7] = ($trial->a[7] + 4) & 0xffffffff;
            $this->fuzzed[$name] = ($this->fuzzed[$name] ?? 0) + 1;
            if (($trial->mem !== $expected->mem || $trial->d !== $expected->d || $trial->a !== $expected->a)
                && ++$this->differences <= 5) {
                printf("  %s fuzz trial %d: generated and Native state differ\n", routineName($address), $this->fuzzed[$name]);
            }
        }
    }

    private function provokeAt(Cpu68k $cpu, int $host): void
    {
        $prepare = NativeCheckFixtures::PROVOKE[$host] ?? null;
        if ($prepare === null) {
            return;
        }
        for ($i = 0; $i < $this->provoke; ++$i) {
            $trial = $this->isolatedCpu($cpu);
            $trial->nativeHandlers = $cpu->nativeHandlers;
            NativeCheckFixtures::$prepare($trial, $this->rng);
            $this->frame::dispatch($trial, $host);
            foreach (NativeCheckFixtures::DIRECT as $address => $setup) {
                if ($this->directOnly !== [] && !isset($this->directOnly[$address])) {
                    continue;
                }
                $this->directAddress = $address;
                try {
                    $trial = $this->isolatedCpu($cpu);
                    $trial->nativeHandlers = $cpu->nativeHandlers;
                    if (NativeCheckFixtures::$setup($trial, $this->rng)) {
                        $trial->a[7] = ($trial->a[7] - 4) & 0xffffffff;
                        $trial->w32($trial->a[7], 0);
                        $this->frame::dispatch($trial, $address);
                        $this->direct[$address] = ($this->direct[$address] ?? 0) + 1;
                    }
                } catch (NativeCheckBudgetExceeded) {
                    $this->budgetExceeded[$address] = ($this->budgetExceeded[$address] ?? 0) + 1;
                } finally {
                    $this->directAddress = null;
                }
            }
        }
    }

    private static function flags(Cpu68k $cpu): array
    {
        return [$cpu->fx, $cpu->fn, $cpu->fz, $cpu->fv, $cpu->fc];
    }

    public function report(int $level, int $frames): void
    {
        printf("level %d: %d frames, %d calls, %d compared, %d differing overall; flags only: %d\n",
            $level, $frames, array_sum($this->calls), array_sum($this->compared), $this->differences, array_sum($this->flagsOnly));
        foreach ($this->calls as $name => $count) {
            printf("  %s %-26s called %d, compared %d, writes outside stack %d, flags only %d\n",
                routineName($this->addresses[$name]), $name, $count, $this->compared[$name] ?? 0,
                $this->writes[$name] ?? 0, $this->flagsOnly[$name] ?? 0);
        }
        if ($this->fuzz > 0 || $this->provoke > 0) {
            printf("  %d fuzz trials, %d direct calls, %d direct calls interrupted by their budget\n",
                array_sum($this->fuzzed), array_sum($this->direct), array_sum($this->budgetExceeded));
        }
    }

    public function status(): int
    {
        return (int) ($this->differences !== 0);
    }
}

function nativeCheckUsage(): string
{
    return <<<'USAGE'
Usage: php tools/native/check.php EDITION LEVEL [LEVEL ...]
           [--frames N] [--keys SCRIPT] [--limit N] [--every N]
           [--fuzz N] [--provoke N] [--fuzz-only f_SEG_OFFSET,...] [--direct-only f_SEG_OFFSET,...]
           [--sources DIR] [--startup NAME_OR_PATH] [--frame NAME_OR_PATH]
           [--recipe PATH] [--native-module FILE ...]

Compare Native rewrites reached during play against generated routines, from the same state.
USAGE;
}

function nativeCheckFilter(string $names, array $fixtures, string $option): array
{
    $byName = [];
    foreach (array_keys($fixtures) as $address) {
        $byName[routineName($address)] = $address;
    }
    $selected = [];
    foreach (explode(',', $names) as $name) {
        if (!isset($byName[$name])) {
            throw new InvalidArgumentException("Unknown routine $name in --$option.");
        }
        $selected[$byName[$name]] = true;
    }

    return $selected;
}

function nativeCheckMain(array $arguments): int
{
    try {
        if (array_intersect(['--help', '-h'], $arguments) !== []) {
            echo nativeCheckUsage(), "\n";

            return 0;
        }
        $edition = array_shift($arguments);
        $levels = [];
        while (isset($arguments[0]) && !str_starts_with($arguments[0], '--')) {
            $levels[] = replayInteger(array_shift($arguments), 'LEVEL');
        }
        if ($edition === null || $levels === []) {
            throw new InvalidArgumentException('EDITION and at least one LEVEL are required.');
        }
        $settings = options($arguments, [],
            ['frames', 'keys', 'limit', 'every', 'fuzz', 'provoke', 'fuzz-only', 'direct-only',
                'sources', 'startup', 'frame', 'recipe', 'native-module'], ['native-module']);
        $frames = replayInteger($settings['frames'] ?? '300', '--frames');
        $limit = replayInteger($settings['limit'] ?? '300', '--limit');
        $every = replayInteger($settings['every'] ?? '0', '--every');
        $fuzz = replayInteger($settings['fuzz'] ?? '0', '--fuzz');
        $provoke = replayInteger($settings['provoke'] ?? '0', '--provoke');
        if (min($frames, $limit, $every, $fuzz, $provoke) < 0) {
            throw new InvalidArgumentException('Frame count and sampling settings must be non-negative.');
        }
        $root = dirname(__DIR__, 2);
        $keys = parseGameKeys($settings['keys'] ?? '-*20,R*90,U*15,R*60,L*40,U*10,R*200');
        $startup = loadGeneratedPort($settings['startup'] ?? 'startup');
        $frame = replayPort($settings['frame'] ?? 'frame');
        $recipe = json_decode(readFile($settings['recipe'] ?? "$root/tools/port68k/frame.json"), true, flags: JSON_THROW_ON_ERROR);
        $modules = $settings['native-module'] ?? defaultNativeModules();
        $handlers = loadNativeHandlers($modules);
        $natives = array_flip($recipe['natives'] ?? []);
        $addresses = [];
        foreach ($handlers as $name => $_) {
            if (!isset($natives[$name]) || !$frame::hasRoutine($addresses[$name] = parseAddress($natives[$name]))) {
                throw new InvalidArgumentException("The generated frame has no recipe entry for native routine $name.");
            }
        }
        $fuzzOnly = isset($settings['fuzz-only'])
            ? nativeCheckFilter($settings['fuzz-only'], NativeCheckFixtures::FUZZ + NativeCheckFixtures::FUZZ_SETUP, 'fuzz-only') : [];
        $directOnly = isset($settings['direct-only'])
            ? nativeCheckFilter($settings['direct-only'], NativeCheckFixtures::DIRECT, 'direct-only') : [];
        $check = new NativeCheck($frame, $addresses, $handlers, $limit, $every, $fuzz, $provoke, $fuzzOnly, $directOnly);
        foreach ($levels as $level) {
            $boot = new Bootstrap($edition, $level, $settings['sources'] ?? "$root/sources", $startup, $frame);
            $boot->start($keys(0));
            $check->attach($boot->cpu);
            $played = 0;
            while ($played < $frames && !$boot->levelOver()) {
                $boot->playFrame($keys($played++));
            }
            $check->report($level, $played);
        }

        return $check->status();
    } catch (InvalidArgumentException $error) {
        fwrite(STDERR, nativeCheckUsage()."\n\n".$error->getMessage()."\n");

        return 2;
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");

        return 1;
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    exit(nativeCheckMain(array_slice($argv, 1)));
}
