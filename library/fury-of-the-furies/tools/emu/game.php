<?php

declare(strict_types=1);

namespace Fury\Emu;

use Closure;
use InvalidArgumentException;
use RuntimeException;

use function Fury\Mac\macRoman;

require_once __DIR__.'/sound_manager.php';
require_once __DIR__.'/toolbox.php';
require_once dirname(__DIR__).'/mac/hfs.php';

final class FrameLimit extends RuntimeException
{
}

/** Run original game code in the 68040 harness with Macintosh services supplied by trap handlers. */
final class Game
{
    public const MAIN_CALLS_STARTUP = 0x132148;
    private const SLICE_BLOCKS = 34000;
    private const VBL_RETURN = 0xffe000;
    private const IDLE_PC = 0x1271fc;

    public readonly MacMemory $mac;
    public readonly SoundManager $sound;
    public readonly Toolbox $toolbox;
    public readonly string $extracted;

    public int $frames = 0;
    public int $maxFrames = 0;
    public int $ticks = 0;
    public int $pendingVbl = 0;
    public int $budgetTicks = 0;
    public int $progress = 0;
    public int $screen = 0;
    public bool $idleTime = false;
    public bool $afterGame = false;
    public bool $flushPending = false;
    public Closure $keysForFrame;
    public ?Closure $beforeInterrupt = null;
    public ?Closure $onMainBlock = null;
    public ?Closure $observeTick = null;
    public array $trace = [];
    public array $vblTasks = [];
    public array $timeTasks = [];
    public array $colours;

    private array $records = [];
    private array $functionStarts = [];
    private array $trapNames = [];
    private array $byWord = [];
    private readonly array $routines;
    private readonly array $traps;
    private ?int $dummyHandle = null;
    private ?int $blockHook = null;
    private ?int $idleHook = null;
    private ?int $pendingCmp2 = null;
    private int $blocksLeft = 0;
    private bool $slicing = false;
    private bool $atIdle = false;
    private bool $skipIdle = false;
    private bool $vblStop = false;
    private bool $untilHit = false;

    /** @param array<string, callable(self, int): void> $traps */
    public function __construct(
        string $edition,
        public readonly int $level,
        bool $title = false,
        ?string $sources = null,
        array $traps = [],
        ?MacMemory $machine = null,
    ) {
        $root = dirname(__DIR__, 2);
        $sources ??= "$root/sources";
        $this->extracted = "$sources/extracted/$edition";
        $this->mac = $machine ?? new Mac68k($this->extracted);
        $this->mac->loadJumpTable($this->extracted);
        $this->sound = new SoundManager($this->mac);
        $this->toolbox = new Toolbox($this);
        $this->keysForFrame = static fn (int $frame): string => '';
        $this->colours = array_fill(0, 256, [0, 0, 0]);

        foreach (self::readJson($this->extracted.'/datafork_resources.json') as $record) {
            $this->records[$record['type']][$record['id']] = $record['payload'];
        }
        $functions = "$sources/CODE/$edition/functions.json";
        if (is_file($functions)) {
            foreach (self::readJson($functions) as $name => $record) {
                $this->functionStarts[$record['segment']][hexdec($record['entry'])] = $name;
            }
            foreach ($this->functionStarts as &$entries) {
                ksort($entries, SORT_NUMERIC);
            }
            unset($entries);
        }
        $names = self::readJson("$root/tools/ghidra/mac_traps.json")['traps'];
        $spec = self::readJson(__DIR__.'/trap-spec.json');
        $aliases = $spec['aliases'];
        $this->traps = $traps + $this->simpleTraps($spec['traps']) + $this->toolbox->handlers();
        foreach ($names as $hex => $alternatives) {
            $word = hexdec($hex);
            $this->trapNames[$word] = $alternatives[0];
            foreach ($alternatives as $name) {
                $handler = $this->traps[$name] ?? $this->traps[$aliases[$name] ?? ''] ?? null;
                if ($handler !== null) {
                    $this->byWord[$word] = $handler;
                    break;
                }
            }
        }
        $this->routines = $this->routineHandlers($title);
        if ($this->mac instanceof Mac68k) {
            $this->mac->addInterruptHook($this->interrupt(...));
            foreach ($this->routines as $address => $handler) {
                $this->mac->addAddressHook(Mac68k::HOOK_CODE, $handler, $address, $address);
            }
        }
    }

