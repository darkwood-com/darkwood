<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';

const TERRAIN_CREATE_FRACTAL = 0x1381c;
const TERRAIN_HEIGHT_AT = 0x13960;
const TERRAIN_CONTACT = 0x14178;
const TERRAIN_COLLISION = 0x13cbc;
const TERRAIN_LIFT = 0x14810;
const TERRAIN_METHODS = [
    TERRAIN_CREATE_FRACTAL => 'create_fractal_contact_record',
    TERRAIN_HEIGHT_AT => 'fractal_height_at',
    TERRAIN_CONTACT => 'handle_terrain_contact',
    TERRAIN_COLLISION => 'test_terrain_collision',
    TERRAIN_LIFT => 'lift_object_onto_terrain',
];
const TERRAIN_HANDLER = 0x3f400;
const TERRAIN_CALL_LOGS = [[TERRAIN_HANDLER, 0x3f500, 3]];
const TERRAIN_DEF_A = 0x26c00;
const TERRAIN_A = OVERLAY_OBJECTS;
const TERRAIN_B = OVERLAY_OBJECTS + 0x80;
const TERRAIN_PARENT = 0x26800;
const TERRAIN_SCENE = 0x26900;
const TERRAIN_PARTS = 0x26a00;
const TERRAIN_TEMPLATES = 0x27000;
const TERRAIN_CHANGED = 0x26f00;
const TERRAIN_SMALL_BLOCKS = 0x2e000;

function prepareTerrainCase(OverlayHeapSetup $setup, int $angle = 0, array $aPos = [1000, 500, 2000]): void
{
    for ($addr = 0x1bdbc; $addr < 0x1bdbc + 0x400; $addr += 4) {
        $setup->write($addr, 4, 0);
    }
    foreach ([
        [TERRAIN_PARENT, TERRAIN_PARENT + 0x40],
        [TERRAIN_SCENE, TERRAIN_SCENE + 0x80],
        [TERRAIN_PARTS, TERRAIN_PARTS + 0x40],
        [TERRAIN_TEMPLATES, TERRAIN_TEMPLATES + 0x100],
        [TERRAIN_CHANGED, TERRAIN_CHANGED + 4],
    ] as [$start, $end]) {
        for ($addr = $start; $addr < $end; $addr += 4) {
            $setup->write($addr, 4, 0);
        }
    }
    $setup->write(0x1b5a0, 4, 0x23000);
    $setup->write(0x23000 + 0x8c, 4, TERRAIN_TEMPLATES);
    $setup->write(0x1b870, 2, 0);
    // object a (with a controller), object b (the terrain, 6 vertices of which 2 face centres)
    $setup->write(TERRAIN_A + 8, 4, OVERLAY_CONTROLLERS);
    $setup->write(OVERLAY_CONTROLLERS, 4, TERRAIN_A);
    foreach ([0x18, 0x1c, 0x20] as $axis => $off) {
        $v = $aPos[$axis];
        $setup->write(TERRAIN_A + $off, 4, $v);
    }
    $setup->write(TERRAIN_A + 0x14, 4, 0x8000);
    $setup->write(TERRAIN_B + 0x14, 4, 0x10000);
    $setup->write(TERRAIN_B + 0x24, 4, TERRAIN_PARENT);
    $setup->write(TERRAIN_B + 1, 1, 2);
    $setup->write(TERRAIN_B + 2, 1, 1);
    $setup->write(TERRAIN_PARENT + 0x28, 4, TERRAIN_SCENE);
    $setup->write(TERRAIN_PARENT + 0x30, 4, TERRAIN_PARTS);
    $setup->write(TERRAIN_PARTS + 0x18 + 4, 2, $angle);
    $setup->write(TERRAIN_SCENE + 0x2e + 2 * 0x18, 4, 0x10);
    $setup->write(TERRAIN_B + 0x36, 2, 6);
    $setup->write(TERRAIN_B + 0x38, 2, 2);
    $base = TERRAIN_TEMPLATES + 0x10 + 0x22;
    foreach ([...array_fill(0, 4, [0, 0, 0]), ...[[26400, 0, 40000], [26400, 0, 60000]]] as $i => [$x, $y, $z]) {
        foreach ([$x, $y, $z] as $j => $v) {
            $setup->write($base + 12 * $i + 4 * $j, 4, $v & 0xffffffff);
        }
    }
    $verts = $setup->allocate(12 * 8);
    foreach ([
        [-400, 100, -800],
        [800, 300, 0],
        [0, 200, 900],
        [300, 0, 300],
        [0, 0, 0],
        [0, 0, 0],
        [-400 + 30, 100 + 200, -800 - 40],
        [-400 - 20, 100 + 150, -800 + 10],
    ] as $i => [$x, $y, $z]) {
        foreach ([$x, $y, $z] as $j => $v) {
            $setup->write($verts + 12 * $i + 4 * $j, 4, $v & 0xffffffff);
        }
    }
    $faces = $setup->allocate(0x40);
    foreach ([1, 2] as $f => $first) {
        $idx = $setup->allocate(8);
        $setup->write($idx, 2, $first);
        $setup->write($faces + 0x20 * $f + 0x18, 4, $idx);
    }
    $setup->write(TERRAIN_B + 0x44, 4, $verts);
    $setup->write(TERRAIN_B + 0x48, 4, $faces);
}

