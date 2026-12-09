<?php

declare(strict_types=1);

namespace Fury\Port68k;

use Closure;
use Fury\Emu\FrameLimit;
use Fury\Emu\Game;
use Fury\Emu\Mac68k;
use Fury\Emu\MacMemory;
use InvalidArgumentException;
use Throwable;

use function Fury\Emu\parseGameKeys;
use function Fury\Tools\options;

require_once __DIR__.'/boot_reference.php';
require_once __DIR__.'/program.php';
require_once __DIR__.'/replay.php';

/** Run one generated routine from each matching guest entry and compare the return states. */
final class RoutineVerifier
{
    private readonly Game $original;
    private readonly Mac68k $mac;
    private readonly Cpu68k $cpu;
    private readonly ?MacGlue $glue;
    private ?int $returnHook = null;
    private ?int $returnAddress = null;
    private bool $pending = false;
    private bool $inTick = false;
    private int $stack = 0;
    private int $frame = 0;
    private array $traps = [];
    private array $dirty = [];
    private int $calls = 0;
    private int $identical = 0;
    private int $different = 0;
    private int $skipped = 0;
    private int $vblBytes = 0;

    public function __construct(
        string $edition,
        int $level,
        string $sources,
        Closure $keys,
        GeneratedPort $module,
        private readonly int $entry,
        private readonly array $stops,
        private readonly int $show,
        bool $macServices,
        bool $title,
    ) {
        $this->original = new Game($edition, $level, title: $title, sources: $sources);
        $this->original->keysForFrame = $keys;
        $this->original->sound->keepOutput = false;
        $this->mac = $this->original->mac;
        $this->cpu = new Cpu68k(str_repeat("\0", MacMemory::MEMORY));
        $this->cpu->dispatch = $module::dispatch(...);
        $this->glue = $macServices ? new MacGlue($this->cpu, $edition, $level, $sources, title: $title) : null;
        if ($this->glue !== null) {
            $this->glue->game->sound->keepOutput = false;
        } else {
            $this->cpu->onTrap = macTrap(...);
        }
    }

    public function verify(int $frames, string $module, string $address): int
    {
        $this->original->beforeInterrupt = $this->logTrap(...);
        $this->original->observeTick = $this->watchTick(...);
        $this->mac->addAddressHook(Mac68k::HOOK_CODE, $this->recordEntry(...), $this->entry, $this->entry);
        foreach ($this->stops as $stop) {
            $this->mac->addAddressHook(Mac68k::HOOK_CODE, $this->compareReturn(...), $stop, $stop);
        }
        try {
            $this->original->maxFrames = $frames;
            $this->original->prepare();
            $harnessReturn = $this->compareHarnessReturn(...);
            $this->original->runMain(5000 + 20 * $frames, $harnessReturn, $harnessReturn);
        } catch (FrameLimit) {
            // The final frame stops at the game's frame-end hook.
        } catch (Throwable $error) {
            printf("game stopped: %s\n", $error->getMessage());
        } finally {
            $this->mac->close();
        }
        printf("%s %s: %d calls, %d identical, %d different, %d not run to the end; %d bytes written by VBL tasks left out\n",
            $module, $address, $this->calls, $this->identical, $this->different, $this->skipped, $this->vblBytes);

        return $this->different === 0 && $this->identical > 0 ? 0 : 1;
    }

    private function recordEntry(): void
    {
        if ($this->pending) {
            return;
        }
        if ($this->returnHook !== null) {
            $this->mac->removeHook($this->returnHook);
            $this->returnHook = null;
        }
        $cpu = $this->cpu;
        [$cpu->mem, $cpu->d, $cpu->a] = bootSnapshot($this->mac);
        $cpu->fx = $cpu->fn = $cpu->fz = $cpu->fv = $cpu->fc = 0;
        $cpu->ticks = $cpu->stop = $cpu->resume = 0;
        $this->stack = $cpu->a[7];
        $this->frame = $this->original->frames;
        $cpu->keymap = keymapOf(($this->original->keysForFrame)($this->frame));
        if ($this->glue !== null) {
            $this->glue->game->copyMacStateFrom($this->original);
            $this->glue->loose = false;
            $cpu->ticks = $this->original->ticks;
        } else {
            $cpu->blockSizes = $this->mac->blockSizes();
            $cpu->vblTasks = $this->original->vblTasks;
            $cpu->timeTasks = $this->original->timeTasks;
        }
        $this->traps = $this->dirty = [];
        $this->pending = true;
        $this->returnAddress = $this->stops === [] ? $this->mac->readLong($this->stack) : null;
        if ($this->returnAddress !== null && $this->returnAddress !== Mac68k::STOP) {
            $this->returnHook = $this->mac->addAddressHook(Mac68k::HOOK_CODE, $this->compareReturn(...), $this->returnAddress, $this->returnAddress);
        }
    }

    private function compareHarnessReturn(): void
    {
        // Unicorn stops before invoking a code hook at its configured exit address.
        if ($this->returnAddress === Mac68k::STOP || in_array(Mac68k::STOP, $this->stops, true)) {
            $this->compareReturn();
        }
    }

