<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const ORDNANCE_ORDNANCE_TICK = 0x12a0a;
const ORDNANCE_ORDNANCE_COLLISION = 0x12f32;
const ORDNANCE_WORLD = 0x23000;
const ORDNANCE_CTL = 0x24000;
const ORDNANCE_OBJ = 0x24800;
const ORDNANCE_OTHER = 0x24900;
const ORDNANCE_OTHER_CTL = 0x24a00;
const ORDNANCE_OTHER_DEF = 0x24b00;
const ORDNANCE_FACILITY = 0x24c00;
const ORDNANCE_FACILITY_CTL = 0x24d00;
const ORDNANCE_FACILITY_REC = 0x24e00;
const ORDNANCE_DEFAULT_FACE = 0x24f00;
const ORDNANCE_FRAME = 1000;

function ordnanceBase(): array
{
    $w = [];
    foreach ([
        [ORDNANCE_WORLD, ORDNANCE_WORLD + 0x400], [ORDNANCE_CTL, ORDNANCE_CTL + 0x620], [ORDNANCE_OBJ, ORDNANCE_OBJ + 0x80],
        [ORDNANCE_OTHER, ORDNANCE_OTHER + 0x80], [ORDNANCE_OTHER_CTL, ORDNANCE_OTHER_CTL + 0x40],
        [ORDNANCE_OTHER_DEF, ORDNANCE_OTHER_DEF + 0x20], [ORDNANCE_FACILITY, ORDNANCE_FACILITY + 0x80],
        [ORDNANCE_FACILITY_CTL, ORDNANCE_FACILITY_CTL + 0x40], [ORDNANCE_FACILITY_REC, ORDNANCE_FACILITY_REC + 0x20],
        [ORDNANCE_DEFAULT_FACE, ORDNANCE_DEFAULT_FACE + 0x20],
    ] as [$start, $end]) {
        for ($addr = $start; $addr < $end; $addr += 4) {
            $w[] = [$addr, 4, 0];
        }
    }
    foreach ([
        [0x1b5a0, 4, ORDNANCE_WORLD], [0x1b870, 2, 0], [0x1b838, 4, ORDNANCE_FRAME], [0x1b734, 4, 0], [0x1c1e0, 4, 0],
        [0x1d858, 2, 1], [0x1bda8, 4, ORDNANCE_DEFAULT_FACE], [0x1b848, 2, 0], [0x1b84a, 2, 0], [0x260ec, 2, 0],
        [ORDNANCE_CTL, 4, ORDNANCE_OBJ], [ORDNANCE_OBJ + 8, 4, ORDNANCE_CTL], [ORDNANCE_CTL + 0x610, 2, 0x2000],
        [ORDNANCE_CTL + 0x20, 2, 0x3e00], [ORDNANCE_CTL + 0x22, 2, 0x0400], [ORDNANCE_OBJ + 0x18, 4, 1000],
        [ORDNANCE_OBJ + 0x1c, 4, 3000], [ORDNANCE_OBJ + 0x20, 4, 2000], [ORDNANCE_OBJ + 0x40, 4, ORDNANCE_FRAME - 5],
    ] as [$addr, $size, $value]) {
        $w[] = [$addr, $size, $value];
    }
    return $w;
}

function ordnanceCase(string $name, array $extra, int $routine = ORDNANCE_ORDNANCE_TICK, ?array $args = null): array
{
    return ['name' => $name, 'routine' => $routine, 'args' => ($args ?: [ORDNANCE_CTL]), 'writes' => [...ordnanceBase(), ...$extra]];
}

/** A runway ('p') default ground surface and one facility of the given type nearby. */
function ordnanceFacility(int $typeWord): array
{
    return [
        [ORDNANCE_DEFAULT_FACE + 0x16, 1, 0x70], [0x1b734, 4, 1], [0x1b5a4, 4, ORDNANCE_FACILITY],
        [ORDNANCE_FACILITY + 8, 4, ORDNANCE_FACILITY_CTL], [ORDNANCE_FACILITY_CTL + 4, 4, ORDNANCE_FACILITY_REC],
        [ORDNANCE_FACILITY_REC, 2, $typeWord], [ORDNANCE_FACILITY + 0xc, 4, 100000], [ORDNANCE_FACILITY + 0x18, 4, 1500],
        [ORDNANCE_FACILITY + 0x20, 4, 2500],
    ];
}

