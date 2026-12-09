<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const TRANSFORM_WORLD = 0x26800;
const TRANSFORM_OBJECT = 0x27000;
const TRANSFORM_VERTICES = 0x27100;
const TRANSFORM_VIEW = 0x27200;
const TRANSFORM_FACES = 0x27300;
const TRANSFORM_INDICES = 0x27500;
const TRANSFORM_CONTROLLER = 0x27600;
const TRANSFORM_DEFINITION = 0x27700;
const TRANSFORM_HOOK = 0x30000;
const TRANSFORM_HOOK_LOG = 0x38004;
const TRANSFORM_CALL_LOGS = [[TRANSFORM_HOOK, TRANSFORM_HOOK_LOG, 2]];
const FIXTURE_MODEL_VERTICES = [
    [300, 200, 900], [900, 250, 950], [850, 700, 400], [250, 650, 300],
    [-400, 300, -200], [-900, 350, 100], [500, -600, 20], [700, -700, -300],
];
const FIXTURE_MODEL_FACES = [[0, 1, 2], [0, 2, 3], [4, 5, 0], [6, 7, 1], [1, 2, 6, 7]];

/** A prepared object, its controller and the camera state used by both fixture families. */
function objectTransformWrites(
    bool $controller = true,
    bool $linked = true,
    ?int $hookResult = 0,
    bool $oriented = false,
    int $lit = 0,
    int $litFlag = 0,
    int $haze = 0,
    array $shift = [1, 3],
    int $flags = 0,
): array {
    $world = TRANSFORM_WORLD;
    $object = TRANSFORM_OBJECT;
    $control = TRANSFORM_CONTROLLER;
    $definition = TRANSFORM_DEFINITION;
    $writes = [
        ...clearedFixtureBuffers([$world => 0x100, $object => 0x800, 0x24d66 => 0x20, 0x256b2 => 0x80, 0x38000 => 0x100]),
        [0x1b5a0, 4, $world], [$world + 0xaa, 2, $haze], [$world + 0xb2, 2, $lit], [0x25b24, 4, $object],
        [$object, 1, 3], [$object + 5, 1, $oriented ? 0x10 : 0], [$object + 6, 1, $flags | $litFlag],
        [$object + 8, 4, $controller ? $control : 0], [$object + 0x10, 4, 0x5000], [$object + 0x30, 2, 1],
        [$object + 0x18, 4, 101000], [$object + 0x1c, 4, 2500], [$object + 0x20, 4, -39000],
        [$object + 0x32, 2, $shift[0]], [$object + 0x34, 2, $shift[1]], [$object + 0x36, 2, count(FIXTURE_MODEL_VERTICES)],
        [$object + 0x38, 2, 2], [$object + 0x3a, 2, count(FIXTURE_MODEL_FACES)],
        [$object + 0x44, 4, TRANSFORM_VERTICES], [$object + 0x48, 4, TRANSFORM_FACES], [$object + 0x4c, 4, TRANSFORM_VIEW],
        [$control, 4, $linked ? $object : 0], [$control + 4, 4, $definition],
        [$definition + 0x0e, 4, $hookResult !== null ? TRANSFORM_HOOK : 0], [TRANSFORM_HOOK_LOG - 4, 4, $hookResult ?? 0],
        [$control + 0x20, 2, 0x0400], [$control + 0x22, 2, -0x0300], [$control + 0x24, 2, 0x1200],
        [0x1d838, 4, 100000], [0x1d834, 4, 3000], [0x1d830, 4, -40000], [0x20b28, 2, 256], [0x20b26, 2, 200],
        [0x1bd8c, 2, 0x2000], [0x1bd8a, 2, -0x1800], [0x1bd88, 2, 0x0800], [0x20ce4, 4, 0x2408],
    ];
    for ($index = 0; $index < 16; ++$index) {
        $writes[] = [0x1b190 + 4 * $index, 4, 0x2000 * $index];
    }
    $writes[] = [0x1b18c, 4, -0x7fffffff];
    foreach ([0x1000, 0x80, -0x40, -0x60, 0xff0, 0x100, 0x30, -0xc0, 0xfe0] as $index => $value) {
        $writes[] = [0x1d744 + 2 * $index, 2, $value];
    }
    foreach (FIXTURE_MODEL_VERTICES as $index => [$x, $y, $z]) {
        $address = TRANSFORM_VERTICES + 12 * $index;
        array_push($writes, [$address, 4, 2 * $x + 25000], [$address + 4, 4, 2 * $y + 750], [$address + 8, 4, 2 * $z - 10000]);
    }
    $cursor = TRANSFORM_INDICES;
    foreach (FIXTURE_MODEL_FACES as $index => $vertices) {
        $address = TRANSFORM_FACES + 32 * $index;
        array_push($writes, [$address + 0x14, 2, count($vertices)], [$address + 0x18, 4, $cursor],
            [$address + 0x13, 1, [0x20, 0x60, 0, 0x20, 0x40][$index]]);
        foreach ($vertices as $vertex) {
            $writes[] = [$cursor, 2, $vertex];
            $cursor += 2;
        }
    }

    return array_map(static fn (array $write): array => [$write[0], $write[1], $write[2] & ((1 << (8 * $write[1])) - 1)], $writes);
}
