<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';
require_once __DIR__.'/anchor_fixture_scene.php';

const ANCHOR_FILLER = 0x30000;
const ANCHOR_HOST_COPY = 0x30100;
const ANCHOR_HOST_BW = 0x30200;
const ANCHOR_CALL_LOGS = [[ANCHOR_FILLER, 0x38004, 5], [ANCHOR_HOST_COPY, 0x38404, 4], [ANCHOR_HOST_BW, 0x38804, 3]];
const ANCHOR_METHODS = [
    0xd4a => 'find_anchor_point', 0xd278 => 'present_spans_to_window',
    0xd32c => 'present_bw_frame', 0x3da => 'load_player_fuel_and_bombs',
];

function anchorPresentCase(string $name, int $routine, array $args, array $writes): array
{
    return [
        'name' => $name, 'routine' => $routine, 'method' => ANCHOR_METHODS[$routine], 'args' => $args,
        'writes' => array_map(static fn (array $write): array => [$write[0], $write[1], $write[2] & ((1 << (8 * $write[1])) - 1)], $writes),
    ];
}

function anchorSceneCase(string $name, int $mode, array $reference, int $nearKind = 0): array
{
    return anchorPresentCase($name, 0xd4a, [ANCHOR_REFERENCE, $mode], anchorSceneWrites($reference, $nearKind));
}

function anchorDisplayCase(string $name, int $routine, array $args, int $depth, int $width): array
{
    $setup = new OverlayHeapSetup();
    $world = ANCHOR_WORLD;
    $setup->apply([
        [OVERLAY_HEAP_BLOCK, 4, 0x1c00],
        ...clearedFixtureBuffers([$world => 0x300, 0x38000 => 0xc00, 0x2a000 => 0x800]),
        [0x1b5a0, 4, $world], [$world + 0x296, 4, ANCHOR_HOST_COPY], [$world + 0x80, 4, ANCHOR_HOST_BW], [0x20ac0, 4, ANCHOR_FILLER],
        [0x1b826, 2, $depth], [0x1b82a, 2, $width], [0x1b828, 2, 6], [0x1daa0, 2, 0x4242],
        [0x1b778, 4, 0x2a000], [0x1b77c, 4, 0x2a200], [0x1b780, 4, 0],
    ]);

    return anchorPresentCase($name, $routine, $args, $setup->writes());
}

function anchorFuelCase(string $name, int $capacity, int $percent, int $bombs): array
{
    $world = ANCHOR_WORLD;
    $player = 0x27100;
    $definition = 0x27200;

    return anchorPresentCase($name, 0x3da, [], [
        ...clearedFixtureBuffers([$world => 0x800]),
        [0x1b5a0, 4, $world], [0x1b738, 4, $player], [$player + 4, 4, $definition], [$definition + 0x1c, 2, $capacity],
        [$definition + 0x1a, 2, 0x150], [$world + 0xb6, 2, $percent], [$world + 0xb9, 1, $bombs],
        [$player + 0x684, 2, 0xffff], [$player + 0x674, 1, 9], [$player + 0x680, 2, 0x55], [0x1b73c, 2, 0],
    ]);
}

try {
    $output = overlayFixtureOutput($argv, 'anchor_present');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures([
        anchorSceneCase('anchor: nearest runway (mode 1)', 1, [0, 0, 0]),
        anchorSceneCase('anchor: nearest runway from far away (mode 1)', 1, [-3000, 50, 2000]),
        anchorSceneCase('anchor: shallowest kind-1 node (mode 0)', 0, [0, 0, 0]),
        anchorSceneCase('anchor: kind-1 leaf at both depths (mode 0)', 0, [0, 0, 0], 1),
        anchorDisplayCase('present spans: depth 8, three chunks', 0xd278, [0x2b000, 0x2b800, 120, 0, 0, 1], 8, 160),
        anchorDisplayCase('present spans: depth 4, one chunk', 0xd278, [0x2b000, 0x2b800, 20, 0, 0, 2], 4, 160),
        anchorDisplayCase('present spans: all slots reset', 0xd278, [0x2b000, 0x2b800, 51, 7, 9, 0], 8, 200),
        anchorDisplayCase('present 1-bit frame: depth 1', 0xd32c, [0x1234], 1, 512),
        anchorDisplayCase('present 1-bit frame: depth 4', 0xd32c, [0x99], 4, 150),
        anchorFuelCase('fuel: full tanks, two bombs', 0x3d, 100, 2),
        anchorFuelCase('fuel: half tanks, no bombs', 0x50, 50, 0),
        anchorFuelCase('fuel: empty tanks get one', 0x10, 5, 1),
        anchorFuelCase('fuel: negative product', 0x40, -30, -1),
    ], callLogs: ANCHOR_CALL_LOGS, stackGuard: [STACK_TOP - 0x1000, STACK_TOP + 0x40]);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
