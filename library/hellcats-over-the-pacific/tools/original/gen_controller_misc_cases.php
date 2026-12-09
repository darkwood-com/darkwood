<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const DESTROY_PLUME = 0x116c8;
const DESTROY_GROUND_FIRE = 0x1711c;
const DESTROY_SHADOW = 0x18922;
const EFFECT_PRE_RENDER = 0x1278a;
const FACE_CAMERA = 0x12718;
const FOLLOW_CAMERA = 0x19b10;
const CREATE_TYPE10 = 0x12f72;
const IMPACT_1_IN_16 = 0x1688e;
const FILL_ANGLES = 0xdf78;
const FILL_FLAGS = 0xdfb2;
const CONTROLLER = 0x24000;
const OBJECT = 0x24800;
const OWNER = 0x24900;
const OTHER = 0x24a00;
const OTHER_CONTROLLER = 0x24b00;
const HEAP_BLOCK = 0x2c000;

function miscControllerCase(string $name, int $routine, array $args, array $extra = [], bool $recordD0 = false): array
{
    $writes = [
        ...clearedFixtureBuffers([CONTROLLER => 0x620, OBJECT => 0x80, OWNER => 0x80, OTHER => 0x80, OTHER_CONTROLLER => 0x620, HEAP_BLOCK => 0x800]),
        [0x1b870, 2, 0], [CONTROLLER, 4, OBJECT], [OBJECT + 8, 4, CONTROLLER], [OTHER + 8, 4, OTHER_CONTROLLER], [OWNER + 3, 1, 5],
        [OBJECT + 0x18, 4, 1000], [OBJECT + 0x1c, 4, 2000], [OBJECT + 0x20, 4, 3000],
        [0x1d838, 4, 50000], [0x1d834, 4, 4000], [0x1d830, 4, -20000 & 0xffffffff],
        [0x1d80e, 2, 0x1234], [0x1d810, 2, 0xff00], [0x20b40, 4, 0],
        [0x20c58, 4, 0], [0x20c5c, 4, HEAP_BLOCK], [0x20c60, 4, 0x20c58],
        [HEAP_BLOCK, 4, 0x100], [HEAP_BLOCK + 4, 4, 0x20c58],
        ...$extra,
    ];

    return ['name' => $name, 'routine' => $routine, 'args' => $args, 'writes' => $writes, 'recordD0' => $recordD0];
}

function miscControllerCases(): iterable
{
    yield miscControllerCase('destroy plume: owner loses a reference', DESTROY_PLUME, [CONTROLLER], [[CONTROLLER + 0x3c, 4, OWNER]]);
    yield miscControllerCase('destroy plume: no owner', DESTROY_PLUME, [CONTROLLER]);
    yield miscControllerCase('destroy ground fire: owner loses a reference', DESTROY_GROUND_FIRE, [CONTROLLER], [[CONTROLLER + 0x50, 4, OWNER]]);
    yield miscControllerCase('destroy ground fire: reference wraps below 0', DESTROY_GROUND_FIRE, [CONTROLLER], [[CONTROLLER + 0x50, 4, OWNER], [OWNER + 3, 1, 0]]);
    yield miscControllerCase('destroy shadow: owner loses a reference', DESTROY_SHADOW, [CONTROLLER], [[CONTROLLER + 0x32, 4, OWNER]]);
    yield miscControllerCase('destroy shadow: no owner', DESTROY_SHADOW, [CONTROLLER]);

    foreach ([0 => 'nothing', 1 => 'nothing', 2 => 'faces the camera', 3 => 'nothing'] as $kind => $result) {
        yield miscControllerCase("pre-render kind $kind: $result", EFFECT_PRE_RENDER, [CONTROLLER], [[CONTROLLER + 0x32, 1, $kind]]);
    }
    yield miscControllerCase('face_object_to_camera directly (returns 0)', FACE_CAMERA, [CONTROLLER], [[0x1d80e, 2, 0x8001], [0x1d810, 2, 0]], recordD0: true);
    yield miscControllerCase('follow camera: camera above the floor', FOLLOW_CAMERA, [CONTROLLER], [[CONTROLLER + 0x32, 4, 300], [CONTROLLER + 0x36, 4, 12000], [CONTROLLER + 0x3a, 4, -700 & 0xffffffff]]);
    yield miscControllerCase('follow camera: camera below the floor, no climb', FOLLOW_CAMERA, [CONTROLLER], [[CONTROLLER + 0x32, 4, 300], [CONTROLLER + 0x36, 4, 15000], [CONTROLLER + 0x3a, 4, 700]]);
    yield miscControllerCase('follow camera: exactly at floor - 10000', FOLLOW_CAMERA, [CONTROLLER], [[CONTROLLER + 0x36, 4, 14000]]);
    yield miscControllerCase('create type10 singleton (heap, published)', CREATE_TYPE10, [OBJECT, 0x10], [[OBJECT + 4, 4, 0x40]], recordD0: true);
    yield miscControllerCase('impact 1 in 16: no hit (returns the rng)', IMPACT_1_IN_16, [OBJECT, OTHER], recordD0: true);
    yield miscControllerCase('impact 1 in 16: hit (rng cursor 0x2603c)', IMPACT_1_IN_16, [OBJECT, OTHER], [[0x26008, 4, 0x2603c]], recordD0: true);
    yield miscControllerCase('impact 1 in 16: hit on a ship during a replay (ignored)', IMPACT_1_IN_16, [OBJECT, OTHER], [[0x26008, 4, 0x2603c], [0x1b870, 2, 1]], recordD0: true);
    yield miscControllerCase('fill pose history angles', FILL_ANGLES, [CONTROLLER + 0x32, 0x11112222, 0x3333, 0xffff8001]);
    yield miscControllerCase('fill pose history flags', FILL_FLAGS, [CONTROLLER + 0x32, 0xabcd0440]);
}

try {
    $output = overlayFixtureOutput($argv, 'controller_misc');
    if ($output === null) {
        exit(0);
    }
    $definitions = [];
    $capture = [];
    foreach (miscControllerCases() as $case) {
        $capture[] = $case['recordD0'];
        $case['recordD0'] = true;
        $definitions[] = $case;
    }
    $fixture = overlayFixtures($definitions);
    $results = $fixture['cases'];
    $methods = [FILL_ANGLES => 'fill_pose_history_angles', FILL_FLAGS => 'fill_pose_history_flags'];
    foreach ($fixture['cases'] as $index => &$case) {
        if (!$capture[$index]) {
            unset($case['d0']);
        }
        if (isset($methods[$case['routine']])) {
            $case['method'] = $methods[$case['routine']];
        }
    }
    unset($case);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($results, includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
