<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const POINT_IN_XY = 0x12fb2;
const PROJECT_YZ = 0x13248;
const OVER_FACE_XZ = 0x132a8;
const VERTICES = 0x24000;
const INDICES = 0x24200;
const MODEL = 0x24300;
const MODEL_VERTICES = 0x24400;
const FACE = 0x24500;
const OUT = 0x24600;
const RECORD = 0x24700;
const OBJECT = 0x24800;

function indexWrites(array $order): array
{
    $writes = [];
    foreach ($order as $index => $vertex) {
        $writes[] = [INDICES + 2 * $index, 2, $vertex];
    }

    return $writes;
}

function polygonWrites(array $points, array $order): array
{
    $writes = [];
    foreach ($points as $index => [$x, $y]) {
        $address = VERTICES + 12 * $index;
        array_push($writes, [$address + 2, 2, $x & 0xffff], [$address + 6, 2, $y & 0xffff], [$address + 10, 2, 0x7777]);
    }

    return [...$writes, ...indexWrites($order)];
}

function modelFaceWrites(array $vertices, array $order): array
{
    $writes = [[MODEL + 0x44, 4, MODEL_VERTICES], [FACE + 0x14, 2, count($order)], [FACE + 0x18, 4, INDICES]];
    foreach ($vertices as $index => [$x, $y, $z]) {
        $address = MODEL_VERTICES + 12 * $index;
        array_push($writes, [$address, 4, $x & 0xffffffff], [$address + 4, 4, $y & 0xffffffff], [$address + 8, 4, $z & 0xffffffff]);
    }

    return [...$writes, ...indexWrites($order)];
}

function polygonCases(): iterable
{
    $base = clearedFixtureBuffers([
        VERTICES => 0x100, INDICES => 0x40, MODEL => 0x80, MODEL_VERTICES => 0x100, FACE => 0x20, OUT => 0x100, RECORD => 0x10, OBJECT => 0x40,
    ]);
    $square = [[-100, -100], [100, -100], [100, 100], [-100, 100]];
    $concave = [[-200, -200], [200, -200], [200, 200], [0, 0], [-200, 200]];
    $pad = [[-4000, 50, -6000], [4000, 60, -6000], [4000, 70, 6000], [-4000, 80, 6000]];
    $forward = [0, 1, 2, 3];
    $points = [
        ['centre of a square', 0, 0, $square, $forward],
        ['outside a square', 150, 0, $square, $forward],
        ['on the lower edge (half-open)', 0, -100, $square, $forward],
        ['on the upper edge', 0, 100, $square, $forward],
        ['in the notch of a concave pentagon', 0, 100, $concave, [0, 1, 2, 3, 4]],
        ['inside a concave pentagon', -100, 100, $concave, [0, 1, 2, 3, 4]],
        ['slanted edge, interpolated crossing', 30, 40, [[-50, -50], [120, 10], [0, 90]], [0, 1, 2]],
        ['point (0, 0) off a slanted triangle', 0, 0, [[10, -50], [120, 10], [20, 90]], [0, 1, 2]],
        ['index list out of order', 0, 0, $square, [3, 2, 1, 0]],
    ];
    foreach ($points as [$label, $x, $y, $vertices, $order]) {
        yield ['name' => "xy: $label", 'routine' => POINT_IN_XY, 'method' => 'point_in_polygon_xy',
            'args' => [$x, $y, VERTICES, count($order), INDICES], 'writes' => [...$base, ...polygonWrites($vertices, $order)], 'recordD0' => true];
    }
    yield ['name' => 'project yz: shift 0, origins', 'routine' => PROJECT_YZ, 'method' => 'project_face_vertices_yz',
        'args' => [MODEL, 0, FACE, 10, 0xfffffff6, OUT], 'writes' => [...$base, ...modelFaceWrites($pad, $forward)], 'recordD0' => true];
    yield ['name' => 'project yz: shift 3, word origins wrap', 'routine' => PROJECT_YZ, 'method' => 'project_face_vertices_yz',
        'args' => [MODEL, 3, FACE, 0x12340005, 0xffff0007, OUT], 'writes' => [...$base, ...modelFaceWrites($pad, [2, 0, 3, 1])], 'recordD0' => true];
    $overFace = [
        'object over the pad' => [[OBJECT + 0x18, 4, 500], [OBJECT + 0x20, 4, 0xffffff00]],
        'object beside the pad' => [[OBJECT + 0x18, 4, 9000]],
        'position shift -2, vertex shift 1' => [[RECORD + 0xc, 2, 0xfffe], [RECORD + 0xe, 2, 1], [OBJECT + 0x18, 4, 15000], [OBJECT + 0x20, 4, 2000]],
        'position shift +1' => [[RECORD + 0xc, 2, 1], [OBJECT + 0x18, 4, 1900], [OBJECT + 0x20, 4, 2900]],
    ];
    foreach ($overFace as $label => $writes) {
        yield ['name' => "over face xz: $label", 'routine' => OVER_FACE_XZ, 'method' => 'point_over_face_xz', 'args' => [RECORD, FACE],
            'writes' => [...$base, ...modelFaceWrites($pad, $forward), [RECORD, 4, OBJECT], [RECORD + 4, 4, MODEL], ...$writes], 'recordD0' => true];
    }
}

try {
    $output = overlayFixtureOutput($argv, 'polygon');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(polygonCases());
    $results = $fixture['cases'];
    foreach ($fixture['cases'] as &$case) {
        if ($case['routine'] === PROJECT_YZ) {
            unset($case['d0']);
        }
    }
    unset($case);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($results, includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
