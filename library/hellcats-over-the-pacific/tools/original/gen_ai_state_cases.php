<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/flight_model_fixture.php';

const AI_STATE_AI_ATTACK_OR_FLY = 0x110d4;
const AI_STATE_LANDING_GLIDE = 0x1a186;
const AI_STATE_AI_FLY = 0x11162;
const AI_STATE_AI_FLY_BOMBER = 0x1118e;
const AI_STATE_AI_DIVE_AT_TARGET = 0x111ba;
const AI_STATE_AI_BOMBING_RUN = 0x112c0;
const AI_STATE_TARGET = 0x24900;
const AI_STATE_TARGET_LIST = 0x24a00;
const AI_STATE_TARGET_CTL = 0x25000;
const AI_STATE_SPAWN_WEAPON_ENTITY = 0x12820;
const AI_STATE_SPAWN_ORDNANCE_ORIENTED = 0x15d00;
const AI_STATE_ARGS_WEAPON = 0x3f100;
const AI_STATE_ARGS_ORDNANCE = 0x3f200;
const AI_STATE_SCENE = 0x2a800;
const AI_STATE_SCENE_END = 0x2e000;
const AI_STATE_ROUTE = 0x2a800;
const AI_STATE_PARENT = 0x2b000;
const AI_STATE_SLOTS = 0x2b100;
const AI_STATE_HEAP_SENTINEL = 0x20c58;
const AI_STATE_HEAP_ROVER = 0x20c60;
const AI_STATE_HEAP_BLOCK = 0x2c000;
const AI_STATE_FACILITY = 0x2d000;
const AI_STATE_FACILITY_CTL = 0x2d100;
const AI_STATE_FACILITY_REC = 0x2d200;
const AI_STATE_PAD = 0x2d300;
const AI_STATE_PAD_VERTS = 0x2d400;
const AI_STATE_PAD_FACES = 0x2d500;
const AI_STATE_PAD_INDEX = 0x2d600;
const AI_STATE_MISSION = [
    [-406400, 15000, 3078400], [-54100, 25000, 3385200], [-79700, 30000, 3697800], [52700, 30000, 3833200],
    [81200, 30000, 3933500], [-131700, 30000, 3909200], [-8600, 30000, 3135800], [-89100, 15000, 2859300],
];
const AI_STATE_PATROL = [[20000, 6000, 30000], [-20000, 6000, 30000], [-20000, 2000, -30000], [20000, 9000, -30000]];
const AI_STATE_STRIP = [[-500, 0, -8000], [500, 0, -8000], [500, 0, 8000], [-500, 0, 8000]];
const AI_STATE_STRIP_ROTATED = [[500, 0, -8000], [500, 0, 8000], [-500, 0, 8000], [-500, 0, -8000]];

function aiStateCase(string $name, int $routine, array $extra): array
{
    $w = flightModelBaseWrites(false);
    for ($addr = AI_STATE_TARGET; $addr < AI_STATE_TARGET + 0x60; $addr += 4) {
        $w[] = [$addr, 4, 0];
    }
    for ($addr = AI_STATE_TARGET_LIST; $addr < AI_STATE_TARGET_LIST + 0x10; $addr += 4) {
        $w[] = [$addr, 4, 0];
    }
    for ($addr = AI_STATE_TARGET_CTL; $addr < AI_STATE_TARGET_CTL + 0x700; $addr += 4) {
        $w[] = [$addr, 4, 0];
    }
    for ($addr = AI_STATE_SCENE; $addr < AI_STATE_SCENE_END; $addr += 4) {
        $w[] = [$addr, 4, 0];
    }
    array_push(
        $w, [AI_STATE_HEAP_SENTINEL, 4, 0], [AI_STATE_HEAP_SENTINEL + 4, 4, AI_STATE_HEAP_BLOCK],
        [AI_STATE_HEAP_ROVER, 4, AI_STATE_HEAP_SENTINEL], [AI_STATE_HEAP_BLOCK, 4, 0x100],
        [AI_STATE_HEAP_BLOCK + 4, 4, AI_STATE_HEAP_SENTINEL], [0x1b734, 4, 0], [0x1c1e0, 4, 0], [0x1b838, 4, 1000],
    );
    array_push(
        $w, [AI_STATE_TARGET + 8, 4, AI_STATE_TARGET_CTL], [0x1b876, 2, 3], [0x1b878, 2, 5], [0x20adc, 4, AI_STATE_TARGET_LIST],
        [FLIGHT_MODEL_OBJ + 0x1c, 4, 5000], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 1400], [FLIGHT_MODEL_CTL + 0x668, 1, 6],
        [AI_STATE_TARGET + 3, 1, 2], [AI_STATE_TARGET + 0x44, 4, 0x25000],
    );
    return ['name' => $name, 'routine' => $routine, 'args' => [FLIGHT_MODEL_CTL], 'writes' => [...$w, ...$extra]];
}

