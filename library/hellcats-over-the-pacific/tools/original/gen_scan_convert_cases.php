<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const SCAN = 0x2df4;
const ADD_EDGES = 0x9b6c;
const EDGES = 0x28000;
const FACES = 0x27000;
const SPANS = 0x2a000;
const HALF_WIDTH = 40;
const HALF_ROWS = 24;
const SCAN_STACK = [STACK_TOP - 0x1000, STACK_TOP + 0x40];

/** Run the original edge builder, then capture its rows and the scene inputs. */
function scanScene(array $polygons, int $halfMode): array
{
    $emulator = initializedOverlay();
    $before = $emulator->snapshot();
    applyFixtureWrites($emulator, [
        ...clearedFixtureBuffers([FACES => 0x400, EDGES => 0x1000, SPANS => 0x2000,
            0x1eaac => 8 * HALF_ROWS + 16, 0x1daa4 => 4 * HALF_ROWS + 8]),
        [0x20b2a, 2, HALF_WIDTH], [0x20b2c, 2, HALF_ROWS],
        [0x20af0, 4, ((2 * HALF_WIDTH - 1) << 16) | 0x8000],
        [0x1b76c, 4, EDGES], [0x20ab0, 4, 0], [0x1b82a, 2, 2 * HALF_WIDTH],
        [0x1daa0, 2, 0x0909], [0x20ae6, 2, 2 * HALF_ROWS], [0x1b834, 4, $halfMode],
        [0x1b794, 4, SPANS], [0x1b798, 4, SPANS + 0x1800],
    ]);
    foreach ($polygons as $index => [$order, $colour, $points]) {
        $face = FACES + 0x20 * $index;
        $writes = [[$face + 2, 2, $order], [$face + 4, 4, $colour], [$face + 0xf, 1, 0xff], [0x25b1a, 2, count($points)]];
        foreach ($points as $point => [$x, $y]) {
            array_push($writes, [0x24df2 + 8 * $point, 4, $x], [0x24df6 + 8 * $point, 4, $y]);
        }
        applyFixtureWrites($emulator, $writes);
        $emulator->call(ADD_EDGES, [$face], STACK_TOP);
    }

    return fixtureLongWrites($before, $emulator->snapshot(), SCAN_STACK);
}

function scanCases(): iterable
{
    $triangle = [[-20, -18], [25, -5], [-5, 20]];
    $quad = [[-30, -10], [10, -20], [30, 15], [-15, 22]];
    $large = [[-38, -22], [37, -22], [37, 21], [-38, 21]];
    $crossA = [[-35, -20], [-30, -20], [30, 20], [25, 20]];
    $crossB = [[25, -20], [30, -20], [-30, 20], [-35, 20]];
    $scenes = [
        ['one triangle', [[3, 0x1111, $triangle]]],
        ['one quad', [[2, 0x2222, $quad]]],
        ['full-view rectangle: long coherent runs', [[5, 0x3333, $large]]],
        ['overlapping faces, front by draw order', [[2, 0x1111, $quad], [7, 0x4444, $triangle]]],
        ['back face over front face', [[9, 0x1111, $quad], [1, 0x4444, $triangle]]],
        ['crossing slivers: insertion sort', [[3, 0x5555, $crossA], [4, 0x6666, $crossB]]],
        ['three faces with a background rectangle', [[1, 0x7777, $large], [4, 0x1111, $quad], [6, 0x2222, $triangle]]],
        ['half-rows mode', [[2, 0x2222, $quad], [3, 0x3333, $triangle]], 1],
        ['empty scene: background only', []],
    ];
    foreach ($scenes as $scene) {
        [$name, $polygons] = $scene;
        yield ['name' => $name, 'routine' => SCAN, 'method' => 'scan_convert_edge_rows', 'args' => [],
            'writes' => scanScene($polygons, $scene[2] ?? 0)];
    }
}

try {
    $output = overlayFixtureOutput($argv, 'scan_convert');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(scanCases(), stackGuard: SCAN_STACK);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
