<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';

const MISSION_TABLE_WORLD = 0x27000;
const MISSION_TABLE_DESCRIPTOR = 0x28000;
const MISSION_TABLE_SMALL_HEAP = 0x2e000;
const MISSION_TABLE_CHILDREN = 8;
const MISSION_TABLE_METHODS = [0x34 => 'overlay_init_template_pointer_tables', 0x16c2 => 'init_mission_object_tables'];

function missionTableCase(string $name, int $routine, int $variant = 0): array
{
    $setup = new OverlayHeapSetup();
    $world = MISSION_TABLE_WORLD;
    $root = MISSION_TABLE_DESCRIPTOR;
    $setup->apply([
        [OVERLAY_HEAP_BLOCK, 4, 0x1c00],
        ...clearedFixtureBuffers([$world => 0x200, $root => 0x800, 0x1b524 => 0x80, 0x1bc28 => 0x18]),
    ]);
    // Free blocks let the original allocator service the small size classes locally.
    for ($class = 2; $class < 6; ++$class) {
        $head = MISSION_TABLE_SMALL_HEAP + 0x400 * ($class - 2);
        for ($index = 0; $index < 30; ++$index) {
            $block = $head + 0x20 * $index;
            $setup->apply([[$block, 4, $index < 29 ? $block + 0x20 : 0], ...clearedFixtureBuffers([$block + 4 => 0x1c])]);
        }
        $setup->apply([[0x20c64 + 4 * $class, 4, $head]]);
    }
    $setup->apply([
        [0x1b5a0, 4, $world], [$world + 0x8c, 4, $root], [$world + 0x90, 2, $variant], [0x1b838, 4, 77],
        [$root, 1, 3], [$root + 1, 1, 0], [$root + 2, 4, 1000], [$root + 0x16, 2, 4],
        [$root + 0x18, 2, MISSION_TABLE_CHILDREN], [0x1b734, 4, 9], [0x1c1e0, 4, 0],
    ]);
    for ($index = 0; $index < MISSION_TABLE_CHILDREN; ++$index) {
        $record = $root + 0x1a + 24 * $index;
        $childOffset = 0x400 + 0x40 * $index;
        $child = $root + $childOffset;
        $setup->apply([
            [$record + 2, 2, 0x100 * $index], [$record + 8, 4, 50 * $index], [$record + 0x14, 4, $childOffset],
            [$child, 1, 3], [$child + 1, 1, 0], [$child + 2, 4, 10 * $index], [$child + 6, 4, 20 * $index],
            [$child + 0x0a, 4, -5 * $index], [$child + 0x16, 2, 0], [$child + 0x18, 2, 0],
        ]);
    }

    return ['name' => $name, 'routine' => $routine, 'method' => MISSION_TABLE_METHODS[$routine], 'args' => [], 'writes' => $setup->writes()];
}

try {
    $output = overlayFixtureOutput($argv, 'mission_tables');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures([
        missionTableCase('template pointer tables', 0x34),
        missionTableCase('mission object tables', 0x16c2),
        missionTableCase('mission object tables, host +0x90 == 2', 0x16c2, 2),
    ], stackGuard: [STACK_TOP - 0x1000, STACK_TOP + 0x40]);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
