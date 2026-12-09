<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_event_layout.php';

const STARTUP_PASSES = 2;
const STARTUP_LOOP_POLL = 0x30f0;
const STARTUP_MENU_HANDLE = 0x17d80;
const STARTUP_OVERLAY_HANDLE = 0x17d90;
const STARTUP_ENV_COLOUR = [0x00020011, 0x07010003, 0x00010000, 0];
const STARTUP_ENV_PLAIN = [0x00020011, 0x06070001, 0, 0];

function id02StartupLogs(array $eventStubs): array
{
    $stubs = [
        ...$eventStubs,
        ['jt', 0x222, [], false, 0], ['jt', 0x292, [], false, 0], ['jt', 0x202, [2, 2], true, 0],
        ['jt', 0x592, [], false, 0], ['jt', 0xf2, [], false, 2], ['jt', 0x1f2, [4, 2], true, 2, [0 => ['out', STARTUP_ENV_COLOUR]]],
        ['jt', 0x1e2, [], false, 2], ['trap', 0xa994, [], true, 2], ['trap', 0xa86e, [4], true, 0],
        ['trap', 0xa8fe, [], true, 0], ['trap', 0xa912, [], true, 0], ['trap', 0xa930, [], true, 0], ['trap', 0xa9cc, [], true, 0],
        ['trap', 0xa97b, [4], true, 0], ['trap', 0xaa28, [], true, 4], ['trap', 0xa9ab, [4, 2, 4, 4], true, 0],
        ['trap', 0xa9b0, [4], true, 0], ['trap', 0xa9a2, [4], true, 0],
        ['trap', 0xa9bf, [2], true, 4, [], [0x17e10, 0x17e20, 0x17e30, 0x17e40, 0x17e50]],
        ['trap', 0xa935, [2, 4], true, 0], ['trap', 0xa94d, [4, 4], true, 0], ['local', 0x1b42, [], false, 0],
    ];
    $stubs = array_values(array_filter($stubs, static fn (array $stub): bool => $stub[0] !== 'trap' || $stub[1] !== 0xa9a0));
    $stubs[] = ['trap', 0xa9a0, [2, 4], true, 4, [], [MEMORY_ALERT_HANDLE]];

    return id02CallLogs($stubs, MEMORY_LOGS, MEMORY_LOG_STRIDE);
}

function id02StartupWrites(array $eventWrites, array $eventLogs, array $logs): array
{
    $a5 = SEGMENT_A5;
    $lastLogAddress = MEMORY_LOGS + MEMORY_LOG_STRIDE * count($eventLogs);
    $base = array_values(array_filter($eventWrites, static fn (array $write): bool =>
        !in_array($write[0], [DISPLAY_SWITCH_SLOT, SEGMENT_A5 + 0x34], true)
        && ($write[0] < MEMORY_LOGS || $write[0] >= $lastLogAddress)
    ));
    $old = id02LogResults($eventLogs);
    $new = id02LogResults($logs);
    $moved = [];
    foreach ($old as $kind => $slots) {
        foreach ($slots as $key => $address) {
            if (isset($new[$kind][$key])) {
                $moved[$address] = $new[$kind][$key];
            }
        }
    }
    $defaults = [];
    foreach ($eventWrites as [$address, $width, $value]) {
        if (isset($moved[$address]) && $value !== 0) {
            $defaults[] = [$moved[$address], $width, $value];
        }
    }

    return [
        ...$base, [DISPLAY_SWITCH_SLOT, 4, EVENT_ID01 + 0xbe], [$a5 + 0x34, 4, EVENT_ID01 + 0xaa],
        ...clearedFixtureBuffers([MEMORY_LOGS => MEMORY_LOG_STRIDE * count($logs)]), ...$defaults,
        [$new['trap'][0xaa28], 4, 0x0badcafe], [$new['jt'][0xf2], 4, 1], [$new['jt'][0x1e2], 4, 0],
        [$new['trap'][0xa994], 4, 0x2a], [$a5 - 0x14ca, 4, SESSION_WINDOW],
        ...segmentByteWrites($a5 - 0xc78, "\x06Pilot!"), ...segmentByteWrites($a5 - 0xc90, "\x03Opt"),
        ...segmentByteWrites($a5 - 0xc66, "\x03Map"), [STARTUP_OVERLAY_HANDLE, 4, STARTUP_OVERLAY_HANDLE + 0x10],
    ];
}

function id02StartupCaseFields(array $logs, array $resources, ?array $environment, array $results): array
{
    $results['trap'][0xa9a0] = $resources;
    $logs = id02WithLogResults($logs, $results);
    foreach ($logs as &$entry) {
        if ($entry[0] === 'jt' && $entry[1] === 0x1f2 && $environment !== null) {
            $entry[6] = [0 => ['out', $environment]];
        }
    }
    unset($entry);

    return ['a7' => true, 'call_logs' => $logs];
}

function id02StartupCases(array $logs): iterable
{
    $resources = [STARTUP_MENU_HANDLE, DISPLAY_SETTINGS_HANDLE, STARTUP_OVERLAY_HANDLE];
    foreach ([
        ['init: colour, resources present', 0x2bbc, [], $resources, null, []],
        ['init: 68000 without colour', 0x2bbc, [], $resources, STARTUP_ENV_PLAIN, []],
        ['init: settings resources missing', 0x2bbc, [], [STARTUP_MENU_HANDLE, 0, 0], null, []],
        ['init: MENU missing', 0x2bbc, [], [0, DISPLAY_SETTINGS_HANDLE, STARTUP_OVERLAY_HANDLE], null, []],
        ['init: system check fails', 0x2bbc, [], $resources, null, ['jt' => [0xf2 => [0]]]],
        ['main: two passes', 0x309a, [], $resources, null, []],
        ['main: a mission at once', 0x309a, [], $resources, null, ['jt' => [0x1e2 => [1]]]],
        ['main: flag on a 2-bit screen (no game)', 0x309a, [[DISPLAY_DEVICES[1] + 0xb0, 2, 2]], $resources, null, ['jt' => [0x1e2 => [1]]]],
    ] as [$name, $routine, $writes, $resourcesForCase, $environment, $results]) {
        yield id02Case($name, $routine === 0x309a ? 'main' : 'initialize_application', $routine, [], [],
            [...EVENT_MONOCHROME, ...$writes], id02StartupCaseFields($logs, $resourcesForCase, $environment, $results));
    }
}

try {
    [$eventWrites, $eventLogs, $eventStubs] = id02EventSetup();
    $logs = id02StartupLogs($eventStubs);
    recordSegmentFixture($argv, 'ID02', 'id02_startup', id02StartupWrites($eventWrites, $eventLogs, $logs), $logs, id02StartupCases($logs),
        memorySize: EVENT_MEMORY_SIZE, includeId01: true, portVars: ['code_base' => SEGMENT_CODE, 'event_loop_passes' => STARTUP_PASSES],
        id01Address: EVENT_ID01, stopBefore: [SEGMENT_CODE + STARTUP_LOOP_POLL, STARTUP_PASSES]);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
