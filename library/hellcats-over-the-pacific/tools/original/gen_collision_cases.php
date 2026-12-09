<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';

const COLLISION_PROXIMITY = 0x13e2e;
const COLLISION_PLAYER_PROX = 0x13e8e;
const COLLISION_CREATE_REC = 0x135c8;
const COLLISION_PLAYER_CONTACT = 0x1427c;
const COLLISION_POINT_IN_FACE = 0x1344c;
const COLLISION_OBJECT_COLLISION = 0x13ec0;
const COLLISION_METHODS = [
    COLLISION_PROXIMITY => 'test_proximity_collision',
    COLLISION_PLAYER_PROX => 'test_player_vs_type0e_proximity',
    COLLISION_CREATE_REC => 'create_shape_contact_record',
    COLLISION_PLAYER_CONTACT => 'handle_player_contact',
    COLLISION_POINT_IN_FACE => 'point_in_face_by_axis',
    COLLISION_OBJECT_COLLISION => 'test_object_collision',
];
const COLLISION_HANDLER = 0x3f400;
const COLLISION_CALL_LOGS = [[COLLISION_HANDLER, 0x3f500, 3]];
const COLLISION_DEFS = 0x26800;
const COLLISION_A = OVERLAY_OBJECTS;
const COLLISION_B = OVERLAY_OBJECTS + 0x80;
const COLLISION_FIELD = [
    'x' => [0x18, 4],
    'y' => [0x1c, 4],
    'z' => [0x20, 4],
    'radius' => [0x14, 4],
    'metric' => [0x10, 4],
    'flags' => [4, 4],
    'b5' => [5, 1],
    'b6' => [6, 1],
    'shift' => [0x34, 2],
    'kind' => [0, 1],
];

function collisionSetup(): OverlayHeapSetup
{
    $setup = new OverlayHeapSetup();
    foreach (COLLISION_CALL_LOGS as $log) {
        $setup->write($log[1] - 4, 4, 0);
        $setup->write($log[1], 4, 0);
    }
    for ($addr = 0x1bdbc; $addr < 0x1bdbc + 0x400; $addr += 4) {
        $setup->write($addr, 4, 0);
    }
    for ($addr = COLLISION_DEFS; $addr < COLLISION_DEFS + 0x100; $addr += 4) {
        $setup->write($addr, 4, 0);
    }
    $setup->write(0x1d858, 2, 1);
    $setup->write(0x1b738, 4, 0);

    return $setup;
}

/** An object with a controller whose definition has type `type_word` (and the logged handler). */
function collisionObj(OverlayHeapSetup $setup, int $base, int $ctl, int $typeWord, bool $handler, array $fields = []): void
{
    $d = COLLISION_DEFS + intdiv(0x20 * ($ctl - OVERLAY_CONTROLLERS), 0x40);
    $setup->write($base + 8, 4, $ctl);
    $setup->write($ctl, 4, $base);
    $setup->write($ctl + 4, 4, $d);
    $setup->write($d, 2, $typeWord);
    if ($handler) {
        $setup->write($d + 0x12, 4, COLLISION_HANDLER);
    }
    foreach ($fields as $name => $value) {
        [$off, $size] = COLLISION_FIELD[$name];
        $setup->write($base + $off, $size, $value);
    }
}

/** Shape b: a 2000-square plate in y = 0 (4 vertices), `faces` faces over it, each with a normal */
function collisionPlate(OverlayHeapSetup $setup, int $base, int $faces = 1): void
{
    $verts = $setup->allocate(12 * (4 + $faces));
    foreach ([[-1000, 0, -1000], [1000, 0, -1000], [1000, 0, 1000], [-1000, 0, 1000]] as $i => [$x, $y, $z]) {
        foreach ([$x, $y, $z] as $j => $v) {
            $setup->write($verts + 12 * $i + 4 * $j, 4, $v);
        }
    }
    for ($f = 0; $f < $faces; ++$f) {
        foreach ([-1000, 100 + 50 * $f, -1000] as $j => $v) {
            $setup->write($verts + 12 * (4 + $f) + 4 * $j, 4, $v);
        }
    }
    $table = $setup->allocate(0x20 * $faces);
    for ($f = 0; $f < $faces; ++$f) {
        $idx = $setup->allocate(8);
        for ($k = 0; $k < 4; ++$k) {
            $setup->write($idx + 2 * $k, 2, $k);
        }
        $setup->write($table + 0x20 * $f + 0x14, 2, 4);
        $setup->write($table + 0x20 * $f + 0x18, 4, $idx);
        $setup->write($table + 0x20 * $f + 0x1c, 4, $f !== 1 ? 100 : 0xffffff00);
    }
    $setup->write($base + 0x44, 4, $verts);
    $setup->write($base + 0x48, 4, $table);
    $setup->write($base + 0x36, 2, 4);
    $setup->write($base + 0x3a, 2, $faces);
}