function terrainCase(string $name, int $routine, array $args, OverlayHeapSetup $setup, bool $withD0 = false): array
{
    return [
        'name' => $name,
        'routine' => $routine,
        'method' => TERRAIN_METHODS[$routine],
        'args' => $args,
        'writes' => $setup->writes(),
        'recordD0' => $withD0,
    ];
}

function terrainBuild(): array
{
    $cases = [];
    foreach ([['unrotated', 0], ['rotated 0x0800', 0x0800]] as [$name, $angle]) {
        $setup = new OverlayHeapSetup();
        prepareTerrainCase($setup, $angle);
        $cases[] = terrainCase("create fractal record: {$name}", TERRAIN_CREATE_FRACTAL, [TERRAIN_A, TERRAIN_B], $setup, true);
    }
    foreach ([
        ['new record, unrotated', 0, [1000, 500, 2000]],
        ['new record, rotated', 0x0800, [1000, 500, 2000]],
        ['point in the other triangle', 0, [9000, 500, 1000]],
        ['negative cell', 0, [-50000, 500, -30000]],
    ] as [$name, $angle, $pos]) {
        $setup = new OverlayHeapSetup();
        prepareTerrainCase($setup, $angle, $pos);
        $cases[] = terrainCase("terrain contact: {$name}", TERRAIN_CONTACT, [TERRAIN_A, TERRAIN_B], $setup);
    }
    $setup = new OverlayHeapSetup();
    prepareTerrainCase($setup);
    $setup->call(TERRAIN_CONTACT, [TERRAIN_A, TERRAIN_B]);
    $setup->write(TERRAIN_A + 0x18, 4, 1300);
    $cases[] = terrainCase('terrain contact: cached cell (second call)', TERRAIN_CONTACT, [TERRAIN_A, TERRAIN_B], $setup);
    $setup = new OverlayHeapSetup();
    prepareTerrainCase($setup);
    $setup->write(0x1b870, 2, 1);
    $cases[] = terrainCase('terrain contact: during a replay (surface byte kept)', TERRAIN_CONTACT, [TERRAIN_A, TERRAIN_B], $setup);
    $setup = new OverlayHeapSetup();
    prepareTerrainCase($setup);
    $setup->write(TERRAIN_B + 6, 1, 2);
    $setup->write(TERRAIN_A + 0x2c, 4, 0x12345);
    $cases[] = terrainCase('terrain contact: terrain while holding a reference, no record', TERRAIN_CONTACT, [TERRAIN_A, TERRAIN_B], $setup);
    $setup = new OverlayHeapSetup();
    prepareTerrainCase($setup);
    $setup->write(TERRAIN_A + 8, 4, 0);
    $cases[] = terrainCase('terrain contact: no controller', TERRAIN_CONTACT, [TERRAIN_A, TERRAIN_B], $setup);
    $setup = new OverlayHeapSetup();
    prepareTerrainCase($setup);
    $rec = $setup->call(TERRAIN_CREATE_FRACTAL, [TERRAIN_A, TERRAIN_B]) & 0xffffffff;
    foreach ([
        ['first cell', 250, 250],
        ['same cell, other triangle', 1500, 100],
        ['far cell', -9000, 12000],
        ['same cell again', 260, 240],
    ] as [$name, $x, $z]) {
        $cases[] = terrainCase("height at {$name}", TERRAIN_HEIGHT_AT, [$rec, $x & 0xffffffff, $z & 0xffffffff, TERRAIN_CHANGED], $setup, true);
        $setup->call(TERRAIN_HEIGHT_AT, [$rec, $x & 0xffffffff, $z & 0xffffffff, TERRAIN_CHANGED]);
    }
    foreach ([
        ['below the ground: lifted, support point, collision', [1000, -400, 2000], []],
        ['above the ground: support point only', [1000, 9000, 2000], []],
        ['frozen vertices (+5 bit 4) and settled (+5 bit 3)', [1000, -400, 2000], ['b5' => 0x18]],
        ['out of range', [0x40000, 0, 0], []],
        ['rotated terrain', [1000, -400, 2000], ['angle' => 0x0800]],
    ] as [$name, $pos, $extra]) {
        $setup = new OverlayHeapSetup();
        prepareTerrainCase($setup, ($extra['angle'] ?? 0), $pos);
        terrainLiftedObject($setup, ($extra['b5'] ?? 0));
        $cases[] = terrainCase("terrain collision: {$name}", TERRAIN_COLLISION, [TERRAIN_A, TERRAIN_B], $setup);
    }
    $setup = new OverlayHeapSetup();
    prepareTerrainCase($setup, 0, [1000, -400, 2000]);
    terrainLiftedObject($setup, 0);
    $setup->call(TERRAIN_COLLISION, [TERRAIN_A, TERRAIN_B], [TERRAIN_HANDLER => fixtureCallLog(0x3f500, 3)]);
    $setup->write(TERRAIN_A + 0x18, 4, 40000);
    $setup->write(TERRAIN_A + 0x2c, 4, 0);
    $cases[] = terrainCase('terrain collision: second call further along x', TERRAIN_COLLISION, [TERRAIN_A, TERRAIN_B], $setup);
    $setup = new OverlayHeapSetup();
    prepareTerrainCase($setup, 0, [1000, -400, 2000]);
    terrainLiftedObject($setup, 0);
    $rec = $setup->call(TERRAIN_CREATE_FRACTAL, [TERRAIN_A, TERRAIN_B]) & 0xffffffff;
    $setup->write(0x20b48, 4, $rec + 0x30);
    $setup->write($rec + 0x34, 2, 0);
    $setup->write($rec + 0x20, 2, 1);
    foreach ([-2000, 2000, -3000, 3000] as $k => $v) {
        $setup->write($rec + 0x18 + 2 * $k, 2, $v & 0xffff);
    }
    $cases[] = terrainCase(
        'lift: no usable plane, cell-corner support, triangle 1',
        TERRAIN_LIFT,
        [$rec, 60, 100, TERRAIN_A, TERRAIN_B],
        $setup,
        true,
    );
    $setup->write($rec + 0x20, 2, 0);
    $cases[] = terrainCase(
        'lift: no usable plane, triangle 0, object below',
        TERRAIN_LIFT,
        [$rec, 300, 0xffffff00, TERRAIN_A, TERRAIN_B],
        $setup,
        true,
    );

    return $cases;
}