    private static function readJson(string $path): array
    {
        return json_decode(resourceBytes($path), true, flags: JSON_THROW_ON_ERROR);
    }

    /** Rebind the original's Macintosh state to a different memory backend. */
    public function copyMacStateFrom(self $original): void
    {
        $this->mac->copyHeapFrom($original->mac);
        $this->sound->copyPlaybackFrom($original->sound);
        $this->toolbox->copyStateFrom($original->toolbox);
        foreach (['frames', 'ticks', 'pendingVbl', 'screen', 'progress', 'vblTasks', 'timeTasks', 'colours',
            'dummyHandle', 'flushPending', 'keysForFrame'] as $property) {
            $this->$property = $original->$property;
        }
    }

    /** Reuse the trap declarations shared with the Godot runtime. */
    private function simpleTraps(array $spec): array
    {
        $handlers = [];
        foreach ($spec as $name => $declaration) {
            if ($declaration === null) {
                $handlers[$name] = static fn (Game $game) => $game->mac->setRegister(Mac68k::D0, 0);
                continue;
            }
            [$widths, $resultSize, $result] = $declaration;
            $handlers[$name] = static function (Game $game) use ($widths, $resultSize, $result): void {
                $game->mac->pascalArguments($widths);
                if ($resultSize === 0) {
                    return;
                }
                $value = match ($result) {
                    'dummy_handle' => $game->dummyHandle ??= $game->mac->newHandle(256),
                    'new_rgn' => $game->newRegion(),
                    default => $result,
                };
                $game->setResult($resultSize, $value);
            };
        }

        return $handlers;
    }

    private function newRegion(): int
    {
        $handle = $this->mac->newHandle(10);
        $this->mac->writeWord($this->mac->readLong($handle), 10);

        return $handle;
    }

    private function routineHandlers(bool $title): array
    {
        $return = $this->rts(...);
        $handlers = [
            0x19047a => $this->loadDataResource(...),
            0x1907d2 => $return, 0x1907ec => $return,
            0x12616e => $this->newOffscreen(...),
            0x1a4eca => $return, 0x1a130a => $return, 0x1a1f22 => $return,
            0x160eba => $return, 0x132a14 => $return,
            0x161014 => $return, 0x16101e => $return,
            0x19065a => function (): void {
                $this->mac->setRegister(Mac68k::D0, 0);
                $this->rts();
            },
            0x130df2 => $this->frameEnd(...),
        ];
        if (!$title) {
            $handlers[0x1a5b9a] = $return;
        }
        return $handlers;
    }

    public function routineHandler(int $address): ?Closure
    {
        return $this->routines[$address] ?? null;
    }

    public function r16(int $address): int
    {
        $value = $this->mac->readWord($address);

        return ($value ^ 0x8000) - 0x8000;
    }

    public function setResult(int $size, int $value): void
    {
        $sp = $this->mac->register(Mac68k::A7);
        match ($size) {
            1 => $this->mac->writeByte($sp, $value),
            2 => $this->mac->writeWord($sp, $value),
            4 => $this->mac->writeLong($sp, $value),
        };
    }

    public function rts(): void
    {
        $sp = $this->mac->register(Mac68k::A7);
        $this->mac->setRegister(Mac68k::PC, $this->mac->readLong($sp));
        $this->mac->setRegister(Mac68k::A7, $sp + 4);
    }

    private function loadDataResource(): void
    {
        $m = $this->mac;
        $sp = $m->register(Mac68k::A7);
        $type = macRoman($m->read($sp + 4, 4));
        $id = $this->r16($sp + 8);
        $m->writeWord($m->a5(-0x6d6e), 0);
        $path = $this->records[$type][$id] ?? null;
        if ($path === null) {
            $m->writeWord($m->a5(-0x6d6e), 5);
            $m->setRegister(Mac68k::D0, 0);
            $this->rts();

            return;
        }
        $data = resourceBytes($this->extracted."/$path");
        $m->writeLong($m->a5(-0x6d6c), strlen($data));
        $handle = $m->readLong($m->a5(-0x6c80));
        $pointer = $m->readLong($m->a5(-0x6c7c));
        if ($handle !== 0) {
            $m->write($m->readLong($handle), $data);
            $result = $handle;
        } elseif ($pointer !== 0) {
            $m->write($pointer, $data);
            $result = $pointer;
        } else {
            $result = $m->newHandle(strlen($data));
            $m->write($m->readLong($result), $data);
        }
        $m->writeLong($m->a5(-0x6c86), $result);
        $m->setRegister(Mac68k::D0, $result);
        $this->rts();
    }

