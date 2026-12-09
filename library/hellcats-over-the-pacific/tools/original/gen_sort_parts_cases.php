<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';
require_once __DIR__.'/fixture_random.php';

const SORT_WORLD = 0x27000;
const SORT_OBJECT = 0x27100;
const SORT_VERTICES = 0x27200;
const SORT_FACES = 0x27400;
const SORT_GROUPS = 0x27800;
const SORT_OWNERS = 0x27900;
const SORT_FACE_COUNT = 6;

function sortPartsCase(
    string $name,
    int $seed,
    int $parts = 5,
    int $lit = 0,
    ?array $groups = null,
    int $deferred = 0,
    array $owned = [],
    int $scale = 1,
): array {
    $random = new FixtureRandom($seed);
    $setup = new OverlayHeapSetup();
    $vertexCount = 3 + $parts;
    $setup->apply([
        ...clearedFixtureBuffers([SORT_WORLD => 0xc00]),
        [0x1b5a0, 4, SORT_WORLD], [SORT_WORLD + 0xaa, 2, $lit], [SORT_WORLD + 0xb4, 2, 0], [0x1d85a, 2, 1],
        [0x1da7c, 4, SORT_OWNERS], [0x1c1be, 2, 10], [0x1c1bc, 2, $deferred],
        [0x1d838, 4, 4000], [0x1d834, 4, 777], [0x1d830, 4, -2500],
        [SORT_OBJECT + 0x34, 2, $scale], [SORT_OBJECT + 0x36, 2, $vertexCount], [SORT_OBJECT + 0x38, 2, $parts],
        [SORT_OBJECT + 0x3a, 2, SORT_FACE_COUNT], [SORT_OBJECT + 0x44, 4, SORT_VERTICES],
        [SORT_OBJECT + 0x48, 4, SORT_FACES], [0x1b18c, 4, -0x7fffffff],
    ]);
    for ($index = 0; $index < 16; ++$index) {
        $setup->apply([[0x1b190 + 4 * $index, 4, 0x800 * $index]]);
    }
    for ($index = 0; $index < 3 * $vertexCount; ++$index) {
        $setup->apply([[SORT_VERTICES + 4 * $index, 4, $random->below(12001) - 6000]]);
    }
    $list = SORT_FACES + 32 * SORT_FACE_COUNT;
    $order = range(0, $parts - 1);
    // Keep the original seeded Fisher–Yates order used by Python random.shuffle.
    for ($index = $parts - 1; $index > 0; --$index) {
        $swap = $random->below($index + 1);
        [$order[$index], $order[$swap]] = [$order[$swap], $order[$index]];
    }
    foreach ($order as $index => $part) {
        $setup->apply([[$list + 2 * $index, 2, $part]]);
    }
    $colours = $list + 2 * $parts;
    for ($part = 0; $part < $parts; ++$part) {
        $colour = $colours + 6 * $part;
        $face = SORT_FACES + 32 * $part;
        $setup->apply([
            [$colour, 1, $random->below(256)], [$colour + 1, 1, $random->below(256)], [$colour + 2, 1, $random->below(256)],
            [$colour + 4, 2, [0, 3, 9][$random->below(3)]], [$face + 0xf, 1, 7 + $part], [$face + 2, 2, 0xeeee],
        ]);
        if (in_array($part, $owned, true)) {
            $setup->apply([[SORT_OWNERS + 4 * (7 + $part), 4, $face]]);
        }
    }
    if ($groups !== null) {
        $setup->apply([[SORT_OBJECT + 0x2c, 4, SORT_GROUPS], [SORT_GROUPS, 2, count($groups)]]);
        foreach ($groups as $index => [$count, $x, $z]) {
            $entry = $setup->allocate(0x20);
            $setup->apply([
                ...clearedFixtureBuffers([$entry => 0x20]), [$entry, 2, $count], [$entry + 4, 4, $x], [$entry + 8, 4, $z],
                [SORT_GROUPS + 4 + 4 * $index, 4, $entry],
            ]);
        }
    }

    return ['name' => $name, 'routine' => 0x1441a, 'method' => 'sort_group_parts_by_distance', 'args' => [SORT_OBJECT], 'writes' => $setup->writes()];
}

try {
    $output = overlayFixtureOutput($argv, 'sort_parts');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures([
        sortPartsCase('unlit, no groups: parts numbered far to near', 1),
        sortPartsCase('lit: bands, colours and owned slots', 2, lit: 1, owned: [0, 2, 4]),
        sortPartsCase('lit, nothing owned: slots dropped', 3, lit: 1),
        sortPartsCase('groups before, between and after the parts', 4, groups: [[2, 8000, 0], [1, 1000, 500], [3, -100, 50]]),
        sortPartsCase('all groups farther than every part (early exit)', 5, groups: [[1, 40000, 0], [2, 30000, 9000]]),
        sortPartsCase('all groups nearer than every part', 6, groups: [[1, 10, 0], [4, 0, 20]]),
        sortPartsCase('deferred free: word-0 entries freed', 7, groups: [[0, 5000, 0], [2, 3000, 0], [0, 10, 10]], deferred: 1),
        sortPartsCase('deferred free: every entry freed', 8, groups: [[0, 5000, 0]], deferred: 1),
        sortPartsCase('one part, lit, scale 3', 9, parts: 1, lit: 1, owned: [0], scale: 3),
    ], stackGuard: [STACK_TOP - 0x1000, STACK_TOP + 0x40]);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
