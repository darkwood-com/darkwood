<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const PARACHUTE_PARACHUTE_TICK = 0x19918;
const PARACHUTE_DESTROY_PARACHUTE = 0x194fa;
const PARACHUTE_WORLD = 0x23000;
const PARACHUTE_CTL = 0x24000;
const PARACHUTE_OBJ = 0x24800;
const PARACHUTE_VERTS = 0x24900;
const PARACHUTE_CONTACTS = 0x1bdbc;
const PARACHUTE_FRAME = 1000;

function parachuteBase(): array
{
    $w = [];
    foreach ([
        [PARACHUTE_WORLD, PARACHUTE_WORLD + 0x400], [PARACHUTE_CTL, PARACHUTE_CTL + 0x6c0], [PARACHUTE_OBJ, PARACHUTE_OBJ + 0x80],
        [PARACHUTE_VERTS, PARACHUTE_VERTS + 0xa0], [PARACHUTE_CONTACTS, PARACHUTE_CONTACTS + 0x400],
    ] as [$start, $end]) {
        for ($addr = $start; $addr < $end; $addr += 4) {
            $w[] = [$addr, 4, 0];
        }
    }
    foreach ([
        [0x1b5a0, 4, PARACHUTE_WORLD], [0x1b870, 2, 0], [0x1b838, 4, PARACHUTE_FRAME], [0x1b87c, 4, 0],
        [PARACHUTE_CTL, 4, PARACHUTE_OBJ], [PARACHUTE_OBJ + 8, 4, PARACHUTE_CTL], [PARACHUTE_OBJ + 0x44, 4, PARACHUTE_VERTS],
        [PARACHUTE_CTL + 0x614, 2, 0x1800], [PARACHUTE_CTL + 0x20, 2, 0x3f00], [PARACHUTE_CTL + 0x22, 2, 0x0800],
        [PARACHUTE_CTL + 0x24, 2, 0x0100], [PARACHUTE_CTL + 0x2e, 4, 0], [PARACHUTE_OBJ + 0x18, 4, 5000],
        [PARACHUTE_OBJ + 0x1c, 4, 4000], [PARACHUTE_OBJ + 0x20, 4, -3000 & 0xffffffff],
        [PARACHUTE_OBJ + 0x40, 4, PARACHUTE_FRAME - 40],
    ] as [$addr, $size, $value]) {
        $w[] = [$addr, $size, $value];
    }
    for ($v = 0; $v < 13; ++$v) {
        array_push(
            $w, [PARACHUTE_VERTS + 12 * $v, 4, $v * 37 - 200 & 0xffffffff],
            [PARACHUTE_VERTS + 12 * $v + 4, 4, $v * 23 - 150 & 0xffffffff], [PARACHUTE_VERTS + 12 * $v + 8, 4, 0x200 + $v * 40],
        );
    }
    return $w;
}

function parachuteAge(int $frames): array
{
    return [[PARACHUTE_CTL + 0x612, 2, PARACHUTE_FRAME - $frames & 0xffff]];
}

/** Canopy vertex velocities (+0x622 / +0x656 / +0x68a), the drag (+0x618) and its rate (+0x61c). */
function parachuteCanopy(): array
{
    $w = [[PARACHUTE_CTL + 0x618, 4, 300], [PARACHUTE_CTL + 0x61c, 2, 0xffd0]];
    for ($v = 0; $v < 13; ++$v) {
        array_push(
            $w, [PARACHUTE_CTL + 0x622 + 4 * $v, 4, $v * 300 - 1800 & 0xffffffff],
            [PARACHUTE_CTL + 0x656 + 4 * $v, 4, 2000 - $v * 150], [PARACHUTE_CTL + 0x68a + 4 * $v, 4, $v * 91 - 500 & 0xffffffff],
        );
    }
    return $w;
}

/** Canopy vertices still standing (z below 0x17f), some within reach of 0x15e. */
function parachuteLowCanopy(): array
{
    return array_map(static fn (int $v) => [PARACHUTE_VERTS + 12 * $v + 8, 4, 0x40 + $v * 25], range(0, 13 - 1));
}

function parachuteCase(string $name, array $extra, int $routine = PARACHUTE_PARACHUTE_TICK, ?array $args = null): array
{
    return ['name' => $name, 'routine' => $routine, 'args' => ($args ?: [PARACHUTE_CTL]), 'writes' => [...parachuteBase(), ...$extra]];
}

