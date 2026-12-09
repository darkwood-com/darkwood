<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const RESOLVE = 0x877e;
const BAILOUT = 0x8952;
const REPLAY = 0x8fd4;
const METHODS = [RESOLVE => 'resolve_bailout_outcome', BAILOUT => 'update_bailout_view', REPLAY => 'begin_replay_view'];
const WORLD = 0x23000;
const PLAYER_CONTROLLER = 0x24000;
const PLAYER = 0x24800;
const PLAYER_RECORD = 0x24900;
const PARACHUTE_CONTROLLER = 0x25000;
const PARACHUTE = 0x25800;
const FACILITY = 0x25900;
const FACILITY_CONTROLLER = 0x25a00;
const FACILITY_RECORD = 0x25b00;
const FRAME = 1000;

function viewBase(): array
{
    $writes = [
        ...clearedFixtureBuffers([
            WORLD => 0x300, PLAYER_CONTROLLER => 0x700, PLAYER => 0x80, PLAYER_RECORD => 0x80,
            PARACHUTE_CONTROLLER => 0x700, PARACHUTE => 0x80, FACILITY => 0x80, FACILITY_CONTROLLER => 0x40, FACILITY_RECORD => 0x20,
        ]),
        [0x1b5a0, 4, WORLD], [0x1b738, 4, PLAYER_CONTROLLER], [PLAYER_CONTROLLER, 4, PLAYER],
        [PLAYER_CONTROLLER + 4, 4, PLAYER_RECORD], [PLAYER + 8, 4, PLAYER_CONTROLLER],
        [0x1b87c, 4, PARACHUTE_CONTROLLER], [PARACHUTE_CONTROLLER, 4, PARACHUTE], [PARACHUTE + 8, 4, PARACHUTE_CONTROLLER],
        [0x1b838, 4, FRAME], [0x1b87a, 2, 0], [0x1b734, 4, 0], [0x1c1e0, 4, 0], [0x1d858, 2, 1],
        [0x1b870, 2, 0], [0x1b86c, 2, 1], [0x1b884, 4, 0], [0x1b888, 4, 0],
        [PLAYER + 0x18, 4, 50000], [PLAYER + 0x1c, 4, 3000], [PLAYER + 0x20, 4, 20000],
        [PARACHUTE + 0x18, 4, 51000], [PARACHUTE + 0x1c, 4, 2000], [PARACHUTE + 0x20, 4, 21000],
        [PARACHUTE + 0x40, 4, FRAME - 200], [0x1d838, 4, 40000], [0x1d834, 4, 4000], [0x1d830, 4, 10000],
        [0x24d1a, 2, 0x100], [0x24d18, 2, 0x200],
    ];
    for ($index = 0; $index < 75; ++$index) {
        foreach ([PLAYER_CONTROLLER + 0x36, PARACHUTE_CONTROLLER + 0x32] as $entry => $ring) {
            $address = $ring + $index * 0x14;
            array_push($writes, [$address, 4, 50000 + 100 * $index + 7 * $entry], [$address + 4, 4, 3000 - 10 * $index],
                [$address + 8, 4, 20000 + 50 * $index], [$address + 0xe, 2, (0x80 * $index) & 0x3fff]);
        }
    }

    return $writes;
}

function viewFacility(int $type): array
{
    return [[0x1b734, 4, 1], [0x1b5a4, 4, FACILITY], [FACILITY + 8, 4, FACILITY_CONTROLLER],
        [FACILITY_CONTROLLER + 4, 4, FACILITY_RECORD], [FACILITY_RECORD, 2, $type], [FACILITY + 0xc, 4, 100000],
        [FACILITY + 0x18, 4, 50000], [FACILITY + 0x20, 4, 20000]];
}

function viewCases(): iterable
{
    $base = viewBase();
    foreach (['open country' => [], 'near an enemy facility' => viewFacility(0x12), 'near a friendly facility' => viewFacility(0x13)] as $kind => $facility) {
        foreach ([0x2600c, 0x26020, 0x26034, 0x26048, 0x2605c] as $cursor) {
            yield ['name' => sprintf('outcome %s, rng cursor 0x%x', $kind, $cursor), 'routine' => RESOLVE,
                'method' => METHODS[RESOLVE], 'args' => [], 'writes' => [...$base, ...$facility, [0x26008, 4, $cursor]], 'recordD0' => true];
        }
    }
    $cases = [
        ['outcome: hard landing (low, fast)', RESOLVE, [[PARACHUTE + 0x1c, 4, 0x300], [PARACHUTE_CONTROLLER + 0x614, 2, 0x600]]],
        ['outcome: verdict already set, abandoned intact aircraft', RESOLVE, [[WORLD + 0xd4, 2, 2], [0x1b87a, 2, 1]]],
        ['outcome: no verdict, abandoned intact aircraft (4)', RESOLVE, [[0x1b87a, 2, 1], [0x26008, 4, 0x26020]]],
        ['bailout view: high chute, behind it toward the aircraft', BAILOUT, [[PARACHUTE_CONTROLLER + 0x2e, 4, 0]]],
        ['bailout view: recent chute, aircraft too far: pose ring', BAILOUT, [
            [PARACHUTE + 0x40, 4, FRAME - 10], [PLAYER + 0x18, 4, 500000], [PARACHUTE_CONTROLLER + 0x60e, 2, 74],
        ]],
        ['bailout view: low old chute: pose ring', BAILOUT, [[PARACHUTE_CONTROLLER + 0x2e, 4, 1900], [PARACHUTE_CONTROLLER + 0x60e, 2, 5]]],
        ['bailout view: landed fast chute resolves', BAILOUT, [[PARACHUTE_CONTROLLER + 0x61e, 2, 1], [PARACHUTE_CONTROLLER + 0x614, 2, 0x601]]],
        ['bailout view: no parachute resolves', BAILOUT, [[0x1b87c, 4, 0]]],
        ['replay view: airborne side, contact-tracked player', REPLAY, [[PLAYER_CONTROLLER + 0x612, 2, 10], [PLAYER + 4, 4, 0x40]]],
        ['replay view: ground side, index 0 wraps, floor raised', REPLAY, [
            [PLAYER_CONTROLLER + 0x612, 2, 0], [0x1b86c, 2, 2], [PLAYER_CONTROLLER + 0x2e, 4, 3500],
            [0x1b884, 4, FACILITY_CONTROLLER], [FACILITY_CONTROLLER, 4, FACILITY],
        ]],
    ];
    foreach ($cases as [$name, $routine, $extra]) {
        yield ['name' => $name, 'routine' => $routine, 'method' => METHODS[$routine], 'args' => [],
            'writes' => [...$base, ...$extra], 'recordD0' => true];
    }
}

try {
    $output = overlayFixtureOutput($argv, 'view');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(viewCases());
    $results = $fixture['cases'];
    foreach ($fixture['cases'] as &$case) {
        if ($case['routine'] === REPLAY) {
            unset($case['d0']);
        }
    }
    unset($case);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($results, includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