    private function newOffscreen(): void
    {
        $m = $this->mac;
        $rect = $m->readLong($m->register(Mac68k::A7) + 4);
        $height = $this->r16($rect + 4) - $this->r16($rect);
        $width = $this->r16($rect + 6) - $this->r16($rect + 2);
        $rowBytes = intdiv($width * 8 + 15, 16) * 2;
        $port = $m->newPointer(0x6c);
        $pixmap = $m->newHandle(50);
        $pm = $m->readLong($pixmap);
        $base = $m->newPointer($rowBytes * $height + 0x400);
        $m->writeLong($pm, $base);
        $m->writeWord($pm + 4, $rowBytes | 0x8000);
        $m->write($pm + 6, pack('nnnn', 0, 0, $height, $width));
        $m->writeWord($pm + 0x20, 8);
        $m->writeLong($port + 2, $pixmap);
        $rgn = $m->newHandle(10);
        $rgnPointer = $m->readLong($rgn);
        $m->writeWord($rgnPointer, 10);
        $m->writeWord($rgnPointer + 6, $height);
        $m->writeWord($rgnPointer + 8, $width);
        $m->writeLong($port + 0x18, $rgn);
        $m->writeWord($port + 0x14, $height);
        $m->writeWord($port + 0x16, $width);
        $m->setRegister(Mac68k::D0, $port);
        $this->rts();
    }

    private function frameEnd(): void
    {
        $m = $this->mac;
        $this->trace[] = [
            'frame' => $this->frames,
            'x' => $m->readWord($m->a5(-0x51bc)),
            'y' => $m->readWord($m->a5(-0x51ba)),
            'vx' => $this->r16($m->a5(-0x542a)),
            'vy' => $this->r16($m->a5(-0x5428)),
            'form' => $this->r16($m->a5(-0x585a)),
            'strip' => $m->readLong($m->a5(-0x399a)),
            'anim_frame' => $this->r16($m->a5(-0x3990)),
            'keys' => ($this->keysForFrame)($this->frames),
        ];
        if (++$this->frames >= $this->maxFrames) {
            throw new FrameLimit();
        }
    }

    private function interrupt(Mac68k $mac, int $interrupt): void
    {
        $pc = $mac->register(Mac68k::PC);
        if ($this->beforeInterrupt !== null) {
            ($this->beforeInterrupt)($interrupt, $pc);
        }
        if ($interrupt === 4 && $this->compareBounds($pc)) {
            return;
        }
        if ($interrupt !== 10) {
            throw new RuntimeException(sprintf('exception %d at 0x%x', $interrupt, $pc));
        }
        $word = $mac->readWord($pc);
        [$name, $handler] = $this->trapHandler($word);
        if ($handler === null) {
            throw new RuntimeException(sprintf('unemulated trap %s ($%04X) at 0x%x', $name, $word, $pc));
        }
        $handler($this, $word);
        if ($mac->register(Mac68k::PC) === $pc) {
            $mac->setRegister(Mac68k::PC, $pc + 2);
        }
    }

    /** Toolbox words are whole selectors. Only OS trap words can carry the flag bits. */
    public function trapHandler(int $word): array
    {
        $fallback = sprintf('_Trap_%04X', $word);
        if (($word & 0x0800) !== 0) {
            $name = $this->trapNames[$word] ?? $fallback;

            return [$name, $this->byWord[$word] ?? $this->traps[$name] ?? null];
        }
        $plain = $word & 0xf8ff;
        $name = $this->trapNames[$word] ?? $this->trapNames[$plain] ?? $fallback;

        return [$name, $this->byWord[$word] ?? $this->byWord[$plain] ?? $this->byWord[$word & 0xfbff] ?? $this->traps[$name] ?? null];
    }