function aiStateTargetAt(int $x, int $y, int $z): array
{
    return [
        [FLIGHT_MODEL_CTL + 0x692, 4, AI_STATE_TARGET], [AI_STATE_TARGET + 0x18, 4, $x & 0xffffffff],
        [AI_STATE_TARGET + 0x1c, 4, $y], [AI_STATE_TARGET + 0x20, 4, $z & 0xffffffff],
    ];
}

/** A target at (x, y, z) whose pose ring (index 10) shows it moving (vx, 0, vz) per frame. */
function aiStatePursuit(int $x, int $y, int $z, int $vx = 0, int $vz = 0, int $heading = 0): array
{
    $w = [
        ...aiStateTargetAt($x, $y, $z), [AI_STATE_TARGET_CTL + 0x612, 2, 10], [AI_STATE_TARGET_CTL + 0x22, 2, $heading],
        [AI_STATE_TARGET_CTL + 0x62a, 4, 4 * 1300],
    ];
    for ($i = 0; $i < 75; ++$i) {
        $k = $i - 10;
        array_push(
            $w, [AI_STATE_TARGET_CTL + 0x36 + $i * 0x14, 4, $x + $k * $vx & 0xffffffff],
            [AI_STATE_TARGET_CTL + 0x3a + $i * 0x14, 4, $y],
            [AI_STATE_TARGET_CTL + 0x3e + $i * 0x14, 4, $z + $k * $vz & 0xffffffff],
        );
    }
    return $w;
}

function aiStateKind(int $k): array
{
    return [[FLIGHT_MODEL_CTL + 0x614, 2, $k]];
}

function aiStateRoute(int $phase, int $speed, int $index, array $points): array
{
    $w = [
        [FLIGHT_MODEL_CTL + 0x616, 4, AI_STATE_ROUTE], [AI_STATE_ROUTE, 2, $phase & 0xffff], [AI_STATE_ROUTE + 2, 2, $speed],
        [AI_STATE_ROUTE + 4, 2, $index], [AI_STATE_ROUTE + 6, 2, count($points)],
    ];
    foreach ($points as $i => [$x, $y, $z]) {
        array_push(
            $w, [AI_STATE_ROUTE + 8 + 12 * $i, 4, $x & 0xffffffff], [AI_STATE_ROUTE + 12 + 12 * $i, 4, $y],
            [AI_STATE_ROUTE + 16 + 12 * $i, 4, $z & 0xffffffff],
        );
    }
    return $w;
}

function aiStateOwn(int $x, int $y, int $z): array
{
    return [[FLIGHT_MODEL_OBJ + 0x18, 4, $x & 0xffffffff], [FLIGHT_MODEL_OBJ + 0x1c, 4, $y], [FLIGHT_MODEL_OBJ + 0x20, 4, $z & 0xffffffff]];
}

/** The aircraft object's template parent: slot 0 turned 0x400 and offset (1000, 2000, 3000). */
function aiStateParentPose(): array
{
    return [
        [FLIGHT_MODEL_OBJ + 0x24, 4, AI_STATE_PARENT], [AI_STATE_PARENT + 0x30, 4, AI_STATE_SLOTS],
        [AI_STATE_SLOTS + 2, 2, 0x400], [AI_STATE_SLOTS + 8, 4, 1000], [AI_STATE_SLOTS + 0xc, 4, 2000],
        [AI_STATE_SLOTS + 0x10, 4, 3000],
    ];
}

/** object_pool = [air base, pad]; the pad has one 'p' quad (plus a non-runway face first). */
function aiStateRunway(array $corners, int $shift = 0): array
{
    $w = [
        [0x1b734, 4, 2], [0x1b5a4, 4, AI_STATE_FACILITY], [0x1b5a8, 4, AI_STATE_PAD],
        [AI_STATE_FACILITY + 8, 4, AI_STATE_FACILITY_CTL], [AI_STATE_FACILITY_CTL + 4, 4, AI_STATE_FACILITY_REC],
        [AI_STATE_FACILITY_REC, 2, 0x13], [AI_STATE_FACILITY + 0xc, 4, 200000], [AI_STATE_FACILITY + 0x18, 4, 0],
        [AI_STATE_FACILITY + 0x1c, 4, 0], [AI_STATE_FACILITY + 0x20, 4, 20000], [AI_STATE_PAD, 1, 2], [AI_STATE_PAD + 0x18, 4, 0],
        [AI_STATE_PAD + 0x20, 4, 0], [AI_STATE_PAD + 0x34, 2, $shift], [AI_STATE_PAD + 0x3a, 2, 2],
        [AI_STATE_PAD + 0x44, 4, AI_STATE_PAD_VERTS], [AI_STATE_PAD + 0x48, 4, AI_STATE_PAD_FACES],
        [AI_STATE_PAD_FACES + 0x14, 2, 4], [AI_STATE_PAD_FACES + 0x16, 1, 0x71],
        [AI_STATE_PAD_FACES + 0x18, 4, AI_STATE_PAD_INDEX], [AI_STATE_PAD_FACES + 0x34, 2, 4],
        [AI_STATE_PAD_FACES + 0x36, 1, 0x70], [AI_STATE_PAD_FACES + 0x38, 4, AI_STATE_PAD_INDEX],
    ];
    foreach ($corners as $i => [$x, $y, $z]) {
        array_push(
            $w, [AI_STATE_PAD_VERTS + 12 * $i, 4, $x & 0xffffffff], [AI_STATE_PAD_VERTS + 4 + 12 * $i, 4, $y & 0xffffffff],
            [AI_STATE_PAD_VERTS + 8 + 12 * $i, 4, $z & 0xffffffff], [AI_STATE_PAD_INDEX + 2 * $i, 2, $i],
        );
    }
    return $w;
}

