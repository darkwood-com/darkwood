<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';
require_once __DIR__.'/fixture_random.php';

const WORLD = 0x27000;
const COLOURS = 0x27400;
const SOURCES = 0x27800;

function colourSetupCase(string $name, int $routine, array $args = [], int $multi = 0, bool $existing = false, ?int $missing = null, int $seed = 0): array
{
    $random = new FixtureRandom($seed);
    $setup = new OverlayHeapSetup();
    $setup->apply([
        [OVERLAY_HEAP_BLOCK, 4, 0x1c00], ...clearedFixtureBuffers([WORLD => 0xa00]),
        [0x1b5a0, 4, WORLD], [WORLD + 0xb4, 2, $multi], [WORLD + 0x34, 4, COLOURS],
        [COLOURS + 0x1a0, 2, 0x5a5a], [COLOURS + 0x10, 2, 0x0c0c],
        [0x1da8a, 2, 7], [0x1da70, 4, 0], [0x1da74, 4, 0], [0x1da78, 4, 0], [0x1da7c, 4, 0x1234],
    ]);
    if ($existing) {
        for ($index = 0; $index < 3; ++$index) {
            $setup->apply([[0x1da70 + 4 * $index, 4, $setup->allocate(0x40)]]);
        }
    }
    $writes = [];
    for ($screen = 1; $screen <= 3; ++$screen) {
        if ($screen === $missing) {
            continue;
        }
        $source = SOURCES + 0x20 * $screen;
        $writes[] = [WORLD + 0x16 * $screen + 0x1e, 4, $source];
        for ($index = 0; $index < 8; ++$index) {
            $positive = $random->below(16);
            $signed = $random->below(19) - 3;
            $value = [$positive, $signed][$random->below(2)];
            $writes[] = [$source + 2 * $index, 2, $value];
        }
    }
    $setup->apply($writes);
    $methods = [0 => 'overlay_patch_template_u16_pair', 0x1274 => 'reset_palette_owner_tables',
        0x12e0 => 'init_depth8_colour_state', 0x12fc => 'init_depth4_colour_state'];

    return ['name' => $name, 'routine' => $routine, 'method' => $methods[$routine], 'args' => $args, 'writes' => $setup->writes()];
}

try {
    $output = overlayFixtureOutput($argv, 'colour_setup');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures([
        colourSetupCase('patch template words', 0, [0xabcd1234]),
        colourSetupCase('palette tables: none yet, single screen', 0x1274),
        colourSetupCase('palette tables: three freed, multi-screen', 0x1274, multi: 1, existing: true),
        colourSetupCase('palette tables: three freed, single screen', 0x1274, existing: true),
        colourSetupCase('depth 8 set-up', 0x12e0, existing: true),
        colourSetupCase('depth 4 set-up, single screen', 0x12fc, seed: 1),
        colourSetupCase('depth 4 set-up, multi-screen', 0x12fc, multi: 1, seed: 2),
        colourSetupCase('depth 4 set-up, multi-screen, screen 2 without a source', 0x12fc, multi: 1, missing: 2, seed: 3),
    ]);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
