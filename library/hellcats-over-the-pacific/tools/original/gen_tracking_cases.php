<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const TRACK = 0x8c10;
const WORLD = 0x23000;
const PLAYER_CONTROLLER = 0x24000;
const PLAYER = 0x24800;
const TARGET_CONTROLLER = 0x25000;
const TARGET = 0x25800;
const SHOT_CONTROLLER = 0x25900;
const SHOT = 0x25a00;
const PARACHUTE_CONTROLLER = 0x25b00;
const PARACHUTE = 0x25c00;
const FRAME = 1000;

function trackingCases(): iterable
{
    $base = [
        ...clearedFixtureBuffers([
            WORLD => 0x300, PLAYER_CONTROLLER => 0x700, PLAYER => 0x80, TARGET_CONTROLLER => 0x80, TARGET => 0x80,
            SHOT_CONTROLLER => 0x40, SHOT => 0x80, PARACHUTE_CONTROLLER => 0x700, PARACHUTE => 0x80,
        ]),
        [0x1b5a0, 4, WORLD], [0x1b738, 4, PLAYER_CONTROLLER], [PLAYER_CONTROLLER, 4, PLAYER],
        [PLAYER + 8, 4, PLAYER_CONTROLLER], [TARGET_CONTROLLER, 4, TARGET], [SHOT_CONTROLLER, 4, SHOT],
        [0x1b838, 4, FRAME], [0x1b870, 2, 1], [0x1b86e, 2, 60], [0x1b880, 4, 0], [0x1b884, 4, 0], [0x1b888, 4, 0],
        [0x24d1c, 4, 0], [0x1b87c, 4, 0], [0x1b87a, 2, 0], [0x1b734, 4, 0], [0x1c1e0, 4, 0], [0x1d858, 2, 8],
        [PLAYER + 0x18, 4, 50000], [PLAYER + 0x1c, 4, 3000], [PLAYER + 0x20, 4, 20000], [PLAYER_CONTROLLER + 0x22, 2, 0x0400],
        [TARGET + 0x18, 4, 56000], [TARGET + 0x1c, 4, 3500], [TARGET + 0x20, 4, 26000],
        [TARGET_CONTROLLER + 0x22, 2, 0x0600], [TARGET_CONTROLLER + 0x20, 2, 0x3f00],
        [0x1d838, 4, 40000], [0x1d834, 4, 4000], [0x1d830, 4, 10000], [0x1d81c, 4, 30], [0x1d818, 4, -5 & 0xffffffff], [0x1d814, 4, 40],
        [0x24d28, 4, 47000], [0x24d24, 4, 3600], [0x24d20, 4, 16000], [0x24d1a, 2, 0x0100], [0x24d18, 2, 0x0200],
        [SHOT + 0x18, 4, 60000], [SHOT + 0x1c, 4, 2500], [SHOT + 0x20, 4, 30000], [SHOT + 0x40, 4, FRAME - 5],
        [PARACHUTE_CONTROLLER, 4, PARACHUTE], [PARACHUTE + 8, 4, PARACHUTE_CONTROLLER], [PARACHUTE + 0x1c, 4, 5000], [PARACHUTE + 0x18, 4, 50500],
    ];
    $cases = [
        'glide toward the goal' => [],
        'follow just ended: steps re-aimed' => [[0x1b884, 4, TARGET_CONTROLLER]],
        'new hold on the designated aircraft, turned away: behind the player' => [[0x1b888, 4, TARGET_CONTROLLER], [TARGET_CONTROLLER + 0x22, 2, 0x2400]],
        'designated aircraft heading close: forward-point test' => [[0x1b888, 4, TARGET_CONTROLLER]],
        'designated aircraft heading close, pointed at the player' => [
            [0x1b888, 4, TARGET_CONTROLLER], [TARGET_CONTROLLER + 0x22, 2, 0x2000], [PLAYER_CONTROLLER + 0x22, 2, 0x1e00],
        ],
        'hold running on another aircraft: counts down' => [[0x1b888, 4, PLAYER_CONTROLLER], [0x1b884, 4, TARGET_CONTROLLER], [0x24d1c, 4, 7]],
        'designated aircraft too far: glide' => [[0x1b888, 4, TARGET_CONTROLLER], [TARGET + 0x18, 4, 400000]],
        'player shot past its start: look at it' => [[0x1b880, 4, SHOT_CONTROLLER]],
        'player shot not started yet' => [[0x1b880, 4, SHOT_CONTROLLER], [SHOT + 0x40, 4, FRAME + 3]],
        'replay state 3: no glide' => [[0x1b870, 2, 3]],
        'frames reach 0x1e: state 3' => [[0x1b86e, 2, 0x1f]],
        'end, not crashed: -1' => [[0x1b86e, 2, 1]],
        'end, crashed without a parachute: 1' => [[0x1b86e, 2, 1], [PLAYER_CONTROLLER + 0x684, 1, 4]],
        'end, crashed with a parachute: bail-out outcome' => [[0x1b86e, 2, 1], [PLAYER_CONTROLLER + 0x684, 1, 4], [0x1b87c, 4, PARACHUTE_CONTROLLER]],
        'end in host mode 2: no result' => [[0x1b86e, 2, 1], [WORLD + 0x98, 2, 2]],
    ];
    foreach ($cases as $name => $writes) {
        yield ['name' => $name, 'routine' => TRACK, 'method' => 'update_tracking_camera', 'args' => [],
            'writes' => [...$base, ...$writes], 'recordD0' => true];
    }
}

try {
    $output = overlayFixtureOutput($argv, 'tracking');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(trackingCases());
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases'], includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