function parachuteCases(): iterable
{
    yield parachuteCase('falling right after the bail-out (age 5)', parachuteAge(5));
    yield parachuteCase(
        'falling steeply, banked',
        [...parachuteAge(3), [PARACHUTE_CTL + 0x20, 2, 0x3200], [PARACHUTE_CTL + 0x22, 2, 0x3e80], [PARACHUTE_CTL + 0x24, 2, 0x3f00]],
    );
    yield parachuteCase('age 16: shadow, canopy opens, drift', [...parachuteAge(16), ...parachuteCanopy()]);
    yield parachuteCase(
        'age 24: canopy still opening, drag slows the fall',
        [...parachuteAge(24), ...parachuteCanopy(), [PARACHUTE_OBJ + 0x1c, 4, 9000]],
    );
    yield parachuteCase('age 40 contact-tracked: untracked', [...parachuteAge(40), [PARACHUTE_OBJ + 4, 4, 0x10000]]);
    yield parachuteCase(
        'age 20 contact-tracked: still opening, stays tracked',
        [...parachuteAge(20), [PARACHUTE_OBJ + 4, 4, 0x10000], ...array_slice(parachuteCanopy(), 0, 2)],
    );
    yield parachuteCase('reaching the ground: lands', [...parachuteAge(40), [PARACHUTE_OBJ + 0x1c, 4, 0x180], [PARACHUTE_CTL + 0x2e, 4, 0]]);
    yield parachuteCase(
        'reaching a deck at 500: lands', [...parachuteAge(40), [PARACHUTE_OBJ + 0x1c, 4, 0x2f0], [PARACHUTE_CTL + 0x2e, 4, 500]],
    );
    yield parachuteCase(
        'landed: canopy collapses toward heading 0x588',
        [...parachuteAge(60), [PARACHUTE_CTL + 0x61e, 2, 1], ...parachuteLowCanopy()],
    );
    yield parachuteCase('landed, shifted shape (shift 2)', [...parachuteAge(60), [PARACHUTE_CTL + 0x61e, 2, 1], [PARACHUTE_OBJ + 0x34, 2, 2]]);
    yield parachuteCase(
        'landed, heading far round (fold)',
        [...parachuteAge(60), [PARACHUTE_CTL + 0x61e, 2, 1], [PARACHUTE_CTL + 0x22, 2, 0x3000], ...parachuteLowCanopy()],
    );
    yield parachuteCase(
        'landed, nothing left standing: cleanup',
        [
            ...parachuteAge(60), [PARACHUTE_CTL + 0x61e, 2, 1],
            ...array_map(static fn (int $v) => [PARACHUTE_VERTS + 12 * $v + 8, 4, 0x17f], range(0, 13 - 1)),
        ],
    );
    yield parachuteCase('ring index wraps at 75', [...parachuteAge(5), [PARACHUTE_CTL + 0x60e, 2, 74]]);
    yield parachuteCase(
        'replay before the start frame',
        [[0x1b870, 2, 2], [PARACHUTE_OBJ + 0x40, 4, PARACHUTE_FRAME + 1], [PARACHUTE_CTL + 0x60e, 2, 3]],
    );
    yield parachuteCase(
        'replay 1: snapped to the ring',
        [
            [0x1b870, 2, 1], [PARACHUTE_CTL + 0x60e, 2, 3], [PARACHUTE_CTL + 0x32 + 3 * 0x14, 4, 5100],
            [PARACHUTE_CTL + 0x36 + 3 * 0x14, 4, 3900], [PARACHUTE_CTL + 0x3e + 3 * 0x14, 2, 0x123],
        ],
    );
    yield parachuteCase(
        'replay 2: velocity leads to the ring',
        [
            [0x1b870, 2, 2], [PARACHUTE_CTL + 0x60e, 2, 3], [PARACHUTE_CTL + 0x32 + 3 * 0x14, 4, 5100],
            [PARACHUTE_CTL + 0x36 + 3 * 0x14, 4, 3900], [PARACHUTE_CTL + 0x3e + 3 * 0x14, 2, 0x123],
        ],
    );
    yield parachuteCase('destroy: the player\'s parachute is forgotten', [[0x1b87c, 4, PARACHUTE_CTL]], PARACHUTE_DESTROY_PARACHUTE);
    yield parachuteCase('destroy: another parachute', [[0x1b87c, 4, PARACHUTE_CTL + 0x1000]], PARACHUTE_DESTROY_PARACHUTE);
}

try {
    $output = overlayFixtureOutput($argv, 'parachute');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(parachuteCases(), namedLogs: MISSION_POOL_NAMED_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
