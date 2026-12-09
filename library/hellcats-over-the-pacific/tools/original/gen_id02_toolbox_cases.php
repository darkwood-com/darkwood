<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_fixture_layout.php';

const TOOLBOX_PORT = 0x15000;
const TOOLBOX_WINDOW = 0x15400;
const TOOLBOX_ALERT_HANDLE = 0x15500;
const TOOLBOX_ALERT_RECT = 0x15510;
const TOOLBOX_SOURCE_PORT = 0x15600;
const TOOLBOX_SOUND = 0x15800;
const TOOLBOX_LOGS = 0x16000;
const TOOLBOX_SOUND_SLOTS = SEGMENT_A5 - 0xd62;

function id02ToolboxStubs(): array
{
    return [
        ['jt', 0x272, [4], true, 0], ['jt', 0x27a, [4], true, 0], ['jt', 0x282, [4], true, 0], ['jt', 0x262, [4], true, 4],
        ['jt', 0x17a, [], false, 0], ['jt', 0x1ca, [2, 2, 2], false, 0],
        ['trap', 0xa873, [4], true, 0], ['trap', 0xaa00, [4], true, 0], ['trap', 0xa8df, [4, 4], true, 0, [0 => 2]],
        ['trap', 0xa89d, [4], true, 0], ['trap', 0xa89b, [2, 2], true, 0], ['trap', 0xa893, [2, 2], true, 0],
        ['trap', 0xa891, [2, 2], true, 0], ['trap', 0xa862, [4], true, 0], ['trap', 0xa863, [4], true, 0],
        ['trap', 0xa89c, [2], true, 0], ['trap', 0xaa3f, [4, 2, 2], true, 0], ['trap', 0xa8ec, [4, 2, 4, 4, 4, 4], true, 0],
        ['trap', 0xa8a2, [4], true, 0], ['trap', 0xa9f1, [4], true, 0], ['trap', 0xa928, [4], true, 0],
        ['trap', 0xa939, [2, 4], true, 0], ['trap', 0xa93a, [2, 4], true, 0], ['trap', 0xa937, [], true, 0],
        ['trap', 0xa801, [1, 4], true, 2], ['trap', 0xa91b, [1, 2, 2, 4], true, 0], ['trap', 0xa9a0, [2, 4], true, 4],
        ['trap', 0xa8a7, [2, 2, 2, 2, 4], true, 0], ['trap', 0xaa95, [2, 4, 4], true, 0],
    ];
}

function id02ToolboxBaseWrites(array $logs, array $result): array
{
    $a5 = SEGMENT_A5;
    $window = TOOLBOX_WINDOW;
    $writes = [
        [$result['jt'][0x1ca], 4, 0x5a5a1234], [$result['trap'][0xa9a0], 4, TOOLBOX_ALERT_HANDLE],
        [TOOLBOX_ALERT_HANDLE, 4, TOOLBOX_ALERT_RECT], [TOOLBOX_ALERT_RECT, 2, 40], [TOOLBOX_ALERT_RECT + 2, 2, 60],
        [TOOLBOX_ALERT_RECT + 4, 2, 200], [TOOLBOX_ALERT_RECT + 6, 2, 420], [$result['jt'][0x262], 4, TOOLBOX_SOUND],
        [$result['trap'][0xa801], 4, 0xffff], [TOOLBOX_PORT + 2, 4, 0x15100], [0x15100, 4, 0x15200],
        [TOOLBOX_PORT + 0x18, 4, 0x15300], [TOOLBOX_SOURCE_PORT + 2, 4, 0x15700], [0x15700, 4, 0x15710],
        [$a5 - 0x1680, 2, 0], [$a5 - 0x167e, 2, 0], [$a5 - 0x167c, 2, 768], [$a5 - 0x167a, 2, 1024], [0xbaa, 2, 20],
        [$window + 0x10, 2, 0x28], [$window + 0x12, 2, 0x10], [$window + 0x14, 2, 0x1e0], [$window + 0x16, 2, 0x280],
        [$a5 - 0x14ca, 4, $window], [$a5 - 0x14c6, 2, 1], [$a5 - 0x14ae, 4, 0x1a100], [$a5 - 0x14aa, 4, 0x1a200],
        [$a5 - 0x2cc, 2, 0], [$a5 - 0x356, 4, 0x1a300], [$a5 - 0xc36, 4, 0x339a8], [$a5 - 0x14b2, 4, 0x1a400],
        [0x1a406, 2, 6],
    ];

    return [...id02BaseWrites(), ...clearedFixtureBuffers([TOOLBOX_LOGS => 0x100 * count($logs)]),
        ...$writes, ...clearedFixtureBuffers([TOOLBOX_SOUND_SLOTS => 4 * 20])];
}

