<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const FRAME_LOOP_ADVANCE = 0x92c4;
const FRAME_LOOP_SIM_TICK = 0x44c8;
const FRAME_LOOP_RESET_REFS = 0x6f98;
const FRAME_LOOP_METHODS = [
    FRAME_LOOP_ADVANCE => 'advance_frame_and_tick_controllers', FRAME_LOOP_SIM_TICK => 'run_simulation_tick',
    FRAME_LOOP_RESET_REFS => 'reset_distance_base_globals',
];
const FRAME_LOOP_TICK = 0x3f400;
const FRAME_LOOP_CALL_LOGS = [[FRAME_LOOP_TICK, 0x3f500, 1]];
const FRAME_LOOP_WORLD = 0x23000;
const FRAME_LOOP_OBJS = 0x24000;
const FRAME_LOOP_CTLS = 0x26000;
const FRAME_LOOP_DEFS = 0x27000;
const FRAME_LOOP_FRAME = 1000;
const FRAME_LOOP_PARENT = 0x27800;
const FRAME_LOOP_SCENE = 0x27900;
const FRAME_LOOP_TEMPLATES = 0x27a00;

function frameLoopBase(): array
{
    $w = clearedFixtureBuffers([
        FRAME_LOOP_WORLD => 0x300, FRAME_LOOP_PARENT => 0x300, FRAME_LOOP_OBJS => 0x800,
        FRAME_LOOP_CTLS => 0x400, FRAME_LOOP_DEFS => 0x200, 0x1c25c => 0x40, 0x1d4a4 => 0x20,
        0x1b5a4 => 0x20, 0x1d0e4 => 0x20, 0x1cbe4 => 0x20, 0x1bc64 => 28,
    ]);
    foreach ([
        [0x1b5a0, 4, FRAME_LOOP_WORLD], [0x1b838, 4, FRAME_LOOP_FRAME], [0x1b870, 2, 0], [0x1c1cc, 4, 0], [0x1c1c8, 4, 0],
        [0x1c1e0, 4, 0], [0x1b734, 4, 0], [0x1c1dc, 4, 0], [0x1c1d8, 4, 0], [0x260ec, 2, 0], [0x3f4fc, 4, 0], [0x3f500, 4, 0],
        [0x1b738, 4, 0],
    ] as [$addr, $size, $value]) {
        $w[] = [$addr, $size, $value];
    }
    for ($i = 0; $i < 16; ++$i) {
        $w[] = [0x260ee + 0x18 * $i + 0x14, 4, 0x7fffffff];
    }
    return $w;
}

/** A parent / scene entry / template record for the mission-rate step: range word +0xe. */
function frameLoopTemplates(): array
{
    return [
        [FRAME_LOOP_WORLD + 0x8c, 4, FRAME_LOOP_TEMPLATES], [FRAME_LOOP_PARENT + 0x28, 4, FRAME_LOOP_SCENE],
        [FRAME_LOOP_SCENE + 0x2e, 4, 0], [FRAME_LOOP_TEMPLATES + 0xc, 4, 3000],
    ];
}

function frameLoopObj(int $k, int $kind = 2, int $born = FRAME_LOOP_FRAME - 50, int $dead = 0, bool $hidden = false, int $flags = 0): array
{
    $o = FRAME_LOOP_OBJS + 0x80 * $k;
    $w = [
        [$o, 1, $kind], [$o + 0x40, 4, $born & 0xffffffff], [$o + 0x3c, 4, $dead & 0xffffffff], [$o + 4, 4, $flags],
        [$o + 0x24, 4, FRAME_LOOP_PARENT],
    ];
    if ($hidden) {
        $w[] = [$o + 7, 1, ($flags & 0xff | 2)];
    }
    return $w;
}

function frameLoopCtl(int $k, int $slot, bool $live = true, bool $tick = true, bool $moving = false): array
{
    [$c, $o, $d] = [FRAME_LOOP_CTLS + 0x40 * $k, FRAME_LOOP_OBJS + 0x80 * $k, FRAME_LOOP_DEFS + 0x20 * $k];
    $w = [[0x1c25c + 4 * $slot, 4, $c], [$c, 4, $live ? $o : 0], [$c + 4, 4, $d], [$o + 8, 4, $c]];
    if ($tick) {
        $w[] = [$d + 2, 4, FRAME_LOOP_TICK];
    }
    if ($moving) {
        array_push($w, [$o + 6, 1, 0x20], [$c + 8, 4, 5], [$c + 0xc, 4, -6 & 0xffffffff], [$c + 0x10, 4, 7], [$o + 0x18, 4, 1000]);
    }
    return $w;
}

function frameLoopCase(string $name, int $routine, array $extra = []): array
{
    return [
        'name' => $name, 'routine' => $routine, 'method' => FRAME_LOOP_METHODS[$routine], 'args' => [],
        'writes' => [...frameLoopBase(), ...$extra],
    ];
}