    private function logTrap(int $exception, int $pc): void
    {
        if (!$this->pending || $this->inTick || $exception !== 10) {
            return;
        }
        if ($this->glue !== null) {
            $buf = $this->mac->readLong($this->mac->a5(-0x6ece));
            if (($pc >= MacGlue::Q_UNPACK && $pc < MacGlue::Q_UNPACK_END) || ($pc >= $buf && $pc < $buf + 30000)) {
                return;
            }
        }
        $this->traps[] = [$this->mac->readWord($pc), $this->original->ticks];
    }

    private function watchTick(Closure $tick, bool $advance): void
    {
        if (!$this->pending) {
            $tick($advance);

            return;
        }
        $this->inTick = true;
        try {
            $this->dirty += observeTickWrites($this->mac, static fn () => $tick($advance));
        } finally {
            $this->inTick = false;
        }
    }

    private function compareReturn(): void
    {
        if (!$this->pending || ($this->stops === [] && $this->mac->register(Mac68k::A7) !== $this->stack + 4)) {
            return;
        }
        $this->pending = false;
        ++$this->calls;
        $cpu = $this->cpu;
        $cpu->trapLog = $this->traps;
        try {
            ($cpu->dispatch)($cpu, $this->entry);
        } catch (Throwable $error) {
            ++$this->skipped;
            printf("  frame %d: port stopped: %s\n", $this->frame, $error->getMessage());

            return;
        }

        [$memory, $data, $addresses] = bootSnapshot($this->mac);
        $registers = [];
        foreach (['d' => [$cpu->d, $data], 'a' => [$cpu->a, $addresses]] as $bank => [$values, $expected]) {
            foreach ($values as $register => $value) {
                if ($value !== $expected[$register]) {
                    $registers[] = sprintf('%s%d 0x%x/0x%x', $bank, $register, $value, $expected[$register]);
                }
            }
        }
        $decoder = $this->glue === null ? 0 : $cpu->r32(MacMemory::WORLD - 0x6ece);
        $count = 0;
        $examples = [];
        foreach (bootMemoryDifferences($cpu->mem, $memory) as $location) {
            if (isset($this->dirty[$location]) || ($location >= 0x16a && $location < 0x16e)
                || ($decoder !== 0 && $location >= $decoder && $location < $decoder + 30000)
                || ($this->glue !== null && $location >= MacMemory::STACK - 0x20000 && $location < $this->stack)) {
                continue;
            }
            if (++$count <= $this->show) {
                $examples[] = sprintf('0x%x %02x/%02x', $location, ord($cpu->mem[$location]), ord($memory[$location]));
            }
        }
        $this->vblBytes += count($this->dirty);
        if ($count === 0 && $registers === []) {
            ++$this->identical;
        } elseif (++$this->different <= 5) {
            printf("  frame %d: MISMATCH registers [%s]; %d bytes: %s\n",
                $this->frame, implode(', ', $registers), $count, implode(', ', $examples));
        }
    }
}

function verifyMain(array $arguments): int
{
    $usage = <<<'USAGE'
Usage: php tools/port68k/verify.php EDITION LEVEL MODULE SEG:OFFSET
           [--frames N] [--keys SCRIPT] [--until SEG:OFFSET,...]
           [--mac] [--title] [--show N] [--path DIR] [--sources DIR]

Compare one generated 68040 routine at each invocation in the original game.
USAGE;
    try {
        if (array_intersect(['--help', '-h'], $arguments) !== []) {
            echo $usage."\n";

            return 0;
        }
        if (count($arguments) < 4) {
            throw new InvalidArgumentException('EDITION, LEVEL, MODULE and SEG:OFFSET are required.');
        }
        [$edition, $level, $module, $address] = array_slice($arguments, 0, 4);
        $options = options(array_slice($arguments, 4), ['mac', 'title'], ['frames', 'keys', 'until', 'show', 'path', 'sources']);
        $level = replayInteger($level, 'LEVEL');
        $frames = replayInteger($options['frames'] ?? '60', '--frames');
        $show = replayInteger($options['show'] ?? '8', '--show');
        if ($frames < 1 || $show < 0) {
            throw new InvalidArgumentException('Use a positive frame count and a non-negative report count.');
        }
        $entry = parseAddress($address);
        $stops = isset($options['until']) ? array_map(parseAddress(...), explode(',', $options['until'])) : [];
        $path = isset($options['path']) ? rtrim($options['path'], '/').'/'.$module : $module;
        if (isset($options['path']) && !str_ends_with($path, '.php')) {
            $path .= '.php';
        }
        $generated = loadGeneratedPort($path);
        if (!$generated::hasRoutine($entry)) {
            throw new InvalidArgumentException("The generated module does not contain $address.");
        }
        $verifier = new RoutineVerifier($edition, $level, $options['sources'] ?? dirname(__DIR__, 2).'/sources',
            parseGameKeys($options['keys'] ?? ''), $generated, $entry, $stops, $show, isset($options['mac']), isset($options['title']));

        return $verifier->verify($frames, $module, $address);
    } catch (InvalidArgumentException $error) {
        fwrite(STDERR, $usage."\n\n".$error->getMessage()."\n");

        return 2;
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");

        return 1;
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    exit(verifyMain(array_slice($argv, 1)));
}
