<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_session_layout.php';

const DISPLAY_DEVICES = [0x17000, 0x17100, 0x17200];
const DISPLAY_HANDLES = [0x17080, 0x17180, 0x17280];
const DISPLAY_WINDOW = 0x17800;
const DISPLAY_SETTINGS_HANDLE = 0x17c00;
const DISPLAY_SETTINGS = 0x17c10;
const DISPLAY_ID01 = 0x5c000;
const DISPLAY_SWITCH_SLOT = SEGMENT_A5 + 0x3c;
const DISPLAY_HOOKS = [-0x10a2 => 0x3a500, -0x1092 => 0x3a600, -0x104e => 0x3a700, -0x1096 => 0x3a800];

function id02DisplayStubs(): array
{
    $handles = DISPLAY_HANDLES;

    return [
        ['jt', 0x2da, [], true, 2], ['jt', 0x232, [4], true, 4], ['trap', 0xaa29, [], true, 4],
        ['trap', 0xaa2a, [], true, 4, [], [$handles[1], $handles[1]]],
        ['trap', 0xaa2b, [4], true, 4, [], [$handles[1], $handles[2], 0, $handles[1], $handles[2], 0]],
        ['trap', 0xa916, [4], true, 0], ['trap', 0xa91d, [1, 2, 2, 4], true, 0],
        ['trap', 0xaa45, [4, 1, 4, 2, 1, 4, 4, 4], true, 4, [5 => 'pstr', 6 => 2]],
        ['trap', 0xaa91, [2, 2, 4, 2], true, 4, [], [0x17a00, 0x17b00]],
        ['trap', 0xa873, [4], true, 0], ['trap', 0xa878, [2, 2], true, 0],
        ['trap', 0xaa9e, [2, 2, 2, 4], true, 0, [-1 => 'digest']], ['trap', 0xaa9c, [4, 2, 4], true, 0, [-1 => 'digest']],
        ['trap', 0xaa95, [1, 4, 4], true, 0], ['jt', 0x1b2, [], false, 0], ['jt', 0x1aa, [4, 2, 2, 2, 2], false, 2],
        ['jt', 0x1d2, [], false, 4], ['local', 0xd24, [4], false, 0],
        ...array_map(static fn (int $address): array => ['addr', $address, [], false, 0], array_values(DISPLAY_HOOKS)),
    ];
}

function id02DisplayWrites(array $memoryLogs, array $sessionLogs, array $logs, array $result): array
{
    $a5 = SEGMENT_A5;
    $writes = [
        ...id02SessionWrites($memoryLogs, $sessionLogs), ...id02ExpandedLogWrites(count($sessionLogs), count($logs)),
        ...clearedFixtureBuffers([0x17000 => 0x1000]),
    ];
    foreach (DISPLAY_HOOKS as $offset => $address) {
        $writes[] = [$a5 + $offset, 4, $address];
    }
    array_push($writes,
        [$a5 + 0x3a, 2, 0x4ef9], [DISPLAY_SWITCH_SLOT, 4, DISPLAY_ID01 + 0xbe],
        [$result['trap'][0xaa29], 4, DISPLAY_HANDLES[0]], [$result['jt'][0x232], 4, 0x17e00], [$result['trap'][0xaa45], 4, DISPLAY_WINDOW],
        [$result['jt'][0x1aa], 4, 1], [$result['jt'][0x1d2], 4, 0xabcde0],
        [$a5 - 0x13ac, 4, DISPLAY_SETTINGS_HANDLE], [DISPLAY_SETTINGS_HANDLE, 4, DISPLAY_SETTINGS],
        [$a5 - 0x137e, 2, 640], [$a5 - 0x137c, 2, 460], [$a5 - 0x137a, 2, 8], [$a5 - 0xd76, 4, ID02_DATA],
        [$a5 - 0x102e, 2, 1], [$a5 - 0x2cc, 2, 0], [$a5 - 0x1346, 4, 0x17d00], [$a5 - 0x134a, 2, 3],
    );
    array_push($writes, ...segmentByteWrites($a5 - 0xc92, "\x04Game"));
    foreach ([[0, -640, 480, 0], [0, 0, 480, 640], [0, 640, 480, 1280]] as $index => $rect) {
        array_push($writes, ...id02MaskedWrites(id02DeviceWrites(DISPLAY_DEVICES[$index], $index, ...$rect)));
    }
    foreach ([1 => 0x400000, 2 => 0x410000] as $index => $base) {
        $record = $a5 - 0x136e + 0x16 * $index;
        array_push($writes, [$record, 4, DISPLAY_HANDLES[$index]], [$record + 0xa, 4, $base], [$record + 0xe, 2, 0x280]);
    }
    foreach ([
        2 => 1, 4 => 2, 6 => 3, 8 => 4, 0xa => 5, 0xc => 1, 0xe => 1, 0x10 => 6, 0x12 => 7, 0x14 => 8, 0x16 => 9,
        0x18 => 10, 0x1a => 11, 0x1c => 0, 0x22 => 12, 0x24 => 13,
    ] as $offset => $value) {
        $writes[] = [DISPLAY_SETTINGS + $offset, 2, $value];
    }

    return $writes;
}