/** Impact flag 0x400 in +0x61c (and in +0x61e when previous). */
function ordnanceLanded(bool $previous = false): array
{
    return [[ORDNANCE_CTL + 0x61c, 2, 0x400], ...($previous ? [[ORDNANCE_CTL + 0x61e, 2, 0x400]] : [])];
}

function ordnanceRing(int $index, int $x, int $y, int $z, int $flags, array $att = [0x100, 0x200, 0x300]): array
{
    $e = ORDNANCE_CTL + 0x32 + $index * 0x14;
    return [
        [ORDNANCE_CTL + 0x60e, 2, $index], [$e, 4, $x], [$e + 4, 4, $y], [$e + 8, 4, $z], [$e + 0xc, 2, $att[0]],
        [$e + 0xe, 2, $att[1]], [$e + 0x10, 2, $att[2]], [$e + 0x12, 2, $flags],
    ];
}

function ordnanceCases(): iterable
{
    yield ordnanceCase('falling: level drop, gravity and speed', []);
    yield ordnanceCase(
        'falling: steep and banked, heading folds',
        [
            [ORDNANCE_CTL + 0x20, 2, 0x3000], [ORDNANCE_CTL + 0x22, 2, 0x3f00], [ORDNANCE_CTL + 0x24, 2, 0x200],
            [ORDNANCE_CTL + 0x610, 2, 0x5000],
        ],
    );
    yield ordnanceCase('falling: ring index wraps at 75', [[ORDNANCE_CTL + 0x60e, 2, 74]]);
    yield ordnanceCase(
        'reaching the sea (ground 0): impact flag only',
        [[ORDNANCE_OBJ + 0x1c, 4, 40], [ORDNANCE_CTL + 0x2e, 4, 0], [ORDNANCE_CTL + 0x2c, 1, 0x10]],
    );
    yield ordnanceCase(
        'reaching land on surface 0x70: direct hit',
        [[ORDNANCE_OBJ + 0x1c, 4, 140], [ORDNANCE_CTL + 0x2e, 4, 100], [ORDNANCE_CTL + 0x2c, 1, 0x70]],
    );
    yield ordnanceCase(
        'reaching land on surface 0x40: no direct hit',
        [[ORDNANCE_OBJ + 0x1c, 4, 140], [ORDNANCE_CTL + 0x2e, 4, 100], [ORDNANCE_CTL + 0x2c, 1, 0x40]],
    );
    yield ordnanceCase(
        'impact frame: direct hit at sea, splash',
        [...ordnanceLanded(), [ORDNANCE_CTL + 0x616, 2, 1], [ORDNANCE_CTL + 0x2e, 4, 0]],
    );
    yield ordnanceCase(
        'impact frame: direct hit on land, blast (credited, no facility)',
        [...ordnanceLanded(), [ORDNANCE_CTL + 0x616, 2, 1], [ORDNANCE_CTL + 0x2e, 4, 100], [ORDNANCE_CTL + 0x614, 2, 1]],
    );
    yield ordnanceCase('impact frame: no direct hit (spawn_destruction_effect)', ordnanceLanded());
    yield ordnanceCase(
        'impact frame: credited hit on \'p\', no facility',
        [
            ...ordnanceLanded(), [ORDNANCE_CTL + 0x616, 2, 1], [ORDNANCE_CTL + 0x2e, 4, 100], [ORDNANCE_CTL + 0x614, 2, 1],
            [ORDNANCE_DEFAULT_FACE + 0x16, 1, 0x70],
        ],
    );
    yield ordnanceCase(
        'impact frame: credited hit near an enemy facility on \'p\'',
        [
            ...ordnanceLanded(), [ORDNANCE_CTL + 0x616, 2, 1], [ORDNANCE_CTL + 0x2e, 4, 100], [ORDNANCE_CTL + 0x614, 2, 1],
            ...ordnanceFacility(0x12),
        ],
    );
    yield ordnanceCase(
        'impact frame: credited hit near a friendly facility',
        [
            ...ordnanceLanded(), [ORDNANCE_CTL + 0x616, 2, 1], [ORDNANCE_CTL + 0x2e, 4, 100], [ORDNANCE_CTL + 0x614, 2, 1],
            ...ordnanceFacility(0x13),
        ],
    );
    yield ordnanceCase(
        'impact: enemy facility, mission mode 3 near the target',
        [
            ...ordnanceLanded(), [ORDNANCE_CTL + 0x616, 2, 1], [ORDNANCE_CTL + 0x2e, 4, 100], [ORDNANCE_CTL + 0x614, 2, 1],
            [ORDNANCE_WORLD + 0x90, 2, 3], [ORDNANCE_OBJ + 0x18, 4, -0x3bcd3 + 1000 & 0xffffffff],
            [ORDNANCE_OBJ + 0x20, 4, 0x2b246a], [ORDNANCE_FACILITY + 0x18, 4, -0x3bcd3 & 0xffffffff],
            [ORDNANCE_FACILITY + 0x20, 4, 0x2b246a], ...array_slice(ordnanceFacility(0x12), 0, 7),
        ],
    );
    yield ordnanceCase(
        'impact: enemy facility, mission mode 4 near the target',
        [
            ...ordnanceLanded(), [ORDNANCE_CTL + 0x616, 2, 1], [ORDNANCE_CTL + 0x2e, 4, 100], [ORDNANCE_CTL + 0x614, 2, 1],
            [ORDNANCE_WORLD + 0x90, 2, 4], [0x1b870, 2, 0], [ORDNANCE_OBJ + 0x18, 4, -0xf29a61 + 500 & 0xffffffff],
            [ORDNANCE_OBJ + 0x20, 4, 0xb2584f], [ORDNANCE_FACILITY + 0x18, 4, -0xf29a61 & 0xffffffff],
            [ORDNANCE_FACILITY + 0x20, 4, 0xb2584f], ...array_slice(ordnanceFacility(0x12), 0, 7),
        ],
    );
    yield ordnanceCase('waiting for the blast frame', [...ordnanceLanded(true), [ORDNANCE_CTL + 0x618, 4, ORDNANCE_FRAME + 3]]);
    yield ordnanceCase(
        'blast frame: apply_blast_damage',
        [...ordnanceLanded(true), [ORDNANCE_CTL + 0x618, 4, ORDNANCE_FRAME], [ORDNANCE_CTL + 0x614, 2, 1], [ORDNANCE_CTL + 0x616, 2, 1]],
    );
    yield ordnanceCase('burning flag change attaches a trail', [[ORDNANCE_CTL + 0x61c, 2, 0x40]]);
    yield ordnanceCase(
        'replay before the start frame: nothing',
        [[0x1b870, 2, 2], [ORDNANCE_OBJ + 0x40, 4, ORDNANCE_FRAME + 1], ...ordnanceRing(3, 5, 6, 7, 0)],
    );
    yield ordnanceCase('replay 1: object snapped to the ring', [[0x1b870, 2, 1], ...ordnanceRing(3, 1500, 2900, 2500, 0x40)]);
    yield ordnanceCase(
        'replay at the start frame: flags without 0x40',
        [[0x1b870, 2, 2], [ORDNANCE_OBJ + 0x40, 4, ORDNANCE_FRAME], ...ordnanceRing(3, 1500, 2900, 2500, 0x440)],
    );
    yield ordnanceCase('replay 2: velocity leads to the ring', [[0x1b870, 2, 2], ...ordnanceRing(3, 1500, 2900, 2500, 0)]);
    yield ordnanceCase(
        'collision with a ship: direct hit',
        [[ORDNANCE_OTHER + 8, 4, ORDNANCE_OTHER_CTL], [ORDNANCE_OTHER_CTL + 4, 4, ORDNANCE_OTHER_DEF], [ORDNANCE_OTHER_DEF, 2, 0x17]],
        ORDNANCE_ORDNANCE_COLLISION, [ORDNANCE_OBJ, ORDNANCE_OTHER],
    );
    yield ordnanceCase(
        'collision with an aircraft: impact only',
        [[ORDNANCE_OTHER + 8, 4, ORDNANCE_OTHER_CTL], [ORDNANCE_OTHER_CTL + 4, 4, ORDNANCE_OTHER_DEF], [ORDNANCE_OTHER_DEF, 2, 2]],
        ORDNANCE_ORDNANCE_COLLISION, [ORDNANCE_OBJ, ORDNANCE_OTHER],
    );
    yield ordnanceCase('collision with scenery (no controller)', [], ORDNANCE_ORDNANCE_COLLISION, [ORDNANCE_OBJ, ORDNANCE_OTHER]);
    yield ordnanceCase('collision during a replay: ignored', [[0x1b870, 2, 1]], ORDNANCE_ORDNANCE_COLLISION, [ORDNANCE_OBJ, ORDNANCE_OTHER]);
}

try {
    $output = overlayFixtureOutput($argv, 'ordnance');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(ordnanceCases(), namedLogs: MISSION_POOL_NAMED_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
