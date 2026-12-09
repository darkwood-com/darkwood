<?php

declare(strict_types=1);

namespace Fury\Port68k;

use Fury\Emu\Game;
use Fury\Emu\MacMemory;
use Fury\Formats\QTables;
use OutOfBoundsException;
use RuntimeException;

use function Fury\Formats\unpackQ;

use const Fury\Formats\Q_SLACK;

require_once __DIR__.'/runtime.php';
require_once dirname(__DIR__).'/emu/game.php';
require_once dirname(__DIR__).'/mac/a5world.php';

/** The same Toolbox and heap can serve the generated CPU in place of Unicorn. */
final class PortMemory extends MacMemory
{
    private int $pc = 0;

    public function __construct(private readonly Cpu68k $cpu, string $extracted)
    {
        $this->loadSegments($extracted);
        $this->loadWorld($extracted);
    }

    private function checkRange(int $address, int $length): void
    {
        if ($address < 0 || $length < 0 || $address > strlen($this->cpu->mem) - $length) {
            throw new OutOfBoundsException('Memory outside the generated port address space.');
        }
    }

    public function read(int $address, int $length): string
    {
        $this->checkRange($address, $length);

        return substr($this->cpu->mem, $address, $length);
    }

    public function write(int $address, string $data): void
    {
        $length = strlen($data);
        $this->checkRange($address, $length);
        if ($length >= 4096) {
            $this->cpu->mem = substr_replace($this->cpu->mem, $data, $address, $length);

            return;
        }
        for ($i = 0; $i < $length; ++$i) {
            $this->cpu->mem[$address + $i] = $data[$i];
        }
    }

    public function register(int $id): int
    {
        $c = $this->cpu;

        return match (true) {
            $id >= self::A0 && $id <= self::A7 => $c->a[$id - self::A0],
            $id >= self::D0 && $id < self::D0 + 8 => $c->d[$id - self::D0],
            $id === self::PC => $this->pc,
            $id === self::SR => 0x2700 | ($c->fx << 4) | ($c->fn << 3) | ($c->fz << 2) | ($c->fv << 1) | $c->fc,
            default => throw new RuntimeException("Unsupported port register $id."),
        };
    }

    public function setRegister(int $id, int $value): void
    {
        $value &= 0xffffffff;
        if ($id >= self::A0 && $id <= self::A7) {
            $this->cpu->a[$id - self::A0] = $value;
        } elseif ($id >= self::D0 && $id < self::D0 + 8) {
            $this->cpu->d[$id - self::D0] = $value;
        } elseif ($id === self::PC) {
            $this->pc = $value;
        } else {
            throw new RuntimeException("Unsupported port register $id.");
        }
    }

    public function stop(): void
    {
        // The generated port has no Unicorn translation cache.
    }
}

final class MacGlue
{
    public const Q_UNPACK = 0x123ec4;
    public const Q_UNPACK_END = 0x12441c;
    public readonly Game $game;
    public bool $loose = false;
    public ?array $qLog = null;

    public function __construct(
        public readonly Cpu68k $cpu,
        private readonly string $edition,
        int $level,
        private readonly string $sources,
        bool $title = true,
    ) {
        $memory = new PortMemory($cpu, "$sources/extracted/$edition");
        $this->game = $game = new Game($edition, $level, $title, $sources, machine: $memory);
        $cpu->onTrap = $this->trap(...);
        $cpu->onStub = $this->stub(...);
        $cpu->onSound = $game->sound->tick(...);
        $cpu->vblTasks =& $game->vblTasks;
        $cpu->timeTasks =& $game->timeTasks;
        $cpu->colours =& $game->colours;
        $cpu->blockSizes =& $memory->blockSizes();
    }

