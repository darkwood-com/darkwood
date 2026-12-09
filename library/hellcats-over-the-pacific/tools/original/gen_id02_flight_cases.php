<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_event_layout.php';

function id02FlightCase(array $logs, string $name, array $keys, array $events = [], array $writes = [], array $results = [],
    bool $windowUp = false): array
{
    $keyHook = EVENT_FLIGHT_HOOKS[-0x106a][0];
    $results['addr'] = array_replace([$keyHook => $keys], $results['addr'] ?? []);
    $results['trap'] = array_replace([0xa975 => range(1000, 2596, 4)], $results['trap'] ?? []);
    $base = $windowUp ? EVENT_MONOCHROME : [...EVENT_MONOCHROME, [SEGMENT_A5 - 0x14c6, 2, 0]];

    return id02Case("flight: $name", 'run_flight_session', 0x4fc, [], [], [...$base, ...$writes],
        id02EventCaseFields($logs, $events === [] ? [[id02Event(0), false]] : $events, results: $results));
}

function id02FlightCommandEvents(array $keys): array
{
    $events = [];
    foreach ($keys as $key) {
        $events[] = [id02Event(4, $key, modifiers: 0x100), true];
        $events[] = [id02Event(0), false];
    }

    return $events;
}

function id02FlightCases(array $logs): iterable
{
    $a5 = SEGMENT_A5;
    $none = [id02Event(0), false];
    $mouseHook = EVENT_FLIGHT_HOOKS[-0x1086][0];
    yield id02FlightCase($logs, 'quit at once', [5]);
    yield id02FlightCase($logs, 'three frames, then quit', [0, 0, 5]);
    yield id02FlightCase($logs, 'window already up (updates processed)', [5], [[id02Event(6, SESSION_WINDOW), true], $none], windowUp: true);
    yield id02FlightCase($logs, 'plain key, then result 7 restarts', [7, 5], [[id02Event(3, 0x61), true], $none]);
    yield id02FlightCase($logs, 'command keys T, 3, then Q', [0, 0], id02FlightCommandEvents([0x54, 0x33, 0x51]));
    yield id02FlightCase($logs, 'command keys S, E, t, 5, q', [0, 0, 0, 0], id02FlightCommandEvents([0x53, 0x45, 0x74, 0x35, 0x71]));
    yield id02FlightCase($logs, 'command key without a case', [0, 5], [...id02FlightCommandEvents([0x5a]), $none]);
    yield id02FlightCase($logs, 'command key down', [5], [[id02Event(3, 0x51, modifiers: 0x100), true], $none]);
    yield id02FlightCase($logs, 'update and activate in flight', [0, 5], [
        $none, [id02Event(6, SESSION_WINDOW), true], [id02Event(8, SESSION_WINDOW, modifiers: 3), true], [id02Event(7), true], $none,
    ]);
    yield id02FlightCase($logs, 'mouse hook asks twice', [0, 0, 6, 5], writes: [[$a5 - 0x1030, 2, 1]], results: ['addr' => [$mouseHook => [1]]]);
    yield id02FlightCase($logs, 'mouse hook quiet', [0, 5], writes: [[$a5 - 0x1030, 2, 1]], results: ['addr' => [$mouseHook => [0]]]);
    yield id02FlightCase($logs, 'result 2 restarts', [2, 5]);
    yield id02FlightCase($logs, 'result 4: paused dialog', [4, 5]);
    yield id02FlightCase($logs, 'result 9 restarts at once', [9, 5]);
    yield id02FlightCase($logs, 'result 1 restarts after the hook', [0x101, 5]);
    yield id02FlightCase($logs, 'conclude declines', [8], results: ['jt' => [0xda => [0]]]);
    yield id02FlightCase($logs, 'result 3 returns', [3]);
    yield id02FlightCase($logs, 'pilot status changed', [5], writes: [[$a5 - 0x12b4, 2, 3], [$a5 - 0x13a4, 2, 1]]);
    yield id02FlightCase($logs, 'two-screen flag, mouse moved', [0, 5],
        writes: [[$a5 - 0x12d4, 2, 1], [$a5 - 0x1032, 2, 1], [$a5 - 0x14f8, 4, 0x00640032]]);
}

try {
    [$base, $logs] = id02EventSetup();
    writeId02EventFixture($argv, 'flight', $base, $logs, id02FlightCases($logs));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
