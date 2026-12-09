<?php

declare(strict_types=1);

namespace Fury\Port68k;

use Closure;
use Fury\Emu\FrameLimit;
use Fury\Emu\Game;
use Fury\Emu\Mac68k;
use Fury\Emu\MacMemory;
use Generator;
use RuntimeException;

require_once __DIR__.'/bootstrap.php';

const LEVEL_OVER_ENTRY = 0x130dfe;
const FRAME_SCREEN = 0x130df2;

function screenHash(MacMemory $mac): string
{
    $base = $mac->readLong($mac->a5(-0x10a));
    $width = $mac->readLong($mac->a5(-0x112));
    $height = $mac->readLong($mac->a5(-0x10e));

    return md5($mac->read($base, $width * $height));
}

/** Snapshot at a guest instruction boundary, before its effects. */
function bootSnapshot(Mac68k $mac): array
{
    return [
        $mac->read(0, MacMemory::MEMORY),
        array_map($mac->register(...), range(Mac68k::D0, Mac68k::D0 + 7)),
        array_map($mac->register(...), range(Mac68k::A0, Mac68k::A7)),
    ];
}

/** Page comparisons keep full snapshots inexpensive when only a few ranges changed. */
function bootMemoryDifferences(string $left, string $right): Generator
{
    if (strlen($left) !== strlen($right)) {
        throw new RuntimeException('Boot memory images have different sizes.');
    }

    for ($base = 0, $length = strlen($left); $base < $length; $base += 4096) {
        $before = substr($left, $base, 4096);
        $after = substr($right, $base, 4096);
        if ($before === $after) {
            continue;
        }
        for ($offset = 0, $size = strlen($before); $offset < $size; ++$offset) {
            if ($before[$offset] !== $after[$offset]) {
                yield $base + $offset;
            }
        }
    }
}

/** Record bytes written by the guest or by its host services during a tick. */
function observeTickWrites(Mac68k $mac, Closure $tick, ?int $tickNumber = null): array
{
    $before = [];
    if ($tickNumber !== null) {
        for ($base = 0; $base < MacMemory::MEMORY; $base += 65536) {
            $before[$base] = $mac->read($base, 65536);
        }
    }
    $pages = [];
    $remember = static function (int $address, int $size) use ($mac, &$pages): void {
        for ($page = $address & ~0xfff; $page < $address + $size; $page += 4096) {
            $pages[$page] ??= $mac->read($page, 4096);
        }
    };
    $hook = $mac->addMemoryWriteHook(static fn (Mac68k $mac, int $access, int $address, int $size) => $remember($address, $size));
    $beforeHostWrite = $mac->beforeHostWrite;
    $mac->beforeHostWrite = $remember;
    try {
        $tick();
    } finally {
        $mac->beforeHostWrite = $beforeHostWrite;
        $mac->removeHook($hook);
    }
    $changed = [];
    foreach ($pages as $base => $oldPage) {
        foreach (bootMemoryDifferences($oldPage, $mac->read($base, 4096)) as $offset) {
            $changed[$base + $offset] = true;
        }
    }
    if ($tickNumber !== null) {
        $count = 0;
        foreach ($before as $base => $oldChunk) {
            foreach (bootMemoryDifferences($oldChunk, $mac->read($base, 65536)) as $offset) {
                if (!isset($changed[$base + $offset])) {
                    throw new RuntimeException(sprintf('Tick %d: write log missed address 0x%x.', $tickNumber, $base + $offset));
                }
                ++$count;
            }
        }
        if ($count !== count($changed)) {
            throw new RuntimeException(sprintf('Tick %d: write log %d bytes, snapshots %d.', $tickNumber, count($changed), $count));
        }
    }

    return $changed;
}

