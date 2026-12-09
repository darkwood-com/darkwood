<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/cockpit_fixtures.php';

function panelFrameCase(string $name, int $depth, int $hostLine = 0, int $row = 0x40, int $colour = 0x5a, array $extents = [2, 9, 1, 5, 0, 12, 3, 10, 6]): array
{
    [$top1, $bottom1, $top2, $bottom2, $left1, $right1, $left2, $right2, $y] = $extents;
    $world = COCKPIT_WORLD;
    $screen = 0x28000;
    $writes = [
        ...clearedFixtureBuffers([$world => 0x300, $screen => 0x2000, 0x38000 => 0x400]),
        ...cockpitWrites([
            [0x1b5a0, 4, $world], [0x1b826, 2, $depth], [$world + 0x9e, 2, $hostLine], [$world + 0x272, 4, COCKPIT_HOST_LINE],
            [$world + 0x10, 2, $row], [$world + 0x25c, 2, $colour], [$world + 0x238, 2, $top1], [$world + 0x23a, 2, $bottom1],
            [$world + 0x23c, 2, $top2], [$world + 0x23e, 2, $bottom2], [$world + 0x240, 2, 7], [$world + 0x242, 2, $left1],
            [$world + 0x244, 2, $right1], [$world + 0x246, 2, $left2], [$world + 0x248, 2, $right2], [$world + 0x24a, 2, $y],
            [$world + 0x24c, 4, $screen + 0x800], [$world + 0x250, 4, $screen + 0x810], [$world + 0x254, 4, $screen + 0x900],
            [$world + 0x258, 4, $screen + 0x980],
        ]),
    ];

    return ['name' => $name, 'routine' => 0xba0a, 'method' => 'draw_panel_frame_lines', 'args' => [], 'writes' => $writes];
}

try {
    $output = overlayFixtureOutput($argv, 'panel_frame');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures([
        panelFrameCase('host lines, depth 8', 8, hostLine: 1),
        panelFrameCase('host lines, depth 1: nothing', 1, hostLine: 1),
        panelFrameCase('host lines, depth 4, other extents', 4, hostLine: 1, extents: [-5, 30, 0, 0, 7, 8, -2, 40, -1]),
        panelFrameCase('depth 4: byte colour (c << 4) | c', 4),
        panelFrameCase('depth 4: odd widths and colour 0x0f', 4, colour: 0x0f, extents: [0, 3, 4, 4, 1, 8, 2, 9, 0]),
        panelFrameCase('depth 4: negative row bytes', 4, row: -0x30),
        panelFrameCase('depth 8: word colour (c << 8) | c', 8),
        panelFrameCase('depth 8: odd row bytes, halved', 8, row: 0x41, colour: 0x1234),
        panelFrameCase('depth 8: negative odd row bytes', 8, row: -0x41),
        panelFrameCase('depth 8: empty lines', 8, extents: [4, 4, 6, 6, 3, 3, 9, 10, 0]),
        panelFrameCase('depth 2: nothing', 2),
    ], callLogs: [[COCKPIT_HOST_LINE, 0x38004, 5]]);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
