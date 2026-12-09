<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_fixture_layout.php';

const DIALOG_PORT = 0x15000;
const DIALOG_WINDOW = 0x15400;
const DIALOG_ALERT_HANDLE = 0x15500;
const DIALOG_ALERT_RECT = 0x15510;
const DIALOG_LOGS = 0x16000;

function id02DialogStubs(): array
{
    return [
        ['jt', 0x212, [], true, 4], ['jt', 0x302, [4], false, 0], ['jt', 0x2fa, [4], false, 0], ['jt', 0x232, [4], true, 4],
        ['trap', 0xa862, [4], true, 0], ['trap', 0xa863, [4], true, 0], ['trap', 0xa8ec, [4, 2, 4, 4, 4, 4], true, 0],
        ['trap', 0xaa00, [4], true, 0], ['trap', 0xa873, [4], true, 0], ['trap', 0xa8df, [4, 4], true, 0, [0 => 2]],
        ['trap', 0xa8cb, [], true, 4], ['trap', 0xa8cc, [], true, 0], ['trap', 0xa893, [2, 2], true, 0],
        ['trap', 0xa891, [2, 2], true, 0], ['trap', 0xa892, [2, 2], true, 0], ['trap', 0xa98b, [4, 4, 4, 4], true, 0, [2 => 'pstr']],
        ['trap', 0xa988, [4, 2], true, 2], ['trap', 0xa9a0, [2, 4], true, 4], ['trap', 0xa8a7, [2, 2, 2, 2, 4], true, 0],
        ['trap', 0xa97c, [4, 4, 2], true, 4], ['trap', 0xa915, [4], true, 0], ['trap', 0xa981, [4], true, 0],
        ['trap', 0xa983, [4], true, 0], ['trap', 0xa974, [], true, 2, [], [0, 0x100, 0x100, 0]], ['trap', 0xa91b, [1, 2, 2, 4], true, 0],
        ['trap', 0xa9bf, [2], true, 4], ['trap', 0xa935, [2, 4], true, 0],
        ['trap', 0xa94d, [4, 4], true, 0], ['trap', 0xa937, [], true, 0],
    ];
}

function id02DialogBaseWrites(array $logs, array $result): array
{
    $a5 = SEGMENT_A5;
    $writes = [
        [$result['jt'][0x212], 4, 0x123456], [$result['jt'][0x232], 4, DIALOG_PORT], [$result['trap'][0xa8cb], 4, 0x15600],
        [$result['trap'][0xa988], 4, 1], [$result['trap'][0xa9a0], 4, DIALOG_ALERT_HANDLE],
        [$result['trap'][0xa97c], 4, DIALOG_WINDOW], [$result['trap'][0xa9bf], 4, 0x15700],
        [DIALOG_ALERT_HANDLE, 4, DIALOG_ALERT_RECT], [DIALOG_ALERT_RECT, 2, 40], [DIALOG_ALERT_RECT + 2, 2, 60],
        [DIALOG_ALERT_RECT + 4, 2, 200], [DIALOG_ALERT_RECT + 6, 2, 420],
        [DIALOG_PORT + 2, 4, 0x15100], [0x15100, 4, 0x15200], [DIALOG_PORT + 0x18, 4, 0x15300],
        [$a5 - 0x1680, 2, 0], [$a5 - 0x167e, 2, 0], [$a5 - 0x167c, 2, 768], [$a5 - 0x167a, 2, 1024], [0xbaa, 2, 20],
        [DIALOG_WINDOW + 0x10, 2, 0x28], [DIALOG_WINDOW + 0x12, 2, 0x10], [DIALOG_WINDOW + 0x14, 2, 0xc8], [DIALOG_WINDOW + 0x16, 2, 0x190],
        [$a5 - 0x1372, 2, 640], [$a5 - 0x1370, 2, 480], [$a5 - 0x137e, 2, 16], [$a5 - 0x103a, 4, 0], [$a5 - 0xd12, 2, 0],
        [ID02_PORT + 0x34, 2, 12], [ID02_PORT + 0x36, 2, -7],
    ];
    foreach (range(-0xd0e, -0xd02, 2) as $offset) {
        $writes[] = [$a5 + $offset, 1, 0];
    }

    return [...id02BaseWrites(), ...clearedFixtureBuffers([DIALOG_LOGS => 0x100 * count($logs)]),
        ...id02MaskedWrites($writes), ...segmentByteWrites(ID02_DATA, "Out of memory\0")];
}

function id02DialogCases(): iterable
{
    $a5 = SEGMENT_A5;
    $d0 = ['d0' => 0xffffffff];
    foreach ([
        'first blit makes the port' => [], 'later blit reuses the port' => [[$a5 - 0x103a, 4, DIALOG_PORT]],
        'first blit at depth 4' => [[$a5 - 0x137a, 2, 4], [$a5 - 0x1372, 2, 321]],
    ] as $label => $writes) {
        foreach ([1, 2, 3] as $mode) {
            yield id02Case("$label, mode $mode", 'blit_offscreen_frame_to_window', 0xd3a,
                [[4, 0x40000], [4, 30], [4, 0x10050], [4, $mode]], [0x40000, 30, 0x10050, $mode], $writes);
        }
    }
    foreach ([[10, 20, 300, 400], [0, 0, 100, 50], [-5, 7, 9, -3]] as $args) {
        yield id02Case('notched poly '.implode(',', $args), 'build_notched_frame_poly', 0x10ce,
            array_map(static fn (int $value): array => [2, $value], $args), $args, fields: $d0);
    }
    foreach ([1, 8] as $depth) {
        yield id02Case("view frame outline depth $depth", 'draw_view_frame_outline', 0x16aa, [], [], [[$a5 - 0x137a, 2, $depth]]);
    }
    yield id02Case('free memory', 'freemem_a5safe', 0x1b14, [], [], fields: $d0);
    foreach ([[ID02_DATA, 0], [ID02_DATA, 1234], [ID02_DATA, -32768], [0, 7]] as [$message, $number]) {
        yield id02Case(sprintf('caution alert msg 0x%x number %d', $message, $number), 'show_caution_alert_with_number', 0x1d48,
            [[4, $message], [2, $number]], [$message, $number]);
    }
    yield id02Case('sound error dialog', 'show_sound_error_dialog_once', 0x1dd4, [], []);
    yield id02Case('sound error dialog already shown', 'show_sound_error_dialog_once', 0x1dd4, [], [], [[$a5 - 0xd12, 2, 1]]);
    yield id02Case('creating dialog', 'show_creating_panel_dialog', 0x1e32, [], [], fields: $d0);
    yield id02Case('install menus', 'install_menus', 0x30fa, [], []);
}

try {
    $logs = id02CallLogs(id02DialogStubs(), DIALOG_LOGS, 0x100);
    recordSegmentFixture($argv, 'ID02', 'id02_dialog', id02DialogBaseWrites($logs, id02LogResults($logs)), $logs, id02DialogCases());
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
