<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';

const WORLD = 0x27000;
const COLOURS = 0x27400;
const CHILD = 0x27600;
const FACES = 0x27700;

function rendererCase(string $name, int $depth, int $oldDepth, int $multi = 0, int $rows = 200, int $width = 320): array
{
    $setup = new OverlayHeapSetup();
    $writes = [
        [OVERLAY_HEAP_BLOCK, 4, 0x1c00], ...clearedFixtureBuffers([WORLD => 0x900]),
        [0x1b5a0, 4, WORLD], [WORLD + 0x18, 2, $rows], [WORLD + 0x16, 2, $width],
        [WORLD + 0x12, 2, 7], [WORLD + 0x14, 2, 9], [WORLD + 0xe, 2, $depth],
        [WORLD + 0xb4, 2, $multi], [WORLD + 0x34, 4, COLOURS], [WORLD + 0x38, 2, 1],
        [WORLD + 0x276, 4, 0x33333], [COLOURS + 0x1a0, 2, 0x4141], [COLOURS + 0x10, 2, 0x0e0e],
        [0x1b826, 2, $oldDepth], [0x1b824, 2, 0], [0x1bdb4, 4, 0x27800],
        [0x1bda4, 4, CHILD], [CHILD + 0x48, 4, FACES], [0x1d858, 2, 2],
        [0x1da70, 4, 0], [0x1da74, 4, 0], [0x1da78, 4, 0], [0x1da7c, 4, 0],
        [0x1b778, 4, 0], [0x1b77c, 4, 0], [0x1b780, 4, 0],
    ];
    for ($face = 0; $face < 5; ++$face) {
        $writes[] = [FACES + 0x20 * $face + 0x13, 1, $face % 2 !== 0 ? 0x55 : 0xaa];
    }
    for ($screen = 1; $screen <= 3; ++$screen) {
        $writes[] = [WORLD + 0x16 * $screen + 0x1e, 4, COLOURS + 0x100 + 0x10 * $screen];
    }
    $setup->apply($writes);

    return ['name' => $name, 'routine' => 0x6fd6, 'method' => 'configure_renderer_for_display', 'args' => [], 'writes' => $setup->writes()];
}

try {
    $output = overlayFixtureOutput($argv, 'renderer_config');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures([
        rendererCase('switch to depth 8', 8, 4),
        rendererCase('switch to depth 4, multi-screen', 4, 8, multi: 1),
        rendererCase('switch to depth 1', 1, 8),
        rendererCase('multi-screen flag changed at depth 8', 8, 8, multi: 1),
        rendererCase('unchanged: geometry only', 8, 8),
        rendererCase('odd sizes', 8, 4, rows: 201, width: 321),
        rendererCase('negative width / rows (rounding toward zero)', 4, 4, rows: -7, width: -9),
    ], stackGuard: [STACK_TOP - 0x1000, STACK_TOP + 0x40]);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