    /** Unicorn does not implement the CMP2 forms used by this game. */
    private function compareBounds(int $pc): bool
    {
        $m = $this->mac;
        $op = $m->readWord($pc);
        $extension = $m->readWord($pc + 2);
        $size = [1, 2, 4][($op >> 9) & 3] ?? 0;
        $mode = ($op >> 3) & 7;
        if (($op & 0xf9c0) !== 0x00c0 || ($extension & 0x7ff) !== 0 || $size === 0 || !in_array($mode, [2, 5], true)) {
            return false;
        }
        $base = $m->register(Mac68k::A0 + ($op & 7));
        $address = $mode === 2 ? $base : ($base + $this->r16($pc + 4)) & 0xffffffff;
        $isAddressRegister = ($extension & 0x8000) !== 0;
        $register = ($isAddressRegister ? Mac68k::A0 : Mac68k::D0) + (($extension >> 12) & 7);
        $value = self::extend($m->register($register), $isAddressRegister ? 4 : $size);
        $read = match ($size) {
            1 => $m->readByte(...),
            2 => $m->readWord(...),
            4 => $m->readLong(...),
        };
        $lower = self::extend($read($address), $size);
        $upper = self::extend($read($address + $size), $size);
        $outside = $upper < $lower ? $value > $upper && $value < $lower : $value > $upper || $value < $lower;
        if ($outside && ($extension & 0x0800) !== 0) {
            throw new RuntimeException(sprintf('CHK2 out of range at 0x%x', $pc));
        }
        if (!$this->slicing) {
            throw new RuntimeException(sprintf('CMP2 at 0x%x outside a time slice: not emulated there', $pc));
        }
        $this->pendingCmp2 = (($value === $lower || $value === $upper) ? 4 : 0) | ($outside ? 1 : 0);
        $m->setRegister(Mac68k::PC, $pc + ($mode === 2 ? 4 : 6));
        $m->stop();

        return true;
    }

    private static function extend(int $value, int $size): int
    {
        $bits = 8 * $size;
        $sign = 1 << ($bits - 1);

        return ((($value & ((1 << $bits) - 1)) ^ $sign) - $sign) & 0xffffffff;
    }

    public function prepare(): void
    {
        $m = $this->mac;
        $m->writeLong($m->a5(-0x6ece), $m->newPointer(30000));
        $m->writeLong(0x904, Mac68k::WORLD);
        $m->writeLong(0x908, Mac68k::STACK);
        $m->writeWord(0x28e, 0x3fff);
        $m->writeLong(0x2ae, 0xe80000);
        $m->writeLong(0x16a, 0);
        $this->screen = $m->newPointer(640 * 480);
        foreach ([-0x10a => $this->screen, -0x112 => 640, -0x116 => 640, -0x10e => 480] as $offset => $value) {
            $m->writeLong($m->a5($offset), $value);
        }
        $m->writeWord($m->a5(-0x544a), $this->level);
        $m->writeWord($m->a5(-0x51aa), 8);
    }

    public function enterLevel(): void
    {
        $m = $this->mac;
        $m->writeWord($m->a5(-0x544a), $this->level);
        if ($this->level >= 100 && $this->level < 300) {
            $m->writeByte($m->a5(-0x519f), 0);
        }
    }

    public function runMain(int $maxTicks, ?callable $onStartup = null, ?callable $onEnd = null, bool $newGame = false): void
    {
        $this->runCall(3, 0x20ee, 3000, self::MAIN_CALLS_STARTUP);
        $this->runCall(3, 0x11d8, 3000, stack: 'push');
        if ($onStartup !== null) {
            $onStartup();
        }
        if ($newGame) {
            $this->runCall(3, 0x214c, $maxTicks, stack: 'jump');

            return;
        }
        $this->enterLevel();
        $this->runCall(3, 0x141a, $maxTicks, stack: 'push');
        if ($onEnd !== null) {
            $onEnd();
        }
        if ($this->afterGame) {
            $this->runCall(3, 0x214c, $maxTicks, stack: 'jump');
        }
    }

    public function runLevel(int $frames): array
    {
        $this->maxFrames = $frames;
        $this->prepare();
        try {
            $this->runMain(5000 + 20 * $frames);
        } catch (FrameLimit) {
            // The final frame is counted before its end hook stops Unicorn.
        }

        return $this->trace;
    }

