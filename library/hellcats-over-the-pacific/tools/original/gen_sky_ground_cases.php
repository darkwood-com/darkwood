<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';

const SKY_WORLD = 0x27000;
const SKY_EXTENTS = 0x27400;
const SKY_DEPTH1 = 0x30000;
const SKY_FILLER = 0x30100;
const SKY_CURSOR = 0x30200;
const SKY_CALL_LOGS = [[SKY_DEPTH1, 0x38004, 9], [SKY_FILLER, 0x38404, 5, 0, 1, 1, 1], [SKY_CURSOR, 0x38804, 0]];

function skyGroundCase(
    string $name,
    int $depth = 8,
    int $panels = 1,
    array $edge = [-40, -30, 50, 20],
    int $corners = 1,
    bool $cached = false,
    int $parity = 0,
    int $hide = 0,
    int $rows = 10,
): array {
    $setup = new OverlayHeapSetup();
    $world = SKY_WORLD;
    [$x0, $y0, $x1, $y1] = $edge;
    $geometry = [0x000c0005, (5 << 16) | $rows, 0x00110022, 0, SKY_EXTENTS];
    $writes = [
        ...clearedFixtureBuffers([$world => 0x300, SKY_EXTENTS => 0x100, 0x38000 => 0xc00]),
        [0x1b5a0, 4, $world], [0x1b826, 2, $depth], [0x20ae4, 2, $panels], [0x25f48, 2, $parity],
        [$world + 6, 4, 0x100000], [$world + 0x10, 2, 0x140], [$world + 0xdc, 4, 0x200000], [$world + 0xe0, 2, 0xa0],
        [$world + 0xe2, 2, 3], [$world + 0x27e, 4, SKY_DEPTH1], [$world + 0x2c2, 4, SKY_CURSOR], [0x20ac0, 4, SKY_FILLER],
        [0x20b2a, 2, 64], [0x20b2c, 2, 40], [0x1b828, 2, 80], [0x1b82a, 2, 0x80], [0x1daa0, 2, 0x99],
        [0x1bda0, 4, $x0], [0x1bd9c, 4, $y0], [0x1bd98, 4, $x1], [0x1bd94, 4, $y1], [0x1bd90, 4, $corners],
        [0x20ad8, 4, 0], [0x20ad4, 4, 0],
    ];
    foreach ($geometry as $index => $word) {
        $writes[] = [$world + 0x186 + 4 * $index, 4, $word];
        if ($cached) {
            $writes[] = [0x25f34 + 4 * $index, 4, $word];
        }
    }
    for ($row = 0; $row < $rows; ++$row) {
        $extent = SKY_EXTENTS + 4 * $row;
        array_push($writes, [$extent, 2, 5 + $row], [$extent + 2, 2, 100 - 2 * $row]);
    }
    if ($cached) {
        array_push($writes, [0x20ad8, 4, 0x27600], [0x20ad4, 4, 0x27800]);
    } else {
        $writes[] = [0x25f34, 4, 0];
    }
    $setup->apply($writes);

    return ['name' => $name, 'routine' => 0xb496, 'method' => 'draw_sky_and_ground', 'args' => [$hide], 'writes' => $setup->writes()];
}

try {
    $output = overlayFixtureOutput($argv, 'sky_ground');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures([
        skyGroundCase('depth 8, panels drawn, new geometry: buffers allocated, sloped band'),
        skyGroundCase('depth 8, panels undrawn, horizon reversed, lower corners', panels: 0, edge: [50, 25, -50, -35], corners: 0xc),
        skyGroundCase('depth 4, cached geometry: no reallocation', depth: 4, cached: true, corners: 3),
        skyGroundCase('depth 8, all ground (corners 0xf)', corners: 0xf, cached: true),
        skyGroundCase('depth 8, all sky (corners 0)', corners: 0, cached: true, panels: 0),
        skyGroundCase('depth 8, flat horizon', edge: [-60, -10, 60, -10], corners: 2, cached: true),
        skyGroundCase('depth 8, steep edge past the rows', edge: [-10, -40, 10, 200], corners: 4),
        skyGroundCase('depth 8, horizon crossing the row extents', edge: [-100, -40, 100, 40], corners: 8, cached: true),
        skyGroundCase('depth 1, panels drawn, even frame, cursor hook', depth: 1, hide: 1),
        skyGroundCase('depth 1, odd frame: skipped', depth: 1, parity: 1, cached: true),
        skyGroundCase('depth 1, panels undrawn: nothing', depth: 1, panels: 0),
    ], callLogs: SKY_CALL_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