    private function trap(Cpu68k $cpu, int $word): void
    {
        if ($cpu->trapLog !== null) {
            if ($cpu->trapLog === []) {
                $cpu->fail(sprintf('trap 0x%04x: the original made no more traps', $word));
            }
            [$expected, $ticks] = array_shift($cpu->trapLog);
            if ($expected !== $word) {
                $cpu->fail(sprintf('trap 0x%04x where the original called 0x%04x', $word, $expected));
            }
            $cpu->ticks = $ticks;
        }
        $this->game->ticks = $cpu->ticks;
        if ($word === 0xa976) {
            $stack = $cpu->a[7];
            $destination = $cpu->r32($stack);
            $cpu->a[7] = ($stack + 4) & 0xffffffff;
            $this->game->mac->write($destination, $cpu->keymap);

            return;
        }
        [$name, $handler] = $this->game->trapHandler($word);
        if ($handler === null) {
            $cpu->fail(sprintf('trap 0x%04x (%s) not emulated', $word, $name));
        }
        $handler($this->game, $word);
        $cpu->ticks = $this->game->ticks;
        $pending = $this->game->pendingVbl;
        $this->game->pendingVbl = 0;
        for ($i = 0; $i < $pending; ++$i) {
            $cpu->vbl(false);
        }
    }

    private function stub(Cpu68k $cpu, int $address): void
    {
        if ($address === self::Q_UNPACK) {
            $this->loose = true;
            $this->decompress();

            return;
        }
        $handler = $this->game->routineHandler($address);
        if ($handler === null) {
            $cpu->fail(sprintf('routine 0x%x is not generated and has no runtime', $address));
        }
        $this->game->ticks = $cpu->ticks;
        $handler();
    }

    /** Use the companion decoder with the actual A5 tables, including the bytes past the output. */
    private function decompress(): void
    {
        $m = $this->game->mac;
        $c = $this->cpu;
        $this->loadDecoder();
        $source = $m->readLong($m->a5(-0x6ed2)) ?: $m->readLong($m->readLong($c->a[7] + 4));
        $header = $m->readLong($source);
        $length = $header >> 12;
        $group = ($header >> 9) & 7;
        $m->writeLong($m->a5(-0x6eee), $m->a5(-0x6e9e));
        $m->writeLong($m->a5(-0x6eea), $m->a5(-0x6e46));
        $m->writeLong($m->a5(-0x6ee6), $m->a5(-0x6dee + 32 * $group));
        $destination = $m->readLong($m->a5(-0x6ed6));
        $handle = 0;
        if ($destination === 0) {
            $handle = $m->readLong($m->a5(-0x6eda)) ?: $m->newHandle($length);
            $destination = $m->readLong($handle);
        }
        $a5 = $m->read($m->a5(-0x7000), 0x7000);
        $tables = new QTables($this->edition, $a5);
        $packed = $m->read($source, min(0x80000, MacMemory::MEMORY - $source));
        $tail = $m->read($destination + $length, Q_SLACK);
        $before = $m->read(max(0, $destination - 0x10000), min($destination, 0x10000));
        $m->write($destination, unpackQ($packed, $tables, tail: $tail, before: $before));

        $c->d[0] = $handle ?: $m->readLong(($c->a[7] - 36) & 0xffffffff);
        if ($this->qLog !== null) {
            if ($this->qLog === []) {
                $c->fail('q_unpack: the original made no more calls');
            }
            [$c->d[0], $c->d[1], $c->a[0], $c->a[1]] = array_shift($this->qLog);
            if ($handle !== 0 && $c->d[0] !== $handle) {
                $c->fail(sprintf('q_unpack returned 0x%x, the handle here is 0x%x', $c->d[0], $handle));
            }
        }
        $c->a[7] = ($c->a[7] + 4) & 0xffffffff;
    }

    private function loadDecoder(): void
    {
        if (function_exists('Fury\\Formats\\unpackQ')) {
            return;
        }
        foreach ([dirname(__DIR__).'/formats/q_unpack.php', dirname($this->sources).'/tools/formats/q_unpack.php'] as $path) {
            if (is_file($path)) {
                require_once $path;

                return;
            }
        }

        throw new RuntimeException('The private Q decoder is missing. Use the private companion sources with --sources.');
    }
}