    /** @return array{string, array} Compressed frame-entry image and the original's trace. */
    public function captureFrameReplay(int $frames, int $firstFrame, string $keys): array
    {
        $this->keysForFrame = parseGameKeys($keys);
        $memory = null;
        $snapshot = [];
        $screens = [];
        $m = $this->mac;
        $loop = $m->addAddressHook(Mac68k::HOOK_CODE, function (Mac68k $m) use ($firstFrame, &$snapshot, &$memory): void {
            if ($memory !== null || $this->frames < $firstFrame) {
                return;
            }
            $sr = $m->register(Mac68k::SR);
            $memory = $m->read(0, Mac68k::MEMORY);
            $snapshot = [
                'about' => "the original's state when frame {$this->frames} begins (tools/port68k/replay.php)",
                'level' => $this->level,
                'frame' => $this->frames,
                'd' => array_map($m->register(...), range(Mac68k::D0, Mac68k::D0 + 7)),
                'a' => array_map($m->register(...), range(Mac68k::A0, Mac68k::A7)),
                'flags' => ['x' => ($sr >> 4) & 1, 'n' => ($sr >> 3) & 1, 'z' => ($sr >> 2) & 1,
                    'v' => ($sr >> 1) & 1, 'c' => $sr & 1],
                'ticks' => $this->ticks,
                'vbl_tasks' => $this->vblTasks,
                'time_tasks' => $this->timeTasks,
                'block_sizes' => $m->blockSizes(),
                'colours' => $this->colours,
            ];
        }, 0x130812, 0x130812);
        $end = $m->addAddressHook(Mac68k::HOOK_CODE, static function (Mac68k $m) use (&$screens): void {
            $screen = $m->readLong($m->a5(-0x10a));
            $width = $m->readLong($m->a5(-0x112));
            $height = $m->readLong($m->a5(-0x10e));
            $screens[] = md5($m->read($screen, $width * $height));
        }, 0x130df2, 0x130df2);
        try {
            $trace = $this->runLevel($frames);
        } finally {
            $m->removeHook($loop);
            $m->removeHook($end);
        }
        if ($memory === null) {
            throw new RuntimeException("the original did not reach frame $firstFrame");
        }

        $reference = [];
        for ($i = $snapshot['frame']; $i < count($trace); ++$i) {
            $entry = $trace[$i];
            $row = [];
            foreach (['x', 'y', 'vx', 'vy', 'form'] as $field) {
                $value = $entry[$field];
                $row[$field] = $field === 'form' ? $value : (($value & 0xffff) ^ 0x8000) - 0x8000;
            }
            if (isset($screens[$i])) {
                $row['screen'] = $screens[$i];
            }
            $reference[] = $row;
        }
        $compressed = gzcompress($memory, 6);
        if ($compressed === false) {
            throw new RuntimeException('Cannot compress the captured replay memory.');
        }

        return [$compressed, $snapshot + ['keys' => $keys, 'trace' => $reference, 'original_frames' => count($trace)]];
    }

    public function traceRoutineEntries(int $frames, bool $startup): array
    {
        $starts = [];
        foreach ($this->functionStarts as $segment => $entries) {
            $base = Mac68k::segment($segment);
            foreach ($entries as $offset => $_) {
                $starts[$base + $offset] = true;
            }
        }
        $hits = [];
        $enteredLoop = false;
        $hook = $this->mac->addAddressHook(Mac68k::HOOK_BLOCK, function (Mac68k $m, int $address) use ($startup, $starts, &$hits, &$enteredLoop): void {
            if ($address === 0x130812) {
                $enteredLoop = true;
            }
            if (($startup ? !$enteredLoop : $this->frames >= 1) && isset($starts[$address])) {
                $hits[$address] = true;
            }
        }, 0x100000, 0x200000);
        try {
            $this->runLevel($frames);
        } finally {
            $this->mac->removeHook($hook);
        }

        $addresses = array_keys($hits);
        sort($addresses, SORT_NUMERIC);

        return $addresses;
    }

