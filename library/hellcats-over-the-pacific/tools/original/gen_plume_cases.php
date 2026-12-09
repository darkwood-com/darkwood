<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const PRE_RENDER = 0x11a70;
const FREE = 0x11776;
const TRAILING = 0x11920;
const CONTROLLER = 0x24000;
const OBJECT = 0x24200;
const VERTICES = 0x24300;
const FRAME = 1000;

function plumeCases(): iterable
{
    $base = [
        ...clearedFixtureBuffers([CONTROLLER => 0xc0, OBJECT => 0x80, VERTICES => 0x60]),
        [CONTROLLER, 4, OBJECT], [OBJECT + 0x44, 4, VERTICES], [0x1b838, 4, FRAME], [0x1d80e, 2, 0x0e00],
        [OBJECT + 0x40, 4, FRAME - 100], [CONTROLLER + 0x34, 2, 600], [CONTROLLER + 0x38, 4, FRAME - 1],
    ];
    for ($vertex = 0; $vertex < 8; ++$vertex) {
        $baseAddress = VERTICES + 12 * $vertex;
        array_push($base, [$baseAddress, 4, 0x1111 * ($vertex + 1)], [$baseAddress + 4, 4, 0x77], [$baseAddress + 8, 4, 0x2222 * ($vertex + 1)]);
    }
    for ($point = 0; $point < 8; ++$point) {
        $address = CONTROLLER + 0x40 + 12 * $point;
        array_push($base, [$address, 4, 5000 + 300 * $point], [$address + 4, 4, 2000 - 40 * $point], [$address + 8, 4, (-7000 + 90 * $point) & 0xffffffff]);
    }
    $preRender = [
        'free plume: old, random heights' => [],
        'free plume: faces the camera, lays out a width of 900' => [[CONTROLLER + 0x32, 2, 1], [CONTROLLER + 0x36, 2, 900]],
        'free plume: negative odd width -301' => [[CONTROLLER + 0x36, 2, -301 & 0xffff]],
        'free plume: young (age 12) scales the heights' => [[OBJECT + 0x40, 4, FRAME - 12]],
        'free plume: appears later (age -20, abs)' => [[OBJECT + 0x40, 4, FRAME + 20]],
        'free plume: age 44 is scaled' => [[OBJECT + 0x40, 4, FRAME - 44]],
        'free plume: age 45 is not scaled' => [[OBJECT + 0x40, 4, FRAME - 45]],
        'free plume: negative height' => [[CONTROLLER + 0x34, 2, -333 & 0xffff], [OBJECT + 0x40, 4, FRAME - 7]],
        'free plume: already shaped this frame' => [[CONTROLLER + 0x38, 4, FRAME], [CONTROLLER + 0x36, 2, 64]],
        'free plume: age wraps the word (65536 + 10)' => [[OBJECT + 0x40, 4, FRAME - 0x1000a]],
        'trailing plume: newest point 0' => [[CONTROLLER + 0x3c, 4, 0x25000], [CONTROLLER + 0xa0, 2, 0]],
        'trailing plume: newest point 6 (wraps)' => [[CONTROLLER + 0x3c, 4, 0x25000], [CONTROLLER + 0xa0, 2, 6]],
        'trailing plume: other rng (cursor 0x26050)' => [[CONTROLLER + 0x3c, 4, 0x25000], [CONTROLLER + 0xa0, 2, 3], [0x26008, 4, 0x26050]],
    ];
    foreach ($preRender as $name => $writes) {
        yield ['name' => $name, 'routine' => PRE_RENDER, 'args' => [CONTROLLER], 'writes' => [...$base, ...$writes]];
    }
    yield ['name' => 'shape_free_plume directly (returns 0)', 'routine' => FREE, 'args' => [CONTROLLER],
        'writes' => [...$base, [CONTROLLER + 0x36, 2, 40]], 'recordD0' => true];
    yield ['name' => 'shape_trailing_plume directly (returns 0)', 'routine' => TRAILING, 'args' => [CONTROLLER],
        'writes' => [...$base, [CONTROLLER + 0xa0, 2, 7]], 'recordD0' => true];
}

try {
    $output = overlayFixtureOutput($argv, 'plume');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(plumeCases());
    foreach ($fixture['cases'] as &$case) {
        if (isset($case['d0'])) {
            // Keep the historical field order in the emitted fixture.
            $d0 = $case['d0'];
            unset($case['d0']);
            $case['method'] = $case['routine'] === FREE ? 'shape_free_plume' : 'shape_trailing_plume';
            $case['d0'] = $d0;
        }
    }
    unset($case);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
