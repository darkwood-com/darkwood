<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';
require_once __DIR__.'/fixture_random.php';

const OBJECT = 0x27000;
const FACES = 0x27100;
const NORMALS = 0x27400;
const MODEL = 0x27500;
const VERTEX_LISTS = 0x27600;
const FACE_COUNT = 14;
const DISTANCE = 5000;

/** Build a BSP tree and forward-only chains, with a mix of facing and hidden faces. */
function faceEmitWrites(int $seed, int $near): array
{
    $random = new FixtureRandom($seed);
    $writes = [
        [0x25b24, 4, OBJECT], [0x25f30, 4, FACES], [0x24d4a, 4, NORMALS],
        [OBJECT + 0x44, 4, MODEL], [OBJECT + 0x10, 4, DISTANCE],
        [0x25d2c, 4, 0x27800], [0x25b28, 4, 0x27a00], [0x1c1be, 2, 7],
        [0x25b16, 2, $near], [0x25b18, 2, 5], [0x24d4e, 4, 10], [0x24d52, 4, -20],
        [0x24d56, 4, 30], [0x24d5a, 2, 1], [0x24d60, 2, $random->below(601) - 300],
        [0x24d5e, 2, $random->below(601) - 300], [0x24d5c, 2, $random->below(601) - 300],
    ];
    for ($index = 0; $index < 3 * FACE_COUNT; ++$index) {
        $writes[] = [NORMALS + 4 * $index, 4, $random->below(0x601) - 0x300];
    }
    for ($index = 0; $index < 3 * 8; ++$index) {
        $writes[] = [MODEL + 4 * $index, 4, $random->below(0x1001) - 0x800];
    }
    for ($index = 0; $index < FACE_COUNT; ++$index) {
        $face = FACES + 32 * $index;
        $left = 2 * $index + 1;
        $right = $left + 1;
        $chain = $random->below(FACE_COUNT + 1 - $index) + $index - 1;
        $flags = [0, 0, 1, 1, 2, 0x10, 0x11][$random->below(7)];
        array_push($writes,
            [$face + 0x10, 1, $left < FACE_COUNT && $random->fraction() < 0.85 ? $left : -1],
            [$face + 0x11, 1, $right < FACE_COUNT && $random->fraction() < 0.85 ? $right : -1],
            [$face + 0x12, 1, $chain <= $index ? -1 : $chain],
            [$face + 0x13, 1, $flags], [$face + 0x18, 4, VERTEX_LISTS + 4 * $index],
            [$face + 0x1c, 4, DISTANCE + [-100, 0, 300, 2000][$random->below(4)]],
            [$face + 2, 2, 0xeeee], [VERTEX_LISTS + 4 * $index, 2, $random->below(8)],
        );
    }

    return [...clearedFixtureBuffers([OBJECT => 0xc00]), ...array_map(
        static fn (array $write): array => [$write[0], $write[1], $write[2] & ((1 << (8 * $write[1])) - 1)],
        $writes
    )];
}

function faceEmitCases(): iterable
{
    $entries = [
        ['bsp from 0', 0x9d86, 'emit_faces_bsp', [0]],
        ['in order', 0x9ed8, 'emit_faces_in_order', []],
        ['unnumbered', 0x9fa4, 'emit_faces_unnumbered', []],
        ['chain from 2', 0x9d14, 'emit_face_chain', [2, DISTANCE]],
        ['chain from 0, far limit', 0x9d14, 'emit_face_chain', [0, DISTANCE + 400]],
    ];
    for ($seed = 0; $seed < 6; ++$seed) {
        foreach ([0, 1] as $near) {
            $writes = faceEmitWrites($seed, $near);
            foreach ($entries as [$name, $routine, $method, $args]) {
                yield ['name' => "$name, seed $seed, near $near", 'routine' => $routine, 'method' => $method, 'args' => $args, 'writes' => $writes];
            }
        }
    }
}

try {
    $output = overlayFixtureOutput($argv, 'face_emit');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(faceEmitCases());
    writeOverlayFixture($fixture, $output);
    $sizes = array_map(static fn (array $case): int => count($case['changes']), $fixture['cases']);
    printf("%d cases; changed bytes min %d max %d ; empty %d\n", count($sizes), min($sizes), max($sizes), count(array_keys($sizes, 0, true)));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
