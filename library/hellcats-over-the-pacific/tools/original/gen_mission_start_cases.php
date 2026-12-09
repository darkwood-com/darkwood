<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/anchor_fixture_scene.php';

const MISSION_TEXT = 0x29f00;
const MISSION_PRINTF = 0x30000;
const MISSION_START_METHODS = [0x11c6 => 'widen_printf_format', 0x1234 => 'overlay_printf', 0x3aa4 => 'start_mission_scene'];

function missionTextCase(string $name, int $routine, string $text, array $args = []): array
{
    $writes = [
        ...clearedFixtureBuffers([MISSION_TEXT => 0x80, 0x20b4c => 0x80, 0x38000 => 0x100]),
        [0x1b5a0, 4, ANCHOR_WORLD], [ANCHOR_WORLD + 0x262, 4, MISSION_PRINTF], [0x38000, 4, 0x55],
    ];
    for ($index = 0; $index < strlen($text); ++$index) {
        $writes[] = [MISSION_TEXT + $index, 1, ord($text[$index])];
    }

    return ['name' => $name, 'routine' => $routine, 'method' => MISSION_START_METHODS[$routine],
        'args' => [MISSION_TEXT, ...$args], 'writes' => $writes, 'recordD0' => true];
}

function missionStartCase(string $name, int $index, bool $previous, int $frame = 1000): array
{
    $scene = 0x29000;
    $table = 0x29100;
    $object = 0x29400;
    $player = 0x29800;
    $playerObject = 0x2a000;
    $writes = [
        ...anchorSceneWrites([0, 0, 0]),
        ...clearedFixtureBuffers([$scene => 0x1100]),
        [0x1d6fc, 4, $scene], [$scene + 0x30, 4, $table], [0x1d700, 4, $previous ? $object + 0x80 : 0],
        [0x1b738, 4, $player], [$player, 4, $playerObject], [$player + 0x20, 2, 0x1234],
        [$player + 0x22, 2, -0x300], [$player + 0x24, 2, 0x0777],
        [$playerObject + 0x18, 4, 1000], [$playerObject + 0x1c, 4, 200], [$playerObject + 0x20, 4, -500],
        [0x1b838, 4, $frame], [ANCHOR_WORLD + 0xae, 2, 0], [ANCHOR_WORLD + 0x25e, 4, 0],
        [0x1c1e0, 4, 0], [0x1d858, 2, 5], [0x1d856, 2, 0],
    ];
    for ($entry = 0; $entry < 4; ++$entry) {
        $writes[] = [$table + 24 * $entry + 0x74, 4, $object + 0x40 * $entry];
    }
    for ($entry = 0; $entry < 5; ++$entry) {
        $address = $object + 0x40 * $entry;
        array_push($writes, [$address, 1, 4], [$address + 0x18, 4, 300 * $entry], [$address + 0x20, 4, -100 * $entry]);
    }
    foreach ($writes as &$write) {
        $write[2] &= (1 << (8 * $write[1])) - 1;
    }
    unset($write);

    return ['name' => $name, 'routine' => 0x3aa4, 'method' => MISSION_START_METHODS[0x3aa4], 'args' => [$index], 'writes' => $writes];
}

try {
    $output = overlayFixtureOutput($argv, 'mission_start');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures([
        missionTextCase('widen: %d and %x', 0x11c6, 'x=%d y=%x'),
        missionTextCase('widen: other conversions and text', 0x11c6, '%s %% %c 100%'),
        missionTextCase('widen: empty', 0x11c6, ''),
        missionTextCase('printf: widened format and five arguments', 0x1234, '%d,%x,%d', [1, -2, 0x30, 4, 5]),
        missionStartCase('mission 0, first start', 0, false),
        missionStartCase('mission 2, previous scene object deactivated', 2, true, 77),
    ], callLogs: [[MISSION_PRINTF, 0x38004, 6, 0, 4]], stackGuard: [STACK_TOP - 0x1000, STACK_TOP + 0x40]);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases'], includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