function collisionExistingRecord(OverlayHeapSetup $setup, int $sides): int
{
    $rec = $setup->call(COLLISION_CREATE_REC, [COLLISION_A, COLLISION_B]) & 0xffffffff;
    $count = $setup->read($rec + 0xa, 2);
    for ($k = 0; $k < $count; ++$k) {
        $setup->write($rec + 0x10 + 2 * $count + 2 * $k, 2, $sides);
    }

    return $rec;
}

function collisionCase(string $name, int $routine, array $args, OverlayHeapSetup $setup, bool $withD0 = false): array
{
    return [
        'name' => $name,
        'routine' => $routine,
        'method' => COLLISION_METHODS[$routine],
        'args' => $args,
        'writes' => $setup->writes(),
        'recordD0' => $withD0,
    ];
}

function collisionBuildCases(): array
{
    $cases = [];
    foreach ([
        ['both flagged and close: dispatch', 0x100000, 0x100000, 500],
        ['both flagged, far apart', 0x100000, 0x100000, 9000],
        ['only one flagged', 0x100000, 0, 500],
    ] as [$name, $fa, $fb, $ax]) {
        $setup = collisionSetup();
        collisionObj($setup, COLLISION_A, OVERLAY_CONTROLLERS, 2, false, ['x' => $ax, 'radius' => 600, 'flags' => $fa]);
        collisionObj($setup, COLLISION_B, OVERLAY_CONTROLLERS + 0x40, 0x17, true, ['radius' => 100, 'flags' => $fb]);
        $cases[] = collisionCase("proximity: {$name}", COLLISION_PROXIMITY, [COLLISION_A, COLLISION_B], $setup);
    }
    foreach ([
        ['player against type 0xe', true, 0xe],
        ['player against type 2', true, 2],
        ['not the player', false, 0xe],
    ] as [$name, $player, $typeB]) {
        $setup = collisionSetup();
        collisionObj($setup, COLLISION_A, OVERLAY_CONTROLLERS, 1, false, ['x' => 300, 'radius' => 600, 'flags' => 0x100000]);
        collisionObj($setup, COLLISION_B, OVERLAY_CONTROLLERS + 0x40, $typeB, true, ['radius' => 100, 'flags' => 0x100000]);
        if ($player) {
            $setup->write(0x1b738, 4, OVERLAY_CONTROLLERS);
        }
        $cases[] = collisionCase("player vs 0xe: {$name}", COLLISION_PLAYER_PROX, [COLLISION_A, COLLISION_B], $setup);
    }
    $setup = collisionSetup();
    collisionObj($setup, COLLISION_A, OVERLAY_CONTROLLERS, 1, false, ['radius' => 300]);
    collisionObj($setup, COLLISION_B, OVERLAY_CONTROLLERS + 0x40, 0x17, false, ['radius' => 900, 'shift' => 1]);
    collisionPlate($setup, COLLISION_B, 3);
    $cases[] = collisionCase(
        'create contact record: 3 faces (one too small), shift 1',
        COLLISION_CREATE_REC,
        [COLLISION_A, COLLISION_B],
        $setup,
        true,
    );
    foreach ([['new record, hook', []], ['too far', ['x' => 90000]]] as [$name, $extra]) {
        $setup = collisionSetup();
        collisionObj($setup, COLLISION_A, OVERLAY_CONTROLLERS, 1, false, ['radius' => 300, ...array_intersect_key($extra, ['x' => true])]);
        collisionObj($setup, COLLISION_B, OVERLAY_CONTROLLERS + 0x40, 0x17, true, ['radius' => 900, 'b6' => ($extra['b6'] ?? 0x40)]);
        collisionPlate($setup, COLLISION_B);
        $setup->write(0x1b738, 4, OVERLAY_CONTROLLERS);
        $cases[] = collisionCase("player contact: {$name}", COLLISION_PLAYER_CONTACT, [COLLISION_A, COLLISION_B], $setup);
    }
    $setup = collisionSetup();
    collisionObj($setup, COLLISION_A, OVERLAY_CONTROLLERS, 1, false, ['radius' => 300]);
    collisionObj($setup, COLLISION_B, OVERLAY_CONTROLLERS + 0x40, 0x17, true, ['radius' => 900, 'b6' => 0x40]);
    collisionPlate($setup, COLLISION_B);
    $setup->write(0x1b738, 4, OVERLAY_CONTROLLERS);
    collisionExistingRecord($setup, 0);
    $cases[] = collisionCase('player contact: existing record, hook', COLLISION_PLAYER_CONTACT, [COLLISION_A, COLLISION_B], $setup);
    foreach ([
        ['old record, crossing inside: dispatch', [100, -50, 200], 0],
        ['old record, crossing outside the face', [1500, -50, 200], 0],
        ['old record, same side', [100, -50, 200], 1],
        ['old record, above the plate', [100, 50, 200], 1],
    ] as [$name, $pos, $sides]) {
        $setup = collisionSetup();
        collisionObj($setup, COLLISION_A, OVERLAY_CONTROLLERS, 1, true, ['x' => $pos[0], 'y' => $pos[1], 'z' => $pos[2], 'radius' => 300]);
        collisionObj($setup, COLLISION_B, OVERLAY_CONTROLLERS + 0x40, 0x17, false, ['radius' => 2000]);
        collisionPlate($setup, COLLISION_B);
        collisionExistingRecord($setup, $sides);
        $cases[] = collisionCase("object collision: {$name}", COLLISION_OBJECT_COLLISION, [COLLISION_A, COLLISION_B], $setup);
    }
    foreach ([['new record, hook (sides stored)', 0x40, 1], ['frozen (+5 bit 0)', 0x40, 1]] as [$name, $b6, $aType]) {
        $setup = collisionSetup();
        collisionObj(
            $setup,
            COLLISION_A,
            OVERLAY_CONTROLLERS,
            $aType,
            true,
            ['x' => 100, 'y' => -50, 'z' => 200, 'radius' => 300, 'b5' => str_contains($name, 'frozen') ? 1 : 0],
        );
        collisionObj($setup, COLLISION_B, OVERLAY_CONTROLLERS + 0x40, 0x17, true, ['radius' => 900, 'b6' => $b6]);
        collisionPlate($setup, COLLISION_B);
        $cases[] = collisionCase("object collision: {$name}", COLLISION_OBJECT_COLLISION, [COLLISION_A, COLLISION_B], $setup);
    }
    $setup = collisionSetup();
    collisionObj($setup, COLLISION_A, OVERLAY_CONTROLLERS, 1, false, ['x' => 100, 'y' => -50, 'z' => 200, 'radius' => 300]);
    collisionObj($setup, COLLISION_B, OVERLAY_CONTROLLERS + 0x40, 0x17, false, ['radius' => 900]);
    collisionPlate($setup, COLLISION_B);
    $rec = collisionExistingRecord($setup, 0);
    $face = $setup->read(COLLISION_B + 0x48, 4);
    foreach ([0, 1, 2, 3] as $axis) {
        $cases[] = collisionCase(
            "point in face, axis {$axis}",
            COLLISION_POINT_IN_FACE,
            [$rec, COLLISION_A, COLLISION_B, $face, 0, 0, 0, 0, $axis],
            $setup,
            true,
        );
    }

    return $cases;
}

try {
    $output = overlayFixtureOutput($argv, 'collision');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(collisionBuildCases(), callLogs: COLLISION_CALL_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases'], includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
