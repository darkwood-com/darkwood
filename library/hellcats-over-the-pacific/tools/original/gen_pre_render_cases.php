<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const SHADOW = 0x18a14;
const TURRET = 0x19374;
const BULLET = 0x15e42;
const WORLD = 0x23000;
const CONTROLLER = 0x24000;
const OBJECT = 0x24100;
const OWNER = 0x24200;
const OWNER_CONTROLLER = 0x24300;
const OWNER_DEFINITION = 0x24400;
const PARENT = 0x24500;
const SCENE = 0x24600;
const VERTICES = 0x24800;
const FACE = 0x24900;
const INDICES = 0x24a00;
const MATRIX_VERTICES = 0x24b00;
const TEMPLATES = 0x25000;

function shadowWrites(int $type, int $bank, int $shift = 0, bool $dead = false): array
{
    $writes = [
        [CONTROLLER + 0x32, 4, OWNER], [OWNER + 8, 4, OWNER_CONTROLLER], [OWNER_CONTROLLER + 4, 4, OWNER_DEFINITION],
        [OWNER_DEFINITION, 2, $type], [OWNER_CONTROLLER + 0x24, 2, $bank & 0xffff], [OBJECT + 0x24, 4, PARENT],
        [PARENT + 0x28, 4, SCENE], [OBJECT + 1, 1, 2], [SCENE + 0x2e + 2 * 0x18, 4, 0x40],
        [OBJECT + 0x44, 4, VERTICES], [OBJECT + 0x48, 4, FACE], [OBJECT + 0x34, 2, $shift],
        [FACE + 0x14, 2, 5], [FACE + 0x18, 4, INDICES],
    ];
    if ($dead) {
        $writes[] = [OWNER + 7, 1, 2];
    }
    foreach ([0, 3, 1, 4, 2] as $index => $vertex) {
        $writes[] = [INDICES + 2 * $index, 2, $vertex];
    }
    foreach ([30, -120, 900, -2000, 50] as $vertex => $x) {
        $writes[] = [TEMPLATES + 0x40 + 0x22 + 12 * $vertex, 4, $x & 0xffffffff];
        $writes[] = [VERTICES + 12 * $vertex, 4, 0x5555];
    }

    return $writes;
}

function preRenderCases(): iterable
{
    $base = [
        ...clearedFixtureBuffers([
            WORLD => 0x100, CONTROLLER => 0x80, OBJECT => 0x80, OWNER => 0x40, OWNER_CONTROLLER => 0x40,
            OWNER_DEFINITION => 0x10, PARENT => 0x40, SCENE => 0x80, TEMPLATES => 0x200,
            VERTICES => 0x80, FACE => 0x20, INDICES => 0x20, MATRIX_VERTICES => 0x20,
        ]),
        [0x1b5a0, 4, WORLD], [WORLD + 0x8c, 4, TEMPLATES], [CONTROLLER, 4, OBJECT], [0x265d0, 2, 0],
    ];
    $cases = [
        ['shadow: dead owner -> 4', SHADOW, shadowWrites(1, 0, dead: true)],
        ['shadow: ship owner (type 0x17) unchanged', SHADOW, shadowWrites(0x17, 0)],
        ['shadow: aircraft level (cos 1)', SHADOW, shadowWrites(1, 0)],
        ['shadow: aircraft banked 0x0c00', SHADOW, shadowWrites(2, 0x0c00)],
        ['shadow: aircraft on its side (cos ~ 0, clamped)', SHADOW, shadowWrites(4, 0x1000)],
        ['shadow: inverted (negative cos, abs)', SHADOW, shadowWrites(3, 0x2600)],
        ['shadow: shifted shape (shift 2)', SHADOW, shadowWrites(1, 0x0800, 2)],
        ['turret: aimed and idle shows its aim', TURRET, [[CONTROLLER + 0x36, 4, 1], [CONTROLLER + 0x4e, 2, 0x5123]]],
        ['turret: firing keeps its heading', TURRET, [[CONTROLLER + 0x36, 4, 1], [CONTROLLER + 0x46, 2, 3], [CONTROLLER + 0x4e, 2, 0x5123]]],
        ['turret: not aimed', TURRET, [[CONTROLLER + 0x4e, 2, 0x5123]]],
        ['bullet: listed, phase 0 -> 8', BULLET, [[0x265d0, 2, 3]]],
        ['bullet: phase 2 turns its vertices first', BULLET, [
            [CONTROLLER + 0x3a, 2, 2], [OBJECT + 0x44, 4, MATRIX_VERTICES],
            [CONTROLLER + 0x40, 2, 0x1000], [CONTROLLER + 0x48, 2, 0x1000], [CONTROLLER + 0x50, 2, 0x1000],
            [CONTROLLER + 0x42, 2, 0x0800], [MATRIX_VERTICES + 2, 2, 100], [MATRIX_VERTICES + 6, 2, 0xffce],
            [MATRIX_VERTICES + 0xa, 2, 7], [MATRIX_VERTICES + 0xe, 2, 40], [MATRIX_VERTICES + 0x12, 2, 50],
            [MATRIX_VERTICES + 0x16, 2, 0xfffa],
        ]],
        ['bullet: phase 9 only listed', BULLET, [[CONTROLLER + 0x3a, 2, 9], [0x265d0, 2, 29]]],
        ['bullet: list full (30)', BULLET, [[0x265d0, 2, 30]]],
    ];
    foreach ($cases as [$name, $routine, $extra]) {
        yield ['name' => $name, 'routine' => $routine, 'args' => [CONTROLLER], 'writes' => [...$base, ...$extra], 'recordD0' => true];
    }
}

try {
    $output = overlayFixtureOutput($argv, 'pre_render');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(preRenderCases());
    writeOverlayFixture($fixture, $output);
    foreach ($fixture['cases'] as $case) {
        printf("%s: %d bytes changed, d0 %d\n", $case['name'], count($case['changes']), $case['d0']);
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
