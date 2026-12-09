<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const CLOUDS = 0x63ec;
const SPAWN_RELATIVE = 0x19a82;
const SPAWN_POOL = 0x50f6;
const POOL_LOG = 0x3f300;
const WORLD = 0x23000;
const OBJECTS = 0x24000;
const CONTROLLERS = 0x25000;
const DEFINITIONS = 0x29000;

function cloudCase(string $name, int $routine, array $args, array $extra): array
{
    $writes = [
        ...clearedFixtureBuffers([WORLD => 0x300, OBJECTS => 0x400, CONTROLLERS => 0x200, DEFINITIONS => 0x100, 0x1d4a4 => 0x20, POOL_LOG => 0x200]),
        [0x1b5a0, 4, WORLD], [0x1d838, 4, 100000], [0x1d834, 4, 4000], [0x1d830, 4, -40000 & 0xffffffff], [0x1c1e0, 4, 0],
    ];
    for ($index = 0; $index < 5; ++$index) {
        $writes[] = [0x26784 + 4 * $index, 4, 0x27000 + 0x100 * $index];
    }

    return [
        'name' => $name, 'routine' => $routine, 'method' => $routine === CLOUDS ? 'spawn_cloud_layer' : 'spawn_camera_relative_object',
        'args' => $args, 'writes' => [...$writes, ...$extra],
    ];
}

function cloudCases(): iterable
{
    foreach ([0x2600c, 0x26040, 0x26090] as $cursor) {
        yield cloudCase(sprintf('cloud layer, rng cursor 0x%x', $cursor), CLOUDS, [], [[WORLD + 0xae, 2, 1], [0x26008, 4, $cursor]]);
    }
    yield cloudCase('no clouds: type 0x1d objects retire', CLOUDS, [], [
        [0x1c1e0, 4, 3], [0x1d4a4, 4, OBJECTS], [0x1d4a8, 4, OBJECTS + 0x80], [0x1d4ac, 4, OBJECTS + 0x100],
        [OBJECTS + 8, 4, CONTROLLERS], [CONTROLLERS + 4, 4, DEFINITIONS], [DEFINITIONS, 2, 0x1d],
        [OBJECTS + 0x88, 4, CONTROLLERS + 0x40], [CONTROLLERS + 0x44, 4, DEFINITIONS + 0x20], [DEFINITIONS + 0x20, 2, 5],
        [OBJECTS, 1, 2], [OBJECTS + 0x80, 1, 2], [OBJECTS + 0x100, 1, 2],
    ]);
    yield cloudCase('camera-relative spawn, class 3 (stubbed: nothing spawned)', SPAWN_RELATIVE,
        [3, 0xfffff000, 50000, 2000, 0x11112222, 0x3333, 0xffff8001], []);
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_cloud_cases.php [OUTPUT.json]\n";
        exit(0);
    }
    if ($argc > 2) {
        throw new \InvalidArgumentException('Specify at most one output file.');
    }
    $fixture = overlayFixtures(cloudCases(), namedLogs: ['spawn_mission_pool_object' => [SPAWN_POOL, POOL_LOG, 8]]);
    $output = $argv[1] ?? dirname(__DIR__, 2).'/godot/tests/original/port/fixtures/cloud_cases.json';
    writeOverlayFixture($fixture, $output);
    foreach ($fixture['cases'] as $case) {
        printf("%s: %d bytes changed\n", $case['name'], count($case['changes']));
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