/** Capture the original start-up and frame loop as a reference for the generated PHP port. */
function captureBootReference(
    string $edition,
    int $level,
    string $sources,
    int $frames,
    Closure $keys,
    ?array $routineAddresses = null,
    bool $idleTime = true,
    ?string $playerName = null,
): array {
    $game = new Game($edition, $level, title: true, sources: $sources);
    $mac = $game->mac;
    $game->idleTime = $idleTime;
    $game->keysForFrame = $keys;
    $game->afterGame = true;
    $game->maxFrames = max($frames, 1);
    if ($playerName !== null) {
        $game->toolbox->menuChoices = [[257, 1]];
        $game->toolbox->dialogAnswers = [['text' => [5 => $playerName], 'hit' => 1]];
    }
    $reference = ['q_log' => [], 'level_over' => []];
    $trapLog = $dirty = $entries = $screens = [];
    $inTick = false;
    $qStack = $qReturn = null;
    $checkDirty = (bool) getenv('FURY_CHECK_DIRTY');

    $game->beforeInterrupt = static function (int $exception, int $pc) use ($game, $mac, &$reference, &$trapLog, &$inTick): void {
        if ($exception !== 10 || $inTick || isset($reference['mem'])) {
            return;
        }
        $buf = $mac->readLong($mac->a5(-0x6ece));
        if (($pc < MacGlue::Q_UNPACK || $pc >= MacGlue::Q_UNPACK_END) && ($pc < $buf || $pc >= $buf + 30000)) {
            $trapLog[] = [$mac->readWord($pc), $game->ticks];
        }
    };
    $game->observeTick = static function (Closure $tick, bool $advance) use ($game, $mac, $checkDirty, &$reference, &$dirty, &$inTick): void {
        if (isset($reference['mem'])) {
            $tick($advance);

            return;
        }
        $inTick = true;
        try {
            $dirty += observeTickWrites($mac, static fn () => $tick($advance), $checkDirty ? $game->ticks : null);
        } finally {
            $inTick = false;
        }
    };
    if ($routineAddresses !== null) {
        $known = array_fill_keys($routineAddresses, true);
        $game->onMainBlock = static function (int $address) use ($mac, $known, &$reference, &$entries, &$inTick): void {
            if (isset($known[$address]) && !isset($reference['mem']) && !$inTick) {
                $entries[] = [$address, array_map($mac->register(...), [...range(Mac68k::D0, Mac68k::D0 + 7), ...range(Mac68k::A0, Mac68k::A7)])];
            }
        };
    }

    try {
        $game->prepare();
        $initial = $mac->read(0, MacMemory::MEMORY);
        $mac->addAddressHook(Mac68k::HOOK_CODE, static function (Mac68k $mac) use ($game, &$reference): void {
            if (!isset($reference['mem'])) {
                [$reference['mem'], $reference['d'], $reference['a']] = bootSnapshot($mac);
                $reference['ticks'] = $game->ticks;
                $reference['sr'] = $mac->register(Mac68k::SR);
            }
        }, BOOT_FRAME_ENTRY, BOOT_FRAME_ENTRY);
        $mac->addAddressHook(Mac68k::HOOK_CODE, static function (Mac68k $mac) use (&$reference, &$qStack, &$qReturn): void {
            if (isset($reference['mem']) || $qStack !== null) {
                return;
            }
            if ($qReturn !== null) {
                $mac->removeHook($qReturn);
            }
            $qStack = $mac->register(Mac68k::A7);
            $returnAddress = $mac->readLong($qStack);
            $qReturn = $mac->addAddressHook(Mac68k::HOOK_CODE, static function (Mac68k $mac) use (&$reference, &$qStack): void {
                if ($qStack !== null && $mac->register(Mac68k::A7) === $qStack + 4) {
                    $reference['q_log'][] = array_map($mac->register(...), [Mac68k::D0, Mac68k::D0 + 1, Mac68k::A0, Mac68k::A0 + 1]);
                    $qStack = null;
                }
            }, $returnAddress, $returnAddress);
        }, MacGlue::Q_UNPACK, MacGlue::Q_UNPACK);
        $mac->addAddressHook(Mac68k::HOOK_CODE, static function () use (&$reference, &$screens): void {
            $reference['level_over'][] = count($screens) - 1;
        }, LEVEL_OVER_ENTRY, LEVEL_OVER_ENTRY);
        $mac->addAddressHook(Mac68k::HOOK_CODE, static function (Mac68k $mac) use (&$screens): void {
            $screens[] = screenHash($mac);
        }, FRAME_SCREEN, FRAME_SCREEN);

        try {
            $game->runMain(
                5000 + 20 * $frames,
                static function () use ($mac, &$reference, &$trapLog): void {
                    $reference['startup'] = [...bootSnapshot($mac), count($trapLog)];
                },
                static function () use ($mac, &$reference): void {
                    $reference['end'] = bootSnapshot($mac);
                },
                $playerName !== null,
            );
        } catch (FrameLimit) {
            // The final frame is counted before its screen hook runs.
        }

        $reference['budget_ticks'] = $game->budgetTicks;
        $reference['sound'] = [];
        foreach ($game->sound->out as $channel => $samples) {
            $reference['sound'][$channel] = [$samples, $game->sound->rates[$channel] ?? 0];
        }
        $trace = [];
        foreach (array_slice($game->trace, 0, $frames) as $index => $frame) {
            $row = [];
            foreach (['x', 'y', 'vx', 'vy'] as $field) {
                $row[$field] = Cpu68k::signed($frame[$field], 2);
            }
            $row['form'] = $frame['form'];
            if (isset($screens[$index])) {
                $row['screen'] = $screens[$index];
            }
            $trace[] = $row;
        }

        return [$initial, $reference, $trapLog, $dirty, $trace, $entries];
    } finally {
        $mac->close();
    }
}