/** Object a gets a definition with the logged collision handler, a mesh to lift and two faces. */
function terrainLiftedObject(OverlayHeapSetup $setup, int $b5): void
{
    for ($k = 0; $k < 24; ++$k) {
        $block = TERRAIN_SMALL_BLOCKS + 0x20 * $k;
        $setup->write($block, 4, $k < 23 ? $block + 0x20 : 0);
        for ($off = 4; $off < 0x20; $off += 4) {
            $setup->write($block + $off, 4, 0);
        }
    }
    $setup->write(0x20c78, 4, TERRAIN_SMALL_BLOCKS);
    $setup->write(OVERLAY_CONTROLLERS + 4, 4, TERRAIN_DEF_A);
    $setup->write(TERRAIN_DEF_A, 2, 1);
    $setup->write(TERRAIN_DEF_A + 0x12, 4, TERRAIN_HANDLER);
    foreach (TERRAIN_CALL_LOGS as $log) {
        $setup->write($log[1] - 4, 4, 0);
        $setup->write($log[1], 4, 0);
    }
    $verts = $setup->allocate(12 * 3);
    for ($k = 0; $k < 9; ++$k) {
        $setup->write($verts + 4 * $k, 4, 100 * $k - 300 & 0xffffffff);
    }
    $faces = $setup->allocate(0x40);
    $setup->write($faces + 0x1c, 4, 500);
    $setup->write($faces + 0x3c, 4, 700);
    $setup->write(TERRAIN_A + 0x44, 4, $verts);
    $setup->write(TERRAIN_A + 0x48, 4, $faces);
    $setup->write(TERRAIN_A + 0x36, 2, 1);
    $setup->write(TERRAIN_A + 0x3a, 2, 2);
    $setup->write(TERRAIN_A + 0x34, 2, 1);
    $setup->write(TERRAIN_A + 5, 1, $b5);
    $setup->write(TERRAIN_A + 0xc, 4, 50000);
    $setup->write(TERRAIN_B + 0x2c, 4, 0);
}

try {
    $output = overlayFixtureOutput($argv, 'terrain');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(terrainBuild(), callLogs: TERRAIN_CALL_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases'], includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