    public function passTicks(int $ticks): int
    {
        $this->ticks += $ticks;
        $this->mac->writeLong(0x16a, $this->ticks);
        $this->pendingVbl += $ticks;
        if ($this->idleTime && $this->slicing && $ticks !== 0) {
            $this->vblStop = true;
            $this->mac->stop();
        }

        return $this->ticks;
    }

    public function runCall(int $segment, int $entry, int $maxTicks, ?int $until = null, string $stack = 'new'): void
    {
        $m = $this->mac;
        $sp = match ($stack) {
            'new' => Mac68k::STACK - 4,
            'push' => $m->register(Mac68k::A7) - 4,
            'jump' => $m->register(Mac68k::A7),
            default => throw new InvalidArgumentException("Invalid guest stack mode: $stack."),
        };
        if ($stack !== 'jump') {
            $m->writeLong($sp, Mac68k::STOP);
        }
        $m->setRegister(Mac68k::A7, $sp);
        $m->setRegister(Mac68k::A5, Mac68k::WORLD);
        $this->untilHit = false;
        $hook = $until === null ? null : $m->addAddressHook(Mac68k::HOOK_CODE, function (Mac68k $hooked): void {
            if ($this->slicing) {
                $this->untilHit = true;
                $hooked->stop();
            }
        }, $until, $until);
        try {
            $this->runSlices(Mac68k::segment($segment) + $entry, $segment, $entry, $maxTicks);
        } finally {
            if ($hook !== null) {
                $m->removeHook($hook);
            }
        }
    }

    private function runSlices(int $pc, int $segment, int $entry, int $maxTicks): void
    {
        $m = $this->mac;
        $this->blockHook ??= $m->addAddressHook(Mac68k::HOOK_BLOCK, function (Mac68k $hooked, int $address): void {
            if ($this->slicing) {
                if (--$this->blocksLeft < 0) {
                    $hooked->stop();
                }
                if ($this->onMainBlock !== null) {
                    ($this->onMainBlock)($address);
                }
            }
        });
        if ($this->idleTime && $this->idleHook === null) {
            $this->idleHook = $m->addAddressHook(Mac68k::HOOK_CODE, function (Mac68k $hooked): void {
                if ($this->slicing) {
                    if ($this->skipIdle) {
                        $this->skipIdle = false;

                        return;
                    }
                    $this->atIdle = true;
                    $hooked->stop();
                }
            }, self::IDLE_PC, self::IDLE_PC);
        }

        for ($i = 0; $i < $maxTicks; ++$i) {
            if ($this->progress > 0 && $i > 0 && $i % $this->progress === 0) {
                printf("  [%d:0x%x] tick %d: pc %s, frames %d\n", $segment, $entry, $i, $this->where($pc), $this->frames);
            }
            $this->blocksLeft = self::SLICE_BLOCKS * ($this->idleTime ? 1000 : 1);
            while (true) {
                $this->slicing = true;
                try {
                    $m->run($pc);
                } finally {
                    $this->slicing = false;
                }
                $pc = $m->register(Mac68k::PC);
                if ($this->untilHit) {
                    return;
                }
                if ($this->vblStop) {
                    $this->vblStop = false;
                    $this->drainPendingVbl();
                    continue;
                }
                if ($this->pendingCmp2 === null) {
                    break;
                }
                $m->writeConditionCodes(($m->readConditionCodes() & ~0x05) | $this->pendingCmp2);
                $this->pendingCmp2 = null;
            }
            if ($pc === Mac68k::STOP) {
                return;
            }
            if ($this->idleTime) {
                if ($this->atIdle) {
                    $this->atIdle = false;
                    if ($pc !== self::IDLE_PC) {
                        throw new RuntimeException(sprintf("stopped for the vertical blank at 0x%x, not 0x%x", $pc, self::IDLE_PC));
                    }
                    $this->skipIdle = true;
                } elseif (!$this->flushPending) {
                    ++$this->budgetTicks;
                }
            }
            if ($this->flushPending) {
                $this->flushPending = false;
                $m->invalidateCode($m->readLong($m->a5(-0x6ece)), 30000);
                continue;
            }
            $this->tick();
            $this->drainPendingVbl();
        }

        throw new RuntimeException(sprintf("no return after %d ticks (pc 0x%x)", $maxTicks, $pc));
    }

