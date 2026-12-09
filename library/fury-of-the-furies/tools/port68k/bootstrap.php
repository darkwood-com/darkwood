<?php

declare(strict_types=1);

namespace Fury\Port68k;

use Fury\Emu\Game;
use Fury\Emu\MacMemory;
use RuntimeException;

require_once __DIR__.'/mac_glue.php';

const BOOT_FRAME_ENTRY = 0x130812;

/** The generated start-up and frame modules share the Macintosh services on this CPU. */
final class Bootstrap
{
    public readonly Cpu68k $cpu;
    public readonly MacGlue $glue;
    public array $afterStartup;

    public function __construct(
        string $edition,
        int $level,
        string $sources,
        private readonly GeneratedPort $startup,
        private readonly GeneratedPort $frame,
    ) {
        $this->cpu = new Cpu68k(str_repeat("\0", MacMemory::MEMORY));
        $this->glue = new MacGlue($this->cpu, $edition, $level, $sources);
        $this->glue->game->prepare();
    }

    /** Follow main, start-up and level setup to the first instruction of the frame loop. */
    public function start(string $keys, ?array $trapLog = null, ?array $decompressionLog = null, ?string $playerName = null): void
    {
        $c = $this->cpu;
        $module = $this->startup;
        $game = $this->glue->game;
        $c->trapLog = $trapLog;
        $this->glue->qLog = $decompressionLog;
        $c->keymap = keymapOf($keys);
        $c->dispatch = $module::dispatch(...);
        $c->a[5] = MacMemory::WORLD;
        $c->w32($c->a[7] = MacMemory::STACK - 4, MacMemory::STOP);
        $module::dispatch($c, 0x1320ee);
        if ($c->stop !== Game::MAIN_CALLS_STARTUP) {
            $c->fail(sprintf('main did not reach its call of start-up (stop 0x%x)', $c->stop));
        }
        $c->stop = 0;
        if ($playerName !== null) {
            $game->toolbox->menuChoices = [[257, 1]];
            $game->toolbox->dialogAnswers = [['text' => [5 => $playerName], 'hit' => 1]];
        }
        $stack = $c->a[7];
        $c->w32($c->a[7] = $stack - 4, MacMemory::STOP);
        $module::dispatch($c, 0x1311d8);
        if ($c->stop !== 0 || $c->a[7] !== $stack) {
            $c->fail(sprintf('start-up did not return (stop 0x%x, a7 0x%x)', $c->stop, $c->a[7]));
        }
        $this->afterStartup = [$c->mem, $c->d, $c->a];
        if ($playerName !== null) {
            if (!$this->resume(0x13214c)) {
                $c->fail('main returned without a game starting');
            }

            return;
        }
        $c->w32($c->a[7] -= 4, MacMemory::STOP);
        $game->enterLevel();
        $module::dispatch($c, 0x13141a);
        if ($c->stop !== BOOT_FRAME_ENTRY) {
            $c->fail(sprintf('setup_level returned without reaching the frame loop (stop 0x%x)', $c->stop));
        }
        $this->enterFrameLoop();
    }

    public function playFrame(string $keys): void
    {
        $c = $this->cpu;
        $c->keymap = keymapOf($keys);
        $frame = $this->frame;
        $frame::dispatch($c, BOOT_FRAME_ENTRY);
    }

    public function levelOver(): bool
    {
        $c = $this->cpu;

        return $c->stop === 0x130dfe || ($c->stop === 0x130df6 && $c->r8(MacMemory::WORLD - 0x5897) !== 0);
    }

    /** Follow a generated continuation until the frame loop, or the harness return. */
    public function resume(int $entry): bool
    {
        $c = $this->cpu;
        $module = $this->startup;
        $c->dispatch = $module::dispatch(...);
        $c->stop = 0;
        $module::dispatch($c, $entry);
        while ($c->stop === 0) {
            $back = $c->r32($c->a[7] - 4);
            if ($back === MacMemory::STOP) {
                return false;
            }
            if (!$module::hasRoutine($back)) {
                throw new RuntimeException(sprintf('no generated routine to resume at 0x%x (startup.json roots)', $back));
            }
            $module::dispatch($c, $back);
        }
        if ($c->stop !== BOOT_FRAME_ENTRY) {
            $c->fail(sprintf('stopped at 0x%x', $c->stop));
        }
        $this->enterFrameLoop();

        return true;
    }

    private function enterFrameLoop(): void
    {
        $frame = $this->frame;
        $this->cpu->dispatch = $frame::dispatch(...);
        $this->cpu->stop = 0;
    }
}
