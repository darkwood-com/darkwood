<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_event_layout.php';

function id02EventCases(array $logs): iterable
{
    $a5 = SEGMENT_A5;
    $depth = $a5 - 0x137a;
    $windowDown = [$a5 - 0x14c6, 2, 0];
    $a7 = ['a7' => true];
    yield id02Case('refresh: same device and depth', 'refresh_display_if_changed', 0x29f2, [], [], EVENT_MONOCHROME, $a7);
    yield id02Case('refresh: another main device', 'refresh_display_if_changed', 0x29f2, [], [],
        [...EVENT_MONOCHROME, [$a5 - 0x1036, 4, 0]], $a7);
    yield id02Case('refresh: depth changed', 'refresh_display_if_changed', 0x29f2, [], [],
        [EVENT_MONOCHROME[0], [$depth, 2, 4]], $a7);
    yield id02Case('refresh: depth changed, window down', 'refresh_display_if_changed', 0x29f2, [], [],
        [EVENT_MONOCHROME[0], [$depth, 2, 4], $windowDown], $a7);
    yield id02Case('reset overlay state', 'reset_overlay_state', 0x212a, [], [], EVENT_MONOCHROME, $a7);
    yield id02Case('reset overlay state, empty blocks', 'reset_overlay_state', 0x212a, [], [],
        [...EVENT_MONOCHROME, [$a5 - 0x101a, 4, 0]], id02EventCaseFields($logs, results: ['jt' => [0x242 => [0]]]));
    yield id02Case('view size option unchanged', 'set_view_size_option', 0x35bc, [[2, 1]], [1], fields: $a7);
    yield id02Case('view size option 2', 'set_view_size_option', 0x35bc, [[2, 2]], [2], fields: $a7);
    yield id02Case('resource file error box', 'show_resource_file_error_box', 0x2e36, [], [], fields: $a7);

    $sequence = [
        [id02Event(0), false], [id02Event(6, SESSION_WINDOW), true], [id02Event(6, 0x1234), true],
        [id02Event(8, SESSION_WINDOW, 0, 3), true], [id02Event(2), true], [id02Event(4), true], [id02Event(7), true],
    ];
    foreach (['key down' => id02Event(3, 0x41), 'mouse down' => id02Event(1), 'auto key' => id02Event(5, 0x42)] as $name => $event) {
        yield id02Case("wait: events then $name", 'wait_for_click_or_key', 0x2db8, [], [], EVENT_MONOCHROME,
            id02EventCaseFields($logs, [...$sequence, [$event, true]]));
    }
    yield id02Case('wait: update with the window down', 'wait_for_click_or_key', 0x2db8, [], [],
        [...EVENT_MONOCHROME, $windowDown], id02EventCaseFields($logs, [[id02Event(6, SESSION_WINDOW), true], [id02Event(3), true]]));

    $record = ID02_DATA + 0x100;
    $writes = EVENT_MONOCHROME;
    foreach (id02Event(1, where: 0x00500060) as $index => $value) {
        $writes[] = [$record + 4 * $index, 4, $value];
    }
    foreach ([
        ['menu bar', 1], ['system window', 2], ['content', 3], ['drag', 4], ['grow', 5], ['close box', 6],
        ['close box released outside', 6, null, ['trap' => [0xa91e => [0]]]],
        ['close box of another window', 6, 0x1234], ['desk', 0],
    ] as $case) {
        [$name, $part] = $case;
        yield id02Case("mouse down: $name", 'handle_mouse_down', 0x2f1e, [[4, $record]], [$record], $writes,
            id02EventCaseFields($logs, part: $part, found: $case[2] ?? null, results: $case[3] ?? []));
    }
    foreach ([
        ['no event', id02Event(0), false, [], null],
        ['mouse down in the menu bar', id02Event(1, where: 0x00050010), true, [], 1],
        ['mouse up', id02Event(2), true, [], null], ['command key', id02Event(3, 0x0151, modifiers: 0x100), true, [], null],
        ['plain key', id02Event(3, 0x51), true, [], null], ['command auto key', id02Event(5, 0x00f1, modifiers: 0x180), true, [], null],
        ['key up', id02Event(4), true, [], null], ['update of the window', id02Event(6, SESSION_WINDOW), true, [], null],
        ['update, window down', id02Event(6, SESSION_WINDOW), true, [$windowDown], null],
        ['update of another window', id02Event(6, 0x4444), true, [], null],
        ['activate', id02Event(8, SESSION_WINDOW, modifiers: 3), true, [], null], ['deactivate', id02Event(8, SESSION_WINDOW, modifiers: 1), true, [], null],
        ['disk event', id02Event(7), true, [], null], ['update after a depth change', id02Event(6, SESSION_WINDOW), true, [EVENT_MONOCHROME[0], [$depth, 2, 4]], null],
    ] as [$name, $event, $got, $writes, $part]) {
        yield id02Case("poll: $name", 'poll_and_dispatch_event', 0x2fd4, [], [], [...EVENT_MONOCHROME, ...$writes],
            id02EventCaseFields($logs, [[$event, $got]], part: $part));
    }
}

try {
    [$base, $logs] = id02EventSetup();
    writeId02EventFixture($argv, 'events', $base, $logs, id02EventCases($logs));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