    private function drainPendingVbl(): void
    {
        while ($this->pendingVbl > 0) {
            --$this->pendingVbl;
            $this->tick(false);
        }
    }

    public function where(int $pc): string
    {
        if ($pc < 0x100000 || $pc >= 0x200000) {
            return sprintf('0x%x', $pc);
        }
        $segment = intdiv($pc - 0x100000, 0x10000);
        $offset = $pc & 0xffff;
        $entry = null;
        $name = '';
        foreach ($this->functionStarts[$segment] ?? [] as $address => $symbol) {
            if ($address > $offset) {
                break;
            }
            $entry = $address;
            $name = $symbol;
        }

        return $entry === null ? sprintf('%d:0x%x', $segment, $offset) : sprintf('%s+0x%x', $name, $offset - $entry);
    }

    public function tick(bool $advance = true): void
    {
        if ($this->observeTick !== null) {
            ($this->observeTick)($this->applyTick(...), $advance);

            return;
        }
        $this->applyTick($advance);
    }

    private function applyTick(bool $advance): void
    {
        $m = $this->mac;
        if ($advance) {
            $m->writeLong(0x16a, ++$this->ticks);
        }
        foreach ($this->vblTasks as $task) {
            $count = $this->r16($task + 10);
            if ($count <= 0) {
                continue;
            }
            $m->writeWord($task + 10, $count - 1);
            if ($count === 1) {
                $this->runInterrupt($m->readLong($task + 6), [], $task, 2_000_000);
            }
        }
        $this->sound->tick($this->interruptCall(...));
    }

    public function interruptCall(int $address, array $arguments): void
    {
        $this->runInterrupt($address, $arguments, null, 20_000_000);
    }

    /** Push Pascal callback arguments and preserve the interrupted program's registers and CCR. */
    private function runInterrupt(int $address, array $arguments, ?int $task, int $budget): void
    {
        $m = $this->mac;
        $registers = [];
        foreach ([...range(Mac68k::A0, Mac68k::A7), ...range(Mac68k::D0, Mac68k::D0 + 7), Mac68k::PC] as $id) {
            $registers[$id] = $m->register($id);
        }
        $ccr = $m->readConditionCodes();
        $sp = $registers[Mac68k::A7] - 0x40;
        foreach ($arguments as $value) {
            $sp -= 4;
            $m->writeLong($sp, $value);
        }
        $sp -= 4;
        $m->writeLong($sp, self::VBL_RETURN);
        $m->setRegister(Mac68k::A7, $sp);
        if ($task !== null) {
            $m->setRegister(Mac68k::A0, $task);
        }
        try {
            $m->run($address, self::VBL_RETURN, $budget);
        } finally {
            $m->writeConditionCodes($ccr);
            foreach ($registers as $id => $value) {
                $m->setRegister($id, $value);
            }
        }
    }
}

/** Return the keys held on each frame of the original engine's comma-separated script. */
function parseGameKeys(string $script): Closure
{
    $steps = [];
    foreach (explode(',', $script) as $part) {
        if ($part === '') {
            continue;
        }
        [$keys, $count] = array_pad(explode('*', $part, 2), 2, '');
        if ($count !== '' && !preg_match('/^[+-]?\d+$/D', $count)) {
            throw new InvalidArgumentException('The key duration must be an integer.');
        }
        $steps[] = [$keys === '-' ? '' : str_replace('+', '', $keys), $count === '' ? 1 : (int) $count];
    }

    return static function (int $frame) use ($steps): string {
        foreach ($steps as [$keys, $duration]) {
            if ($frame < $duration) {
                return $keys;
            }
            $frame -= $duration;
        }

        return '';
    };
}

function gameUsage(): string
{
    return <<<'USAGE'
Usage: php tools/emu/game.php EDITION LEVEL [--frames N] [--keys SCRIPT]
           [--sources DIR] [--out FILE] [--progress N] [--title] [--after-game]
           [--routine-hits [--startup]]
USAGE;
}