/** Glide globals as try_begin_landing_approach leaves them: aim (0, 0x43, 0), runway along */
function aiStateGlide(array $ownXyz, int $blend = 0, int $integral = 0, ?array $start = null, array $dirXz = [0, 0x1000]): array
{
    [$sx, $sz] = $start !== null ? $start : [$ownXyz[0], $ownXyz[2]];
    return [
        ...aiStateOwn(...$ownXyz), [FLIGHT_MODEL_CTL + 0x32, 4, AI_STATE_LANDING_GLIDE], [FLIGHT_MODEL_CTL + 0x2e, 4, 10],
        [FLIGHT_MODEL_CTL + 0x679, 1, 0x2d], [0x267bc, 4, 0], [0x267c0, 4, 0x43], [0x267c4, 4, 0],
        [0x267b2, 2, $dirXz[0] & 0xffff], [0x267b6, 2, 0xfdc0], [0x267ba, 2, $dirXz[1] & 0xffff], [0x267ae, 2, 0x11b],
        [0x26798, 4, 0x110d4], [0x267ac, 2, $blend], [0x267a4, 4, 0], [0x267a8, 4, $integral & 0xffffffff],
        [0x267a0, 4, $sx & 0xffffffff], [0x2679c, 4, $sz & 0xffffffff], [0x20b40, 4, 0], [0x1b83c, 2, 0],
    ];
}

