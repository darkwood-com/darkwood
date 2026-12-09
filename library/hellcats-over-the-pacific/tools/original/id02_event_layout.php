<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_display_layout.php';

const EVENT_MEMORY_SIZE = 0x70000;
const EVENT_ID01 = 0x6f000;
const EVENT_OVERLAY_ENTRY = 0x3a900;
const EVENT_MISSION_HOOK = 0x3aa00;
const EVENT_FLIGHT_HOOKS = [
    -0x106e => [0x3ac00, [4], 0], -0x106a => [0x3ad00, [4, 4], 2], -0x1086 => [0x3ae00, [], 4],
    -0x108e => [0x3af00, [], 0], -0x108a => [0x3b000, [], 0],
];
const EVENT_MONOCHROME = [[DISPLAY_DEVICES[1] + 0xb0, 2, 1], [SEGMENT_A5 - 0x137a, 2, 1]];

function id02Event(int $what, int $message = 0, int $where = 0, int $modifiers = 0): array
{
    return [($what << 16) | ($message >> 16), ($message & 0xffff) << 16, (0x1234 << 16) | ($where >> 16),
        (($where & 0xffff) << 16) | $modifiers];
}

function id02EventStubs(): array
{
    $stubs = [
        ['trap', 0xa9b4, [], true, 0], ['trap', 0xa9b3, [4, 4], true, 0], ['trap', 0xa92c, [4, 4], true, 2, [0 => ['out', SESSION_WINDOW]], [3]],
        ['trap', 0xa93d, [4], true, 4], ['trap', 0xa93e, [2], true, 4], ['trap', 0xa91e, [4, 4], true, 2], ['trap', 0xa938, [2], true, 0],
        ['trap', 0xa913, [4, 1, 4, 2, 1, 4, 4, 4], true, 4, [5 => 'pstr']], ['trap', 0xa887, [2], true, 0], ['trap', 0xa975, [], true, 4],
        ['trap', 0xa884, [4], true, 0, [0 => 'pstr']], ['trap', 0xa924, [], true, 4], ['trap', 0xa939, [2, 4], true, 0],
        ['trap', 0xa93a, [2, 4], true, 0], ['trap', 0xa937, [], true, 0], ['trap', 0xa945, [1, 2, 4], true, 0], ['trap', 0xa928, [4], true, 0],
        ['jt', 0x242, [4], true, 4], ['jt', 0x172, [], false, 0], ['addr', EVENT_OVERLAY_ENTRY, [4, 4], false, 0],
        ['local', 0x4d24, [], false, 0], ['trap', 0xa86a, [4], true, 2], ['trap', 0xa86b, [4], true, 2],
        ['trap', 0xa874, [4], true, 0, [0 => ['out', 0x13000]]],
        ['trap', 0xa946, [4, 2, 4], true, 0, [0 => ['out', 0x03444131]]], ['trap', 0xa9b6, [4], true, 2],
        ['trap', 0xa9c2, [2], true, 2], ['trap', 0xa9c8, [2], true, 0],
        ['jt', 0x132, [], false, 2], ['jt', 0x82, [], false, 2], ['jt', 0x162, [], false, 0],
        ['jt', 0x1da, [], false, 0], ['jt', 0xda, [2, 4], false, 2], ['jt', 0x10a, [], false, 0], ['jt', 0x13a, [], false, 2],
        ['jt', 0x102, [], false, 0], ['addr', EVENT_MISSION_HOOK, [4], false, 0], ['local', 0x2da0, [], false, 0],
        ['local', 0x2eaa, [], false, 0], ['local', 0x4a4, [], false, 0], ['trap', 0xa91f, [4], true, 0],
        ['trap', 0xaa31, [4], true, 0], ['trap', 0xa972, [4], true, 0, [0 => ['out', 0x00640032]]],
        ['trap', 0xa999, [2], true, 0], ['trap', 0xa850, [], true, 0],
        ['jt', 0x9a, [], false, 0], ['jt', 0x122, [], false, 0], ['jt', 0x17a, [], false, 0], ['jt', 0x1fa, [2], true, 0],
    ];
    foreach (EVENT_FLIGHT_HOOKS as [$address, $sizes, $result]) {
        $stubs[] = ['addr', $address, $sizes, false, $result];
    }

    return $stubs;
}