function frameLoopCases(): iterable
{
    $replayObjects = [
        ...frameLoopObj(0, born: FRAME_LOOP_FRAME + 5), ...frameLoopObj(1, dead: FRAME_LOOP_FRAME - 10),
        ...frameLoopObj(2, dead: FRAME_LOOP_FRAME + 20, born: FRAME_LOOP_FRAME + 1, flags: 0x40),
        ...frameLoopObj(3, hidden: true, flags: 0x42), ...frameLoopObj(4, kind: 3, born: FRAME_LOOP_FRAME + 5),
        ...frameLoopObj(5, born: FRAME_LOOP_FRAME + 1, flags: 0x40),
        ...array_map(static fn (int $k) => [0x1d4a4 + 4 * $k, 4, FRAME_LOOP_OBJS + 0x80 * $k], range(0, 5 - 1)), [0x1c1e0, 4, 5],
        [0x1b5a4, 4, FRAME_LOOP_OBJS + 0x80 * 5], [0x1b734, 4, 1],
    ];
    yield frameLoopCase(
        'advance live: ticks, a dead controller dropped, velocities', FRAME_LOOP_ADVANCE,
        [
            ...frameLoopCtl(0, 0, moving: true), ...frameLoopCtl(1, 1, live: false), ...frameLoopCtl(2, 2, tick: false),
            ...frameLoopCtl(3, 3, moving: true), [0x1c1cc, 4, 4],
        ],
    );
    yield frameLoopCase(
        'advance while replaying: visibility of shapes and pool objects', FRAME_LOOP_ADVANCE,
        [...$replayObjects, [0x1b870, 2, 2], ...frameLoopCtl(6, 0), [0x1c1cc, 4, 1]],
    );
    yield frameLoopCase(
        'advance at a replay start (state 1): back 0x4a frames, log end', FRAME_LOOP_ADVANCE,
        [...$replayObjects, [0x1b870, 2, 1], [0x260ec, 2, 15]],
    );
    yield frameLoopCase(
        'advance: count long above its loop word', FRAME_LOOP_ADVANCE,
        [...frameLoopCtl(0, 0), ...frameLoopCtl(1, 1, live: false), [0x1c1cc, 4, 0x10002]],
    );
    yield frameLoopCase(
        'simulation tick: four passes, slots cleared, references reset', FRAME_LOOP_SIM_TICK,
        [
            [FRAME_LOOP_WORLD + 0xa8, 2, 3], ...frameLoopTemplates(),
            ...array_map(static fn (int $k) => [FRAME_LOOP_OBJS + 0x80 * $k + 0x24, 4, FRAME_LOOP_PARENT], range(0, 5 - 1)),
            [0x1d4a4, 4, FRAME_LOOP_OBJS], [0x1c1e0, 4, 1], [0x1b5a4, 4, FRAME_LOOP_OBJS + 0x80], [0x1b734, 4, 1],
            [0x1d0e4, 4, FRAME_LOOP_OBJS + 0x100], [0x1c1dc, 4, 1], [0x1cbe4, 4, FRAME_LOOP_OBJS + 0x180], [0x1c1d8, 4, 1],
            ...frameLoopCtl(0, 0), ...frameLoopCtl(1, 1), ...frameLoopCtl(2, 2), ...frameLoopCtl(3, 3), [FRAME_LOOP_DEFS, 2, 5],
            [FRAME_LOOP_DEFS + 0x60, 2, 5], [FRAME_LOOP_WORLD + 0xb0, 2, 0], [0x1bc64 + 8, 4, FRAME_LOOP_OBJS + 0x200],
            [FRAME_LOOP_OBJS + 0x200, 1, 2],
        ],
    );
    yield frameLoopCase(
        'simulation tick: outside mission phases, only the slots', FRAME_LOOP_SIM_TICK,
        [[FRAME_LOOP_WORLD + 0xa8, 2, 6], [0x1bc64, 4, FRAME_LOOP_OBJS + 0x200], [FRAME_LOOP_OBJS + 0x200, 1, 2]],
    );
    yield frameLoopCase(
        'simulation tick: host +0xac set, slots kept', FRAME_LOOP_SIM_TICK,
        [[FRAME_LOOP_WORLD + 0xa8, 2, 1], [FRAME_LOOP_WORLD + 0xac, 2, 1], [0x1bc64, 4, FRAME_LOOP_OBJS + 0x200]],
    );
    yield frameLoopCase('reset distance references', FRAME_LOOP_RESET_REFS);
}

try {
    $output = overlayFixtureOutput($argv, 'frame_loop');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(frameLoopCases(), callLogs: FRAME_LOOP_CALL_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