function gameArguments(array $arguments): array
{
    $positionals = [];
    $options = ['frames' => '60', 'keys' => '', 'progress' => '0'];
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
            if ($parseOptions && str_starts_with($argument, '-') && !preg_match('/^-\d+$/D', $argument)) {
                throw new InvalidArgumentException("Unrecognized option: $argument");
            }
            $positionals[] = $argument;
            continue;
        }
        [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, null);
        if (in_array($name, ['routine-hits', 'startup', 'title', 'after-game'], true) && $value === null) {
            $options[$name] = true;
            continue;
        }
        if (!in_array($name, ['frames', 'keys', 'progress', 'out', 'sources'], true)) {
            throw new InvalidArgumentException("Unrecognized option: $argument");
        }
        $value ??= array_shift($arguments);
        if ($value === null || str_starts_with($value, '--') || ($value === '' && $name !== 'keys')) {
            throw new InvalidArgumentException("--$name requires a value.");
        }
        $options[$name] = $value;
    }

    return [$positionals, $options];
}

function gameMain(array $arguments): int
{
    try {
        [$positionals, $options] = gameArguments($arguments);
        if (isset($options['help'])) {
            echo gameUsage()."\n";

            return 0;
        }
        if (count($positionals) !== 2 || !preg_match('/^[+-]?\d+$/D', $positionals[1])
            || !preg_match('/^[+-]?\d+$/D', $options['frames']) || !preg_match('/^[+-]?\d+$/D', $options['progress'])) {
            throw new InvalidArgumentException('Expected an edition, level, and integer options --frames and --progress.');
        }
        if (isset($options['startup']) && !isset($options['routine-hits'])) {
            throw new InvalidArgumentException('--startup requires --routine-hits.');
        }
        [$edition, $level] = $positionals;
        $frames = (int) $options['frames'];
        $game = new Game($edition, (int) $level, isset($options['title']), $options['sources'] ?? null);
        $game->keysForFrame = parseGameKeys($options['keys']);
        $game->afterGame = isset($options['after-game']);
        if (isset($options['routine-hits'])) {
            $addresses = $game->traceRoutineEntries($frames, isset($options['startup']));
            echo json_encode(['frames' => $game->frames, 'addresses' => $addresses], JSON_THROW_ON_ERROR)."\n";

            return 0;
        }
        $game->progress = (int) $options['progress'];
        try {
            $trace = $game->runLevel($frames);
        } catch (RuntimeException $error) {
            $m = $game->mac;
            $pc = $m->register(Mac68k::PC);
            printf("stopped after %d frames at 0x%x (%s), tick %d: %s\n", $game->frames, $pc, $game->where($pc), $game->ticks,
                $error->getMessage());
            foreach (['d' => Mac68k::D0, 'a' => Mac68k::A0] as $family => $start) {
                $values = [];
                for ($i = 0; $i < 8; ++$i) {
                    $values[] = sprintf('%s%d=%08x', $family, $i, $m->register($start + $i));
                }
                echo '  '.implode(' ', $values)."\n";
            }
            $trace = $game->trace;
        }
        if ($game->toolbox->gestaltAsked !== []) {
            $names = array_keys($game->toolbox->gestaltAsked);
            sort($names, SORT_STRING);
            echo 'Gestalt selectors asked: '.json_encode($names, JSON_THROW_ON_ERROR)."\n";
        }
        $count = count($trace);
        $output = $options['out'] ?? $game->extracted.'/traces/level'.$game->level.'.json';
        \Fury\Tools\makeDirectory(dirname($output));
        \Fury\Mac\writeFile($output, json_encode($trace, JSON_THROW_ON_ERROR)."\n");
        echo "$count frames -> $output\n";
        for ($i = 0, $step = max(1, intdiv($count, 10)); $i < $count; $i += $step) {
            $frame = $trace[$i];
            printf("  frame %d: keys %s pos (%.2f, %.2f) v (%d, %d) form %d strip 0x%x frame %d\n",
                $frame['frame'], $frame['keys'] === '' ? '-' : $frame['keys'], $frame['x'] / 32, $frame['y'] / 32,
                $frame['vx'], $frame['vy'], $frame['form'], $frame['strip'], $frame['anim_frame']);
        }

        return 0;
    } catch (InvalidArgumentException $error) {
        fwrite(STDERR, gameUsage()."\n\n".$error->getMessage()."\n");

        return 2;
    } catch (\Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");

        return 1;
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    require_once dirname(__DIR__).'/cli.php';
    exit(gameMain(array_slice($argv, 1)));
}
