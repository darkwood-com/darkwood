<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_session_layout.php';

function id02SessionCases(array $logs): iterable
{
    $a5 = SEGMENT_A5;
    $free = id02LogResults($logs)['jt'][0x212];
    $event = ID02_DATA + 0x100;
    $a7 = ['a7' => true];
    yield id02Case('begin session, plenty of memory', 'begin_overlay_session', 0x45a, [], [], fields: $a7);
    yield id02Case('begin session, short of memory', 'begin_overlay_session', 0x45a, [], [], [[$free, 4, 50000]], $a7);
    yield id02Case('free memory, sound on, short', 'ensure_free_memory_and_init_sound', 0x4c6, [], [], [[$free, 4, 400000]], $a7);
    yield id02Case('free memory, sound off', 'ensure_free_memory_and_init_sound', 0x4c6, [], [], [[$a5 - 0x12ee, 2, 0]], $a7);
    yield id02Case('session hooks', 'call_overlay_session_hooks', 0x930, [[4, 7], [4, 0xcafe]], [7, 0xcafe], fields: $a7);
    yield id02Case('updates: two for the window, then another', 'process_pending_update_events', 0x4d34, [], [], fields: $a7);
    yield id02Case('updates: none pending', 'process_pending_update_events', 0x4d34, [], [],
        fields: $a7 + ['call_logs' => id02WithLogResults($logs, ['trap' => [0xa970 => [0]]])]);
    foreach ([
        'update event for the window' => [[$event + 2, 4, SESSION_WINDOW]],
        'update event for another window' => [[$event + 2, 4, 0x4321]],
        'update event, window down' => [[$event + 2, 4, SESSION_WINDOW], [$a5 - 0x14c6, 2, 0]],
    ] as $label => $writes) {
        yield id02Case($label, 'handle_update_event', 0x4d6a, [[4, $event]], [$event], $writes, $a7);
    }
    foreach ([
        'redraw' => [], 'redraw, already drawn once' => [[$a5 - 0x12ea, 2, 1]],
        'redraw, no frame buffer' => [[$a5 - 0x1006, 4, 0]], 'redraw, no game' => [[$a5 - 0x12f8, 2, 0]],
    ] as $name => $writes) {
        yield id02Case($name, 'redraw_main_window', 0x4db0, [], [], $writes, $a7);
    }
}

try {
    $memoryStubs = id02MemoryStubs();
    $stubs = [...$memoryStubs, ...id02SessionStubs()];
    $logs = id02CallLogs($stubs, MEMORY_LOGS, MEMORY_LOG_STRIDE);
    $base = id02SessionWrites(id02CallLogs($memoryStubs, MEMORY_LOGS, MEMORY_LOG_STRIDE), $logs);
    recordSegmentFixture($argv, 'ID02', 'id02_session', $base, $logs, id02SessionCases($logs),
        memorySize: MEMORY_FIXTURE_SIZE, portVars: ['code_base' => SEGMENT_CODE]);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
