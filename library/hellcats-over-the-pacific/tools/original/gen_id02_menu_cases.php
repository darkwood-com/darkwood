<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_fixture_layout.php';

const MENU_WINDOW = 0x15000;
const MENU_SETTINGS_HANDLE = 0x15100;
const MENU_SETTINGS = 0x15200;
const MENU_LOGS = 0x40000;
const MENU_LOG_STRIDE = 0x1000;

function id02MenuStubs(): array
{
    return [
        ['trap', 0xa862, [4], true, 0], ['trap', 0xa863, [4], true, 0], ['trap', 0xa8a5, [4, 4], true, 0, [1 => 2]],
        ['trap', 0xa893, [2, 2], true, 0], ['trap', 0xa888, [2], true, 0], ['trap', 0xa88d, [2], true, 2],
        ['trap', 0xa884, [4], true, 0], ['trap', 0xa89a, [4], true, 0, [0 => ['out', 0x00140050]]],
        ['trap', 0xa894, [2, 2], true, 0], ['trap', 0xa885, [2, 2, 4], true, 0], ['trap', 0xa924, [], true, 4],
        ['trap', 0xa939, [2, 4], true, 0], ['trap', 0xa93a, [2, 4], true, 0], ['trap', 0xa937, [], true, 0],
        ['trap', 0xa945, [1, 2, 4], true, 0],
    ];
}

function id02MenuBaseWrites(array $logs, array $result): array
{
    $a5 = SEGMENT_A5;
    $writes = [
        [$result['trap'][0xa88d], 4, 7], [$result['trap'][0xa924], 4, MENU_WINDOW],
        [$a5 - 0x1372, 2, 640], [$a5 - 0x1370, 2, 480],
        [$a5 - 0xde2, 4, 0x16000], [$a5 - 0xdde, 4, 0x16010], [$a5 - 0xdda, 4, 0x16020], [$a5 - 0xdd6, 4, 0x16030],
        [$a5 - 0x14da, 2, 60], [$a5 - 0x14d8, 2, 150], [$a5 - 0x14d6, 2, 240], [$a5 - 0x14d4, 2, 330],
        [$a5 - 0x14d2, 2, 35], [$a5 - 0x14d0, 2, 21], [$a5 - 0x14ce, 2, 28], [$a5 - 0x14cc, 2, 28],
        [$a5 - 0xc4a, 4, 0x16100], [$a5 - 0xc46, 4, 0x16200], [$a5 - 0xc42, 4, 0x16300], [$a5 - 0xc3e, 4, 0x16400],
        [$a5 - 0x13ac, 4, MENU_SETTINGS_HANDLE], [MENU_SETTINGS_HANDLE, 4, MENU_SETTINGS],
        [MENU_WINDOW + 0x6c, 2, 8], [$a5 - 0xc3a, 2, 0], [$a5 - 0x102f, 1, 1], [$a5 - 0x137a, 2, 8],
    ];
    foreach ([3 => 1, 5 => 0, 7 => 1, 9 => 0, 0xe => 2, 0x10 => 3, 0x13 => 1, 0x15 => 0, 0x17 => 1, 0x19 => 0, 0x1b => 1] as $offset => $value) {
        $writes[] = [MENU_SETTINGS + $offset, in_array($offset, [0xe, 0x10], true) ? 2 : 1, $value];
    }

    return [...id02BaseWrites(), ...clearedFixtureBuffers([MENU_LOGS => MENU_LOG_STRIDE * count($logs), 0x15000 => 0x1000]), ...$writes];
}

function id02MenuFlags(int $playing = 0, int $state = 0, int $paused = 0, int $mode = 0, int $buffer = 0,
    int $missionResult = 0, int $busy = 0, int $frontKind = 8, int $depth = 8, int $lastDeskAccessory = 0): array
{
    $a5 = SEGMENT_A5;

    return [
        [$a5 - 0x102e, 2, $playing], [$a5 - 0x12f8, 2, $state], [$a5 - 0x12f0, 2, $paused], [$a5 - 0x14c4, 2, $mode],
        [$a5 - 0x1006, 4, $buffer], [$a5 - 0x12b4, 2, $missionResult], [$a5 - 0x1032, 2, $busy], [$a5 - 0x12d4, 2, $busy],
        [MENU_WINDOW + 0x6c, 2, $frontKind], [$a5 - 0x137a, 2, $depth], [$a5 - 0xc3a, 2, $lastDeskAccessory],
    ];
}

function id02MenuCases(int $frontWindowResult): iterable
{
    foreach ([
        'status line layout (three columns 0)' => [ID02_DATA, 0, 0, 0, 1, 0],
        'status line layout (three columns 1)' => [ID02_DATA, 0, 0, 0, 1, 1],
        'status column 0' => [ID02_DATA, 0, 2, 5, 0, 0],
        'status column 2' => [ID02_DATA, 2, 2, 5, 0, 0],
        'status column 3' => [ID02_DATA, 3, 2, 5, 0, 0],
    ] as $label => $args) {
        yield id02Case($label, 'draw_text_in_columns_a5safe', 0x1308, array_map(static fn (int $arg): array => [4, $arg], $args), $args);
    }
    foreach ([
        'idle' => id02MenuFlags(),
        'playing state 1' => id02MenuFlags(playing: 1, state: 1, buffer: 1),
        'playing paused, mode 1' => id02MenuFlags(playing: 1, state: 1, paused: 1, mode: 1, buffer: 1, missionResult: 1),
        'playing unpaused, mode 1' => id02MenuFlags(playing: 1, state: 4, mode: 1, buffer: 1, missionResult: 1),
        'state 2 with a buffer' => id02MenuFlags(playing: 1, state: 2, buffer: 1, missionResult: 1),
        'state 3, busy, depth 4' => id02MenuFlags(playing: 1, state: 3, busy: 1, depth: 4),
        'desk accessory in front' => id02MenuFlags(frontKind: -3),
        'desk accessory still in front' => id02MenuFlags(frontKind: -3, lastDeskAccessory: 1),
        'no front window, state 0 mode 2' => [...id02MenuFlags(playing: 1, mode: 2, frontKind: 0), [$frontWindowResult, 4, 0]],
        'not playing, state 5' => id02MenuFlags(state: 5, mode: 1),
    ] as $label => $writes) {
        yield id02Case("menus: $label", 'update_menu_items', 0x3174, [], [], $writes);
    }
}

try {
    $logs = id02CallLogs(id02MenuStubs(), MENU_LOGS, MENU_LOG_STRIDE);
    $result = id02LogResults($logs);
    recordSegmentFixture($argv, 'ID02', 'id02_menu', id02MenuBaseWrites($logs, $result), $logs,
        id02MenuCases($result['trap'][0xa924]), memorySize: 0x60000);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