function id02EventSetup(): array
{
    $a5 = SEGMENT_A5;
    $memoryStubs = id02MemoryStubs();
    $sessionStubs = [...$memoryStubs, ...id02SessionStubs()];
    $displayStubs = [...$sessionStubs, ...id02DisplayStubs()];
    $stubs = [...$displayStubs, ...id02EventStubs()];
    $logs = id02CallLogs($stubs, MEMORY_LOGS, MEMORY_LOG_STRIDE);
    $result = id02LogResults($logs);
    $displayLogs = id02CallLogs($displayStubs, MEMORY_LOGS, MEMORY_LOG_STRIDE);
    $displayWrites = id02DisplayWrites(id02CallLogs($memoryStubs, MEMORY_LOGS, MEMORY_LOG_STRIDE),
        id02CallLogs($sessionStubs, MEMORY_LOGS, MEMORY_LOG_STRIDE), $displayLogs, id02LogResults($displayLogs));
    $base = [
        ...array_filter($displayWrites, static fn (array $write): bool => $write[0] !== DISPLAY_SWITCH_SLOT),
        [DISPLAY_SWITCH_SLOT, 4, EVENT_ID01 + 0xbe], [$a5 + 0x32, 2, 0x4ef9], [$a5 + 0x34, 4, EVENT_ID01 + 0xaa],
        ...id02ExpandedLogWrites(count($displayLogs), count($logs)),
        [$result['trap'][0xa93d], 4, 0x00810003], [$result['trap'][0xa93e], 4, 0x00820005],
        [$result['trap'][0xa91e], 4, 0x100], [$result['trap'][0xa913], 4, 0x17900], [$result['trap'][0xa975], 4, 0x55aa],
        [$result['trap'][0xa924], 4, SESSION_WINDOW], [$result['jt'][0x242], 4, 0x10],
        [$a5 - 0x1012, 4, EVENT_OVERLAY_ENTRY - 0x15300], [$result['addr'][EVENT_FLIGHT_HOOKS[-0x106a][0]], 4, 5],
        [$a5 - 0x13a8, 4, 0x17d90], [0x17d90, 4, 0x17da0],
    ];
    foreach (EVENT_FLIGHT_HOOKS as $offset => [$address]) {
        $base[] = [$a5 + $offset, 4, $address];
    }
    array_push($base,
        [$a5 - 0x109a, 4, EVENT_MISSION_HOOK], [$result['jt'][0x132], 4, 1], [$result['jt'][0x82], 4, 1],
        [$result['jt'][0x13a], 4, 2], [$result['jt'][0xda], 4, 3], [$a5 - 0x1022, 4, 0x10], [$a5 - 0x101e, 4, 8],
        [$a5 - 0x101a, 4, 0x20], [$a5 - 0x1040, 4, 0x15340], [$a5 - 0x1036, 4, DISPLAY_HANDLES[1]],
        [$a5 - 0xd72, 4, ID02_DATA + 0x40], [$a5 - 0xd6e, 4, ID02_DATA + 0x60],
    );
    foreach ([0x15318 => str_repeat("\x55", 0x20), 0x15340 => str_repeat("\x66", 0x10),
        $a5 - 0xc50 => "\x05Oops!", ID02_DATA + 0x40 => "\x05Error", ID02_DATA + 0x60 => "\x04File"] as $address => $data) {
        array_push($base, ...segmentByteWrites($address, $data));
    }

    return [$base, $logs, $stubs];
}

function id02EventCaseFields(array $logs, ?array $events = null, ?int $part = null, ?int $found = null, array $results = []): array
{
    $fields = ['a7' => true];
    if ($events === null && $part === null && $found === null && $results === []) {
        return $fields;
    }
    foreach ($logs as &$entry) {
        [$kind, $key] = $entry;
        if ($kind === 'trap' && $key === 0xa970 && $events !== null) {
            $entry[6] = [0 => ['outseq', array_column($events, 0)]];
            $entry[7] = array_map(static fn (array $event): int => $event[1] ? 0x100 : 0, $events);
        }
        if ($kind === 'trap' && $key === 0xa92c) {
            if ($part !== null) {
                $entry[7] = [$part];
            }
            if ($found !== null) {
                $entry[6] = [0 => ['out', $found]];
            }
        }
        if (isset($results[$kind][$key])) {
            $entry[7] = $results[$kind][$key];
        }
    }
    unset($entry);

    return $fields + ['call_logs' => $logs];
}

function writeId02EventFixture(array $argv, string $suite, array $base, array $logs, iterable $cases): void
{
    recordSegmentFixture($argv, 'ID02', 'id02_'.$suite, $base, $logs, $cases, memorySize: EVENT_MEMORY_SIZE,
        includeId01: true, portVars: ['code_base' => SEGMENT_CODE], id01Address: EVENT_ID01);
}