function aiStateCases(): iterable
{
    yield aiStateCase('glide: far (> 0xae30), high above the slope', AI_STATE_LANDING_GLIDE, aiStateGlide([300, 9000, -60000]));
    yield aiStateCase('glide: band 0x8e30..0xae30, rise blended', AI_STATE_LANDING_GLIDE, aiStateGlide([-400, 5200, -40500]));
    yield aiStateCase('glide: near, no rise, below 4000 throttle 0', AI_STATE_LANDING_GLIDE, aiStateGlide([150, 900, -12500]));
    yield aiStateCase('glide: below the floor, integral clamped at 0x4b0', AI_STATE_LANDING_GLIDE, aiStateGlide([0, 80, -30000]));
    yield aiStateCase('glide: off the centre line (lateral offset)', AI_STATE_LANDING_GLIDE, aiStateGlide([-6000, 4000, -36000]));
    yield aiStateCase('glide: skewed runway direction', AI_STATE_LANDING_GLIDE, aiStateGlide([9000, 4000, -30000], dirXz: [0x0b50, 0x0b50]));
    yield aiStateCase(
        'glide: blend 1 (with velocity)', AI_STATE_LANDING_GLIDE,
        [
            ...aiStateGlide([200, 4000, -30000], blend: 1, start: [1000, -29000]), [FLIGHT_MODEL_CTL + 8, 4, 20],
            [FLIGHT_MODEL_CTL + 0xc, 4, 0xfffffff8], [FLIGHT_MODEL_CTL + 0x10, 4, 60],
        ],
    );
    yield aiStateCase(
        'glide: blend 2 wraps to 0', AI_STATE_LANDING_GLIDE,
        [...aiStateGlide([200, 4000, -30000], blend: 2), [FLIGHT_MODEL_CTL + 8, 4, 20], [FLIGHT_MODEL_CTL + 0x10, 4, 60]],
    );
    yield aiStateCase(
        'glide: touchdown restores the saved handler', AI_STATE_LANDING_GLIDE,
        [...aiStateGlide([0, 70, -9000]), [FLIGHT_MODEL_CTL + 0x63e, 1, 1]],
    );
    yield aiStateCase('glide: wave-off window, height error', AI_STATE_LANDING_GLIDE, aiStateGlide([0, 6000, -15000]));
    yield aiStateCase(
        'glide: wave-off window, speed error', AI_STATE_LANDING_GLIDE,
        [...aiStateGlide([0, 2600, -16500]), [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 4000]],
    );
    yield aiStateCase(
        'glide: integral 0x4a0 pulled back (below the slope)', AI_STATE_LANDING_GLIDE,
        aiStateGlide([0, 3000, -30000], integral: 0x4a0),
    );
    yield aiStateCase('glide: integral clamped at -0x4b0', AI_STATE_LANDING_GLIDE, aiStateGlide([0, 9000, -30000], integral: -0x4a0));
    yield aiStateCase(
        'glide: type10 tracker object mirrors the target', AI_STATE_LANDING_GLIDE,
        [...aiStateGlide([100, 4000, -30000]), [0x20b40, 4, AI_STATE_TARGET_CTL], [AI_STATE_TARGET_CTL, 4, AI_STATE_TARGET]],
    );
    yield aiStateCase(
        'kind 1: first use builds the patrol (heap, parent pose), climbs', AI_STATE_AI_FLY,
        [...aiStateKind(1), ...aiStateParentPose(), ...aiStateOwn(0, 5000, 0)],
    );
    yield aiStateCase(
        'kind 2: first use, low with the gear lowering', AI_STATE_AI_FLY,
        [...aiStateKind(2), ...aiStateParentPose(), ...aiStateOwn(0, 1000, 0), [FLIGHT_MODEL_CTL + 0x679, 1, 5]],
    );
    yield aiStateCase(
        'kind 5: first use (speed 0xd5c), climb flaps set', AI_STATE_AI_FLY,
        [...aiStateKind(5), ...aiStateOwn(0, 1500, 0), [FLIGHT_MODEL_CTL + 0x67b, 1, 3], [FLIGHT_MODEL_CTL + 0x20, 2, 0x3000]],
    );
    yield aiStateCase(
        'kind 1: patrol leg, steering to the point', AI_STATE_AI_FLY,
        [...aiStateKind(1), ...aiStateRoute(1, 0x9d8, 0, AI_STATE_PATROL), ...aiStateOwn(1000, 5000, 1000)],
    );
    yield aiStateCase(
        'kind 2: patrol point reached, next one pushed out', AI_STATE_AI_FLY,
        [...aiStateKind(2), ...aiStateRoute(1, 0x9d8, 1, AI_STATE_PATROL), ...aiStateOwn(-18000, 5000, 28000)],
    );
    yield aiStateCase(
        'kind 5: last point reached, wraps to 0', AI_STATE_AI_FLY,
        [...aiStateKind(5), ...aiStateRoute(1, 0xd5c, 3, AI_STATE_PATROL), ...aiStateOwn(19000, 8000, -29000)],
    );
    yield aiStateCase(
        'kind 1: low point, aim 0x1000 above the ground', AI_STATE_AI_FLY,
        [...aiStateKind(1), ...aiStateRoute(1, 0x9d8, 2, AI_STATE_PATROL), ...aiStateOwn(0, 3000, 0), [FLIGHT_MODEL_CTL + 0x2e, 4, 1500]],
    );
    yield aiStateCase(
        'kind 4: attack run starts near the fixed point', AI_STATE_AI_FLY,
        [...aiStateKind(4), ...aiStateRoute(1, 0xd5c, 0, AI_STATE_PATROL), ...aiStateOwn(-265459 + 30000, 25000, 2827370)],
    );
    yield aiStateCase(
        'kind 4: attack run not while burning', AI_STATE_AI_FLY,
        [
            ...aiStateKind(4), ...aiStateRoute(1, 0xd5c, 0, AI_STATE_PATROL), ...aiStateOwn(-265459 + 30000, 25000, 2827370),
            [FLIGHT_MODEL_CTL + 0x684, 1, 1],
        ],
    );
    yield aiStateCase(
        'kind 4: attack run too low', AI_STATE_AI_FLY,
        [...aiStateKind(4), ...aiStateRoute(1, 0xd5c, 0, AI_STATE_PATROL), ...aiStateOwn(-265459, 20000, 2827370)],
    );
    yield aiStateCase(
        'kind 4: bomb release waits for the frame', AI_STATE_AI_FLY,
        [
            ...aiStateKind(4), ...aiStateRoute(2, 0xd5c, 0, AI_STATE_PATROL), ...aiStateOwn(0, 9000, 0),
            [FLIGHT_MODEL_CTL + 0x67c, 1, 3], [FLIGHT_MODEL_CTL + 0x6ac, 4, 1001],
        ],
    );
    yield aiStateCase(
        'kind 4: bombs gone -> phase 3', AI_STATE_AI_FLY,
        [...aiStateKind(4), ...aiStateRoute(2, 0xd5c, 0, AI_STATE_PATROL), ...aiStateOwn(0, 9000, 0), [FLIGHT_MODEL_CTL + 0x6ac, 4, 1000]],
    );
    yield aiStateCase(
        'kind 4: bomb phase busy', AI_STATE_AI_FLY,
        [
            ...aiStateKind(4), ...aiStateRoute(2, 0xd5c, 0, AI_STATE_PATROL), ...aiStateOwn(0, 9000, 0),
            [FLIGHT_MODEL_CTL + 0x67c, 1, 3], [FLIGHT_MODEL_CTL + 0x674, 1, 3],
        ],
    );
    yield aiStateCase(
        'kind 4: bomb release roll (rng cursor 0x26024)', AI_STATE_AI_FLY,
        [
            ...aiStateKind(4), ...aiStateRoute(2, 0xd5c, 0, AI_STATE_PATROL), ...aiStateOwn(0, 9000, 0),
            [FLIGHT_MODEL_CTL + 0x67c, 1, 3], [0x26008, 4, 0x26024],
        ],
    );
    yield aiStateCase('kind 3: first use copies the mission route', AI_STATE_AI_FLY, [...aiStateKind(3), ...aiStateOwn(-80000, 1000, 2860000)]);
    yield aiStateCase(
        'kind 3: phase 1 at point 4 -> 2', AI_STATE_AI_FLY,
        [...aiStateKind(3), ...aiStateRoute(1, 0, 4, AI_STATE_MISSION), ...aiStateOwn(0, 30000, 3900000)],
    );
    yield aiStateCase(
        'kind 3: phase 1 en route', AI_STATE_AI_FLY,
        [...aiStateKind(3), ...aiStateRoute(1, 0, 2, AI_STATE_MISSION), ...aiStateOwn(0, 30000, 3500000)],
    );
    yield aiStateCase(
        'kind 3: phase 3 back at point 0, no runway', AI_STATE_AI_FLY,
        [...aiStateKind(3), ...aiStateRoute(3, 0, 7, AI_STATE_MISSION), ...aiStateOwn(-89000, 15000, 2859000)],
    );
    yield aiStateCase(
        'kind 3: phase 3 back at point 0, landing approach', AI_STATE_AI_FLY,
        [
            ...aiStateKind(3), ...aiStateRoute(3, 0, 7, AI_STATE_MISSION), ...aiStateOwn(-89000, 15000, 2859000),
            ...aiStateRunway(array_map(
                static function (array $point): array { [$x, $y, $z] = $point; return [$x - 89000, $y, $z + 2900000]; },
                AI_STATE_STRIP,
            )),
            [AI_STATE_PAD + 0x18, 4, 0], [FLIGHT_MODEL_CTL + 0x67b, 1, 4], [FLIGHT_MODEL_CTL + 0x684, 2, 0x4000],
            [FLIGHT_MODEL_CTL + 0x32, 4, 0x110d4],
        ],
    );
    yield aiStateCase(
        'landing approach: rotated pad, shifted vertices', AI_STATE_AI_FLY,
        [
            ...aiStateKind(3), ...aiStateRoute(3, 0, 7, AI_STATE_MISSION), ...aiStateOwn(-89000, 15000, 2859000),
            ...aiStateRunway(
                array_map(
                    static function (array $point): array { [$x, $y, $z] = $point; return [2 * ($x - 89000), 2 * $y, 2 * ($z + 2880000)]; },
                    AI_STATE_STRIP_ROTATED,
                ),
                1,
            ),
        ],
    );
    yield aiStateCase(
        'landing approach: runway too close', AI_STATE_AI_FLY,
        [
            ...aiStateKind(3), ...aiStateRoute(3, 0, 7, AI_STATE_MISSION), ...aiStateOwn(-89000, 15000, 2859000),
            ...aiStateRunway(array_map(
                static function (array $point): array { [$x, $y, $z] = $point; return [$x - 89000, 14000, $z + 2867000]; },
                AI_STATE_STRIP,
            )),
        ],
    );
    yield aiStateCase(
        'kind 3: phase 4 in host mode 5, type key 2 -> glide', AI_STATE_AI_FLY,
        [
            ...aiStateKind(3), ...aiStateRoute(4, 0, 0, AI_STATE_MISSION), ...aiStateOwn(0, 2000, 0),
            [FLIGHT_MODEL_WORLD + 0x90, 2, 5], [0x1a790, 2, 2],
        ],
    );
    yield aiStateCase(
        'kind 3: phase 5 fast glide', AI_STATE_AI_FLY,
        [...aiStateKind(3), ...aiStateRoute(5, 0, 0, AI_STATE_MISSION), ...aiStateOwn(0, 2000, 0), [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 2000]],
    );
    yield aiStateCase(
        'kind 3: phase 2 bombs gone -> 3', AI_STATE_AI_FLY,
        [...aiStateKind(3), ...aiStateRoute(2, 0, 5, AI_STATE_MISSION), ...aiStateOwn(-130000, 30000, 3900000)],
    );
    yield aiStateCase(
        'kind 3: phase 0 climb', AI_STATE_AI_FLY,
        [...aiStateKind(3), ...aiStateRoute(0, 0, 3, AI_STATE_MISSION), ...aiStateOwn(0, 2500, 0)],
    );
    yield aiStateCase(
        'kind 3: unknown phase chases the player', AI_STATE_AI_FLY,
        [
            ...aiStateKind(3), ...aiStateRoute(9, 0, 3, AI_STATE_MISSION), ...aiStateOwn(0, 2500, 0),
            [0x1b738, 4, AI_STATE_TARGET_CTL], [AI_STATE_TARGET_CTL, 4, AI_STATE_TARGET], [AI_STATE_TARGET + 0x18, 4, 5000],
            [AI_STATE_TARGET + 0x1c, 4, 4000],
        ],
    );
    yield aiStateCase(
        'attack: no ammo drops the target', AI_STATE_AI_ATTACK_OR_FLY,
        [...aiStateTargetAt(100, 5000, 3000), [FLIGHT_MODEL_CTL + 0x682, 2, 1]],
    );
    yield aiStateCase(
        'attack: dead target dropped', AI_STATE_AI_ATTACK_OR_FLY,
        [...aiStateTargetAt(100, 5000, 3000), [AI_STATE_TARGET + 7, 1, 2]],
    );
    yield aiStateCase('attack: no target flies the kind step', AI_STATE_AI_ATTACK_OR_FLY, []);
    yield aiStateCase(
        'pursue: beyond 20000 steers straight', AI_STATE_AI_ATTACK_OR_FLY,
        [...aiStatePursuit(15000, 7000, 18000), [FLIGHT_MODEL_CTL + 0x69a, 1, 2]],
    );
    yield aiStateCase('pursue: ahead at 0x2800, attack', AI_STATE_AI_ATTACK_OR_FLY, aiStatePursuit(300, 5200, 10000, 4, 30));
    yield aiStateCase('pursue: ahead at 0x1800, throttle blend', AI_STATE_AI_ATTACK_OR_FLY, aiStatePursuit(-200, 4900, 6000, 0, 25));
    yield aiStateCase('pursue: close at 0xc00, throttle scaled', AI_STATE_AI_ATTACK_OR_FLY, aiStatePursuit(50, 5050, 3000, 3, 20));
    yield aiStateCase('pursue: very close, throttle 0', AI_STATE_AI_ATTACK_OR_FLY, aiStatePursuit(10, 5000, 1500, 0, 20));
    yield aiStateCase('pursue: dead ahead, guns (+0x676)', AI_STATE_AI_ATTACK_OR_FLY, aiStatePursuit(0, 5000, 4000, 0, 0));
    yield aiStateCase('pursue: far side, attack beyond 0x3000', AI_STATE_AI_ATTACK_OR_FLY, aiStatePursuit(-9000, 6000, 12000, -20, 10));
    yield aiStateCase('pursue: behind, same heading -> manoeuvre', AI_STATE_AI_ATTACK_OR_FLY, aiStatePursuit(500, 5000, -6000, 0, 30));
    yield aiStateCase(
        'pursue: behind, fast, level -> maybe loop', AI_STATE_AI_ATTACK_OR_FLY,
        [...aiStatePursuit(-700, 5100, -5000, 5, 30), [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 3500]],
    );
    yield aiStateCase('pursue: behind, opposite heading -> rng', AI_STATE_AI_ATTACK_OR_FLY, aiStatePursuit(800, 5000, -7000, 0, -30, 0x2000));
    yield aiStateCase(
        'pursue: behind, manoeuvre 4 keeps attacking', AI_STATE_AI_ATTACK_OR_FLY,
        [...aiStatePursuit(800, 5000, -7000, 0, -30, 0x2000), [FLIGHT_MODEL_CTL + 0x69a, 1, 4]],
    );
    yield aiStateCase(
        'manoeuvre 1 phase 0 near waypoint', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 1], [FLIGHT_MODEL_CTL + 0x69c, 4, 300],
            [FLIGHT_MODEL_CTL + 0x6a0, 4, 5000], [FLIGHT_MODEL_CTL + 0x6a4, 4, 200], [FLIGHT_MODEL_CTL + 0x6a8, 4, 100],
        ],
    );
    yield aiStateCase(
        'manoeuvre 1 phase 1 near waypoint -> repick', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 1], [FLIGHT_MODEL_CTL + 0x69b, 1, 1],
            [FLIGHT_MODEL_CTL + 0x69c, 4, 300], [FLIGHT_MODEL_CTL + 0x6a0, 4, 5000], [FLIGHT_MODEL_CTL + 0x6a8, 4, 100],
        ],
    );
    yield aiStateCase(
        'manoeuvre 2 phase 0 within 400', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 2], [FLIGHT_MODEL_CTL + 0x69c, 4, 100],
            [FLIGHT_MODEL_CTL + 0x6a0, 4, 5100], [FLIGHT_MODEL_CTL + 0x6a8, 4, 900],
        ],
    );
    yield aiStateCase(
        'manoeuvre 2 phase 1', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 2], [FLIGHT_MODEL_CTL + 0x69b, 1, 1],
            [FLIGHT_MODEL_CTL + 0x69c, 4, 100], [FLIGHT_MODEL_CTL + 0x6a0, 4, 5000], [FLIGHT_MODEL_CTL + 0x6a8, 4, 900],
            [FLIGHT_MODEL_CTL + 0x22, 2, 0x300],
        ],
    );
    yield aiStateCase(
        'manoeuvre 2 phase 2', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 2], [FLIGHT_MODEL_CTL + 0x69b, 1, 2],
            [FLIGHT_MODEL_CTL + 0x6a0, 4, 5000], [FLIGHT_MODEL_CTL + 0x6a4, 4, 300], [FLIGHT_MODEL_CTL + 0x6a8, 4, 900],
        ],
    );
    yield aiStateCase(
        'manoeuvre 3 phase 0', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 3], [FLIGHT_MODEL_CTL + 0x69c, 4, 1000],
            [FLIGHT_MODEL_CTL + 0x6a0, 4, 5000], [FLIGHT_MODEL_CTL + 0x6a8, 4, 10], [FLIGHT_MODEL_CTL + 0x22, 2, 0x34],
        ],
    );
    yield aiStateCase(
        'manoeuvre 3 phase 1', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 3], [FLIGHT_MODEL_CTL + 0x69b, 1, 1],
            [FLIGHT_MODEL_CTL + 0x6a0, 4, 6000], [FLIGHT_MODEL_CTL + 0x6a8, 4, 10],
        ],
    );
    yield aiStateCase(
        'manoeuvre 3 phase 2', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 3], [FLIGHT_MODEL_CTL + 0x69b, 1, 2],
            [FLIGHT_MODEL_CTL + 0x6a0, 4, 5000], [FLIGHT_MODEL_CTL + 0x6a8, 4, 10],
        ],
    );
    yield aiStateCase(
        'manoeuvre 2 waypoint far: keeps flying to it', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 2], [FLIGHT_MODEL_CTL + 0x69c, 4, 3000],
            [FLIGHT_MODEL_CTL + 0x6a0, 4, 5000], [FLIGHT_MODEL_CTL + 0x6a8, 4, 4000],
        ],
    );
    yield aiStateCase(
        'manoeuvre 2 waypoint receding past best', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 2], [FLIGHT_MODEL_CTL + 0x69c, 4, 1500],
            [FLIGHT_MODEL_CTL + 0x6a0, 4, 5000], [FLIGHT_MODEL_CTL + 0x6a8, 4, 1400],
        ],
    );
    yield aiStateCase(
        'manoeuvre 2 waypoint closing (not past best)', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 2], [FLIGHT_MODEL_CTL + 0x69c, 4, 1500],
            [FLIGHT_MODEL_CTL + 0x6a0, 4, 5000], [FLIGHT_MODEL_CTL + 0x6a8, 4, 1600],
        ],
    );
    yield aiStateCase(
        'manoeuvre 3 phase 0 (pitched 0x100)', AI_STATE_AI_ATTACK_OR_FLY,
        [
            ...aiStatePursuit(500, 5000, -6000, 0, 30), [FLIGHT_MODEL_CTL + 0x69a, 1, 3], [FLIGHT_MODEL_CTL + 0x6a0, 4, 5000],
            [FLIGHT_MODEL_CTL + 0x6a8, 4, 10], [FLIGHT_MODEL_CTL + 0x20, 2, 0x100],
        ],
    );
    yield aiStateCase(
        'manoeuvre 4 ends on rng & 0x1f == 0 (rng cursor 0x2603c)', AI_STATE_AI_ATTACK_OR_FLY,
        [...aiStatePursuit(-800, 5000, -7000, 0, -30, 0x2100), [FLIGHT_MODEL_CTL + 0x69a, 1, 4], [0x26008, 4, 0x2603c]],
    );
    yield aiStateCase(
        'other-type lag 0x1b878 (record key 2)', AI_STATE_AI_ATTACK_OR_FLY,
        [...aiStatePursuit(300, 5200, 10000, 4, 30), [0x1a790, 2, 2]],
    );
    yield aiStateCase('ai_fly: kind 0 flies update_aircraft_entity', AI_STATE_AI_FLY, []);
    yield aiStateCase('ai_fly_bomber: kind 0 flies update_aircraft_entity', AI_STATE_AI_FLY_BOMBER, [[FLIGHT_MODEL_CTL + 0x662, 2, 80]]);
    yield aiStateCase('dive: near target, aims at its height', AI_STATE_AI_DIVE_AT_TARGET, aiStateTargetAt(20000, 1500, -15000));
    yield aiStateCase('dive: far target, aims at 40000', AI_STATE_AI_DIVE_AT_TARGET, aiStateTargetAt(-60000, 1500, 30000));
    yield aiStateCase(
        'dive: dead target released, ammo -> 0x110d4', AI_STATE_AI_DIVE_AT_TARGET,
        [...aiStateTargetAt(100, 0, 100), [AI_STATE_TARGET + 7, 1, 2]],
    );
    yield aiStateCase(
        'dive: target without vertices, no ammo -> 0x11162', AI_STATE_AI_DIVE_AT_TARGET,
        [...aiStateTargetAt(100, 0, 100), [AI_STATE_TARGET + 0x44, 4, 0], [FLIGHT_MODEL_CTL + 0x682, 2, 2]],
    );
    yield aiStateCase('dive: no target, host mode 0 -> state reset', AI_STATE_AI_DIVE_AT_TARGET, []);
    yield aiStateCase('dive: no target, host mode 7, empty list -> flies on', AI_STATE_AI_DIVE_AT_TARGET, [[FLIGHT_MODEL_WORLD + 0x90, 2, 7]]);
    yield aiStateCase(
        'dive: no target, host mode 7, list busy -> state reset', AI_STATE_AI_DIVE_AT_TARGET,
        [[FLIGHT_MODEL_WORLD + 0x90, 2, 7], [AI_STATE_TARGET_LIST + 4, 2, 3]],
    );
    yield aiStateCase('bombing: no bombs -> released', AI_STATE_AI_BOMBING_RUN, aiStateTargetAt(1000, 0, 1000));
    yield aiStateCase('bombing: no target -> state reset', AI_STATE_AI_BOMBING_RUN, [[FLIGHT_MODEL_CTL + 0x67c, 1, 4]]);
    yield aiStateCase(
        'bombing stage 0: far, heads in at 30000', AI_STATE_AI_BOMBING_RUN,
        [...aiStateTargetAt(70000, 300, 0), [FLIGHT_MODEL_CTL + 0x67c, 1, 4]],
    );
    yield aiStateCase(
        'bombing stage 0: near and high -> stage 1', AI_STATE_AI_BOMBING_RUN,
        [...aiStateTargetAt(30000, 300, 0), [FLIGHT_MODEL_CTL + 0x67c, 1, 4], [FLIGHT_MODEL_OBJ + 0x1c, 4, 26000]],
    );
    yield aiStateCase(
        'bombing stage 0: near but low', AI_STATE_AI_BOMBING_RUN,
        [...aiStateTargetAt(30000, 300, 0), [FLIGHT_MODEL_CTL + 0x67c, 1, 4], [FLIGHT_MODEL_OBJ + 0x1c, 4, 24999]],
    );
    yield aiStateCase(
        'bombing stage 1: diving above 5000', AI_STATE_AI_BOMBING_RUN,
        [
            ...aiStateTargetAt(8000, 300, 2000), [FLIGHT_MODEL_CTL + 0x67c, 1, 4], [FLIGHT_MODEL_CTL + 0x675, 1, 1],
            [FLIGHT_MODEL_OBJ + 0x1c, 4, 9000], [FLIGHT_MODEL_CTL + 0x2e, 4, 77],
        ],
    );
    yield aiStateCase(
        'bombing stage 1: below 5000 arms the bombs', AI_STATE_AI_BOMBING_RUN,
        [
            ...aiStateTargetAt(3000, 300, 1000), [FLIGHT_MODEL_CTL + 0x67c, 1, 4], [FLIGHT_MODEL_CTL + 0x675, 1, 1],
            [FLIGHT_MODEL_OBJ + 0x1c, 4, 4999],
        ],
    );
    yield aiStateCase(
        'bombing stage 2: pulling out near', AI_STATE_AI_BOMBING_RUN,
        [
            ...aiStateTargetAt(3000, 300, 1000), [FLIGHT_MODEL_CTL + 0x67c, 1, 4], [FLIGHT_MODEL_CTL + 0x675, 1, 2],
            [FLIGHT_MODEL_CTL + 8, 4, 0xfffffff0], [FLIGHT_MODEL_CTL + 0x10, 4, 12],
        ],
    );
    yield aiStateCase(
        'bombing stage 2: past 45000 resets and releases', AI_STATE_AI_BOMBING_RUN,
        [
            ...aiStateTargetAt(-50000, 300, 1000), [FLIGHT_MODEL_CTL + 0x67c, 1, 4], [FLIGHT_MODEL_CTL + 0x675, 1, 2],
            [FLIGHT_MODEL_CTL + 8, 4, 30], [FLIGHT_MODEL_CTL + 0x10, 4, 5],
        ],
    );
    yield aiStateCase(
        'bombing stage 3: no stage flies the kind step', AI_STATE_AI_BOMBING_RUN,
        [...aiStateTargetAt(3000, 300, 1000), [FLIGHT_MODEL_CTL + 0x67c, 1, 4], [FLIGHT_MODEL_CTL + 0x675, 1, 3]],
    );
}

try {
    $output = overlayFixtureOutput($argv, 'ai_state');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(
        aiStateCases(),
        namedLogs: [
            'spawn_weapon_entity' => [AI_STATE_SPAWN_WEAPON_ENTITY, AI_STATE_ARGS_WEAPON, 8],
            'spawn_ordnance_oriented' => [AI_STATE_SPAWN_ORDNANCE_ORIENTED, AI_STATE_ARGS_ORDNANCE, 9],
        ],
    );
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