function id02ToolboxCases(int $soundHandleResult): iterable
{
    $a5 = SEGMENT_A5;
    $data = ID02_DATA;
    $port = TOOLBOX_PORT;
    $source = TOOLBOX_SOURCE_PORT;
    $window = TOOLBOX_WINDOW;
    $slots = TOOLBOX_SOUND_SLOTS;
    foreach ([
        ['thick line', 'draw_thick_line_pixel_index_a5safe', 0xa42, [0x33, 0x10012, -5, 300, 0xffff0040], []],
        ['thick xor line', 'draw_thick_xor_line_a5safe', 0xa86, [7, -8, 0x20009, 10], []],
        ['pending colour entries', 'apply_pending_color_entries_a5safe', 0xc68, [], []],
        ['pending colour entries, none', 'apply_pending_color_entries_a5safe', 0xc68, [], [[0x1a406, 2, 0]]],
        ['blit to the current port', 'blit_pixels_via_port_a5safe', 0xe3e, [$source, 0x40000, $data, 0, $data + 8], []],
        ['blit to another port', 'blit_pixels_via_port_a5safe', 0xe3e, [$source, 0x50000, $data, $port, $data + 8], []],
        ['open offscreen port', 'open_offscreen_cport_a5safe', 0xe9e, [$port, 0x140, 0x60000, $data],
            [[$data, 2, 10], [$data + 2, 2, 20], [$data + 4, 2, 250], [$data + 6, 2, 340]]],
        ['open offscreen port, row bytes with bit 15', 'open_offscreen_cport_a5safe', 0xe9e, [$port, 0x18010, 0, $data],
            [[$data, 2, -4], [$data + 2, 2, -8], [$data + 4, 2, 4], [$data + 6, 2, 8]]],
        ['segment 3 entry and unload', 'run_segment3_entry_and_unload_a5safe', 0x197c, [], []],
    ] as [$name, $method, $routine, $args, $writes]) {
        yield id02Case($name, $method, $routine, array_map(static fn (int $arg): array => [4, $arg], $args), $args, $writes);
    }
    foreach ([1, 8] as $depth) {
        yield id02Case("paint rect index 3 depth $depth", 'paint_rect_color_index_a5safe', 0xfa0,
            [[4, $data], [4, 0x10003]], [$data, 0x10003], [[$a5 - 0x137a, 2, $depth]]);
    }
    $release = [];
    foreach ([0, 3, 19] as $index) {
        $release[] = [$slots + 4 * $index, 4, 0x18000 + 0x40 * $index];
    }
    yield id02Case('release sound slots', 'release_sound_slots', 0x1e68, [], [], $release);
    yield id02Case('release sound slots, handles not found', 'release_sound_slots', 0x1e68, [], [], [...$release, [$soundHandleResult, 4, 0]]);
    yield id02Case('release with no slots', 'release_sound_slots', 0x1e68, [], []);
    yield id02Case('lock sound slots', 'lock_sound_slots', 0x20be, [], [],
        [[$slots + 4, 4, TOOLBOX_SOUND + 8], [$slots + 28, 4, TOOLBOX_SOUND + 56], [TOOLBOX_SOUND + 8, 4, 0x19000], [TOOLBOX_SOUND + 56, 4, 0x19800]]);
    foreach ([
        ['game window activated', $window, 0x0103, []], ['deactivate', $window, 0x0102, []], ['another window', 0x15900, 3, []],
        ['flag off', $window, 3, [[$a5 - 0x14c6, 2, 0]]], ['no game window', 0, 3, [[$a5 - 0x14ca, 4, 0]]],
    ] as [$label, $message, $modifiers, $writes]) {
        yield id02Case("activate: $label", 'handle_activate_event', 0x2fa0,
            [[2, 8], [4, $message], [4, 12345], [4, 0x00400080], [2, $modifiers]], [8, $message, 12345, 0x00400080, $modifiers], $writes);
    }
    foreach ([[3, 1], [3, 0], [0, 1], [0, 0]] as [$item, $enable]) {
        yield id02Case("menu item $item enable $enable", 'set_menu_item_enabled', 0x3590,
            [[4, 0x1a500], [2, $item], [2, $enable]], [0x1a500, $item, $enable]);
    }
    yield id02Case('shutdown sound', 'shutdown_sound', 0x4318, [], []);
    yield id02Case('shutdown sound, not running', 'shutdown_sound', 0x4318, [], [], [[$a5 - 0xc38, 2, 0]]);
    foreach ([
        ['position window (fits)', 'position_window_on_screen', 0x435e, []],
        ['position tall window', 'position_window_on_screen', 0x435e, [[$window + 0x14, 2, 0x330]]],
        ['position window on a small odd screen', 'position_window_on_screen', 0x435e,
            [[$a5 - 0x167c, 2, 341], [$a5 - 0x167a, 2, 513], [$window + 0x16, 2, 0x281]]],
    ] as [$name, $method, $routine, $writes]) {
        yield id02Case($name, $method, $routine, [[4, $window]], [$window], $writes);
    }
    yield id02Case('position alert (third)', 'position_alert_template', 0x442e, [[2, 129]], [129]);
    yield id02Case('position tall alert (half)', 'position_alert_template', 0x442e, [[2, 130]], [130], [[TOOLBOX_ALERT_RECT + 4, 2, 700]]);
    yield id02Case('centre window', 'centre_window_on_screen', 0x4582, [[4, $window]], [$window]);
    yield id02Case('centre window with odd sizes', 'centre_window_on_screen', 0x4582, [[4, $window]], [$window], [[0xbaa, 2, 21], [$window + 0x12, 2, -3]]);
    yield id02Case('detach palette', 'detach_window_palette', 0x4610, [], [], [[$a5 - 0x2cc, 2, 8]]);
    yield id02Case('detach palette, no window', 'detach_window_palette', 0x4610, [], [], [[$a5 - 0x14ca, 4, 0], [$a5 - 0x2cc, 2, 8]]);
    foreach ([[4, 0], [8, 4], [1, 8], [2, 4], [8, 8]] as [$depth, $current]) {
        yield id02Case("palette for depth $depth (was $current)", 'select_palette_for_depth', 0x462c, [], [],
            [[$a5 - 0x137a, 2, $depth], [$a5 - 0x2cc, 2, $current]]);
    }
}

try {
    $logs = id02CallLogs(id02ToolboxStubs(), TOOLBOX_LOGS, 0x100);
    $result = id02LogResults($logs);
    recordSegmentFixture($argv, 'ID02', 'id02_toolbox', id02ToolboxBaseWrites($logs, $result), $logs,
        id02ToolboxCases($result['jt'][0x262]), recordStackTop: false);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
