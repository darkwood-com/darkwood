<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const WORLD = 0x27000;
const FACE = 0x27100;
const GROUND = 0x27140;
const EDGES = 0x28000;
const OWNERS = 0x27400;
const USAGE = 0x27800;
const OLD_EDGE = 0x27900;
const HOST_POLY = 0x30000;
const HALF_WIDTH = 100;
const HALF_ROWS = 60;

function faceOutputWrites(array $points, int $buffer = 0x24df2, int $slot = 0xff, bool $oldEdge = false): array
{
    $clears = clearedFixtureBuffers([
        WORLD => 0xc00, EDGES => 0x400, 0x1eaac => 8 * HALF_ROWS + 8, 0x1daa4 => 4 * HALF_ROWS + 4,
        0x24df2 => 0x100, 0x25252 => 0x100, 0x38000 => 0x200,
    ]);
    $writes = [
        [0x1b5a0, 4, WORLD], [WORLD + 0x7c, 4, HOST_POLY], [0x20aee, 2, -HALF_WIDTH],
        [0x20aec, 2, HALF_WIDTH - 1], [0x20aea, 2, -HALF_ROWS], [0x1b73e, 2, HALF_ROWS - 1],
        [0x1b740, 2, 40], [0x20b2a, 2, HALF_WIDTH], [0x20b2c, 2, HALF_ROWS],
        [0x20af0, 4, ((2 * HALF_WIDTH - 1) << 16) | 0x8000], [0x1bda8, 4, GROUND],
        [0x1b76c, 4, EDGES], [0x20ab0, 4, 2], [0x1da7c, 4, OWNERS], [0x1d864, 4, USAGE],
        [0x1bd90, 4, 0], [0x1bda0, 4, 0x11], [0x1bd9c, 4, 0x22], [0x1bd98, 4, 0x33],
        [0x1bd94, 4, 0x44], [FACE + 0xf, 1, $slot], [FACE + 4, 4, 0xc0ffee],
        [FACE + 2, 2, 9], [GROUND + 0xf, 1, 0xff], [GROUND + 4, 4, 0x77],
    ];
    if ($slot !== 0xff) {
        $writes[] = [OWNERS + 4 * $slot, 4, FACE];
    }
    $writes[] = [0x25b1a, 2, count($points)];
    foreach ($points as $index => [$x, $y]) {
        array_push($writes, [$buffer + 8 * $index, 4, $x], [$buffer + 8 * $index + 4, 4, $y]);
    }
    if ($oldEdge) {
        array_push($writes,
            [0x1eaac + 4 * (HALF_ROWS - 20), 4, OLD_EDGE],
            [OLD_EDGE + 0xc, 4, ((HALF_WIDTH - 30) << 16) | 0x8000], [OLD_EDGE + 0x10, 4, 0x8000],
            [OLD_EDGE + 0x16, 2, HALF_ROWS + 10], [OLD_EDGE + 0x18, 4, OLD_EDGE + 0x20],
            [OLD_EDGE + 0x2c, 4, ((HALF_WIDTH + 50) << 16) | 0x8000], [OLD_EDGE + 0x30, 4, -0x4000],
            [OLD_EDGE + 0x36, 2, HALF_ROWS + 30],
        );
    }

    return [...$clears, ...array_map(
        static fn (array $write): array => [$write[0], $write[1], $write[2] & ((1 << (8 * $write[1])) - 1)],
        $writes
    )];
}

function faceOutputCases(): iterable
{
    $triangle = [[-30, -20], [40, 10], [-10, 30]];
    $large = [[-150, -90], [160, -70], [130, 100], [-140, 80]];
    $outside = [[200, 0], [300, 10], [250, 50]];
    $quad = [[-30, -20], [20, -20], [20, 10], [-30, 10]];
    $entries = [
        ['colour: triangle', 0xa14e, FACE, faceOutputWrites($triangle)],
        ['colour: polygon past every bound', 0xa14e, FACE, faceOutputWrites($large)],
        ['colour: wholly outside', 0xa14e, FACE, faceOutputWrites($outside)],
        ['colour: owned palette slot marked', 0xa14e, FACE, faceOutputWrites($triangle, slot: 5)],
        ['colour: sorted against and merged with old edges', 0xa14e, FACE, faceOutputWrites([[-30, -20], [-10, 0], [50, 30]], oldEdge: true)],
        ['colour: ground face tracks the horizon', 0xa14e, GROUND, faceOutputWrites($large)],
        ['colour: ground face cut off by the alternate bottom', 0xa14e, GROUND, faceOutputWrites([[-20, 45], [20, 50], [0, 58]])],
        ['bw: triangle to the host', 0xa200, FACE, faceOutputWrites($triangle)],
        ['bw: ground face', 0xa200, GROUND, faceOutputWrites($large)],
        ['bw: wholly outside', 0xa200, FACE, faceOutputWrites($outside)],
        ['edges: quad with horizontal edges', 0x9b6c, FACE, faceOutputWrites($quad)],
        ['edges: centre column vertical edge dropped', 0x9b6c, FACE, faceOutputWrites([[99, -10], [99, 20], [50, 5]])],
        ['horizon: full-screen ground polygon', 0xa05e, 4, faceOutputWrites([[-100, -60], [99, -60], [99, 50], [-100, 50]], 0x25252)],
        ['horizon: sloped edge across the view', 0xa05e, 4, faceOutputWrites([[-100, -10], [99, 20], [99, 59], [-100, 59]], 0x25252)],
        ['horizon: clipped away', 0xa05e, 3, faceOutputWrites([[-10, 50], [10, 55], [0, 58]], 0x25252)],
    ];
    $methods = [0xa14e => 'output_face_colour', 0xa200 => 'output_face_bw',
        0x9b6c => 'add_face_edges_to_rows', 0xa05e => 'track_ground_plane_horizon'];
    foreach ($entries as [$name, $routine, $argument, $writes]) {
        yield ['name' => $name, 'routine' => $routine, 'method' => $methods[$routine], 'args' => [$argument], 'writes' => $writes, 'recordD0' => true];
    }
}

try {
    $output = overlayFixtureOutput($argv, 'face_output');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(faceOutputCases(), callLogs: [[HOST_POLY, 0x38004, 4, 3, 8]]);
    $results = $fixture['cases'];
    foreach ($fixture['cases'] as &$case) {
        if ($case['routine'] === 0x9b6c) {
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
