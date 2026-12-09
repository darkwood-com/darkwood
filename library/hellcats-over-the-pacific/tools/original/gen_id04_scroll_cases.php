<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id04_dialog_fixtures.php';

const SCROLL_TEXT_HANDLE = 0x11e00;
const SCROLL_CONTROL = 0x11e80;
const SCROLL_TEXT = 0x12100;
const SCROLL_SOUND_HANDLE = 0x11f80;
const SCROLL_CHANNEL = 0x11f40;
const SCROLL_SAVED_PORT = 0x11f00;
const SCROLL_SCORES = ID04_DATA + 0x400;
const SCROLL_ORDER = ID04_DATA + 0x500;
const SCROLL_RECT = ID04_DATA + 0x600;

function scrollEvent(int $what): array
{
    return [0 => ['out', $what, 2]];
}

function scrollEnvirons(int $processor, int $color): array
{
    return [0 => ['out', [0x00010000, $processor & 0xffff, $color << 16, 0]]];
}

function scrollStubs(): array
{
    return [
        id04GetDialogItemStub(), ['trap', 0xa8a3, [4], true, 0], ['trap', 0xa9d3, [4, 4], true, 0, [1 => 2]],
        ['trap', 0xa8a9, [2, 2, 4], true, 0, [2 => 2]], ['trap', 0xa89b, [2, 2], true, 0],
        ['trap', 0xa8a1, [4], true, 0, [0 => 2]], ['trap', 0xa960, [4], true, 2],
        ['trap', 0xa9dd, [4, 2, 2], true, 0], ['trap', 0xa965, [2, 4], true, 0], ['trap', 0xa963, [2, 4], true, 0],
        ['trap', 0xa9d0, [4], true, 0], ['trap', 0xa874, [4], true, 0, [0 => ['out', SCROLL_SAVED_PORT]]],
        ['trap', 0xa873, [4], true, 0], ['trap', 0xa9d2, [4, 4], true, 4, [0 => 2, 1 => 2]],
        ['trap', 0xa954, [4, 2, 2, 2, 2, 1, 4, 4, 4], true, 4, [7 => 2]], ['trap', 0xa8a8, [2, 2, 4], true, 0, [2 => 2]],
        ['trap', 0xa9cd, [4], true, 0], ['trap', 0xa955, [4], true, 0], ['trap', 0xa9de, [4, 4, 4], true, 0],
        ['trap', 0xa9aa, [4], true, 0], ['trap', 0xa9b0, [4], true, 0], ['trap', 0xa9a1, [4, 4], true, 4],
        ['trap', 0xa807, [4, 4, 2, 4], true, 2, [3 => ['out', SCROLL_CHANNEL]]],
        ['trap', 0xa805, [1, 4, 4], true, 2], ['trap', 0xa801, [1, 4], true, 2], ['trap', 0xa9a3, [4], true, 0],
        ['trap', 0xa9b4, [], true, 0], ['trap', 0xa970, [4, 2], true, 2, scrollEvent(1)], ['trap', 0xa88a, [2], true, 0],
        ['trap', 0xa88c, [4], true, 2], ['trap', 0xa88b, [4], true, 0, [0 => ['out', (12 << 16) | 3]]],
        ['trap', 0xa893, [2, 2], true, 0], ['trap', 0xa884, [4], true, 0],
        ['jt', 0x2ea, [4, 4], true, 2, [], [1, 0xffff, 0, 0xffff, 1, 0xffff]],
        ['jt', 0x272, [4], true, 0], ['jt', 0x27a, [4], true, 0], ['jt', 0x522, [4], false, 0],
        ['jt', 0x1f2, [4, 2], true, 2, scrollEnvirons(3, 1)], ['jt', 0x4ba, [4, 2], false, 0],
        ['trap', 0xa98e, [4, 4, 2, 2, 4], true, 0, [0 => 2]],
    ];
}

function scrollTextRecord(int $top, int $destination, int $lineHeight, int $lines, int $selection): array
{
    $text = SCROLL_TEXT;
    $writes = [
        [$text, 2, $destination], [$text + 2, 2, 10], [$text + 4, 2, $destination + 300], [$text + 6, 2, 200],
        [$text + 8, 2, $top], [$text + 0xa, 2, 10], [$text + 0xc, 2, $top + 100], [$text + 0xe, 2, 200],
        [$text + 0x18, 2, $lineHeight], [$text + 0x20, 2, $selection], [$text + 0x5e, 2, $lines],
    ];
    // TextEdit stores character offsets for each line and the end of the last line.
    for ($index = 0; $index < 64; ++$index) {
        $writes[] = [$text + 0x60 + 2 * $index, 2, $index <= $lines ? 7 * $index : 0x7fff];
    }

    return $writes;
}

function scrollWrites(array $logs, array $addresses): array
{
    $a5 = SEGMENT_A5;
    $trap = $addresses['trap'];
    $writes = [
        [$a5 + 0x3a, 2, 0x4ef9], [$a5 + 0x3c, 4, ID04_ID01_ADDRESS + 0xbe],
        [$a5 - 0x13a8, 4, ID04_ROSTER_HANDLE], [ID04_ROSTER_HANDLE, 4, ID04_ROSTER],
        [$a5 - 0x223a, 4, SCROLL_TEXT_HANDLE], [SCROLL_TEXT_HANDLE, 4, SCROLL_TEXT],
        [$a5 - 0x2236, 4, SCROLL_CONTROL], [$a5 - 0x2232, 2, 10],
        [$a5 - 0xe46, 4, 0x11a80], [$a5 - 0xe52, 4, 0x11ac0],
        [$a5 - 0x2152, 4, SCROLL_CHANNEL], [$a5 - 0x2156, 4, SCROLL_SOUND_HANDLE],
        [$trap[0xa9d2] - 4, 4, SCROLL_TEXT_HANDLE], [$trap[0xa954] - 4, 4, SCROLL_CONTROL],
        [$trap[0xa9a1] - 4, 4, SCROLL_SOUND_HANDLE], [$trap[0xa960] - 4, 4, 3], [$trap[0xa88c] - 4, 4, 77],
        [$addresses['jt'][0x522] - 4, 4, 11],
    ];
    foreach (ID04_SCORE_WEIGHTS as $index => $weight) {
        $writes[] = [$a5 - 0xf5e + 2 * $index, 2, $weight];
    }
    for ($pilot = 0; $pilot < 20; ++$pilot) {
        $record = ID04_ROSTER + 64 * $pilot;
        for ($index = 0; $index < 12; ++$index) {
            $score = $pilot % 4 === 0 ? $pilot % 3 : ($pilot * 13 + $index * 7) % 40 - 5;
            $writes[] = [$record + 0x28 + 2 * $index, 2, $score];
        }
        array_push($writes, [$record, 1, $pilot % 3 === 0 ? 0 : 3], [$record + 0x20, 2, $pilot % 5 === 0 ? 0 : 1],
            [$record + 0x22, 2, $pilot], [$record + 0x24, 2, 2 * $pilot], [$record + 0x26, 2, 3 * $pilot]);
    }

    return [
        ...clearedFixtureBuffers([ID04_DATA => 0x2400, ID04_LOGS => ID04_LOG_STRIDE * count($logs), $a5 - 0x2300 => 0x2300]),
        ...id04MaskedWrites($writes),
        ...scrollTextRecord(40, 40, 12, 30, 0),
    ];
}

function scrollCases(array $trap): iterable
{
    $a5 = SEGMENT_A5;
    $dialog = ID04_DIALOG;
    $controlValue = $trap[0xa960] - 4;
    $uniformWeights = [];
    for ($pilot = 0; $pilot < 20; ++$pilot) {
        $uniformWeights[] = [ID04_ROSTER + 64 * $pilot, 1, 2];
    }
    foreach (array_keys(ID04_SCORE_WEIGHTS) as $index) {
        $uniformWeights[] = [$a5 - 0xf5e + 2 * $index, 2, 1];
    }
    foreach (['rank pilots' => [], 'rank pilots, all named, equal weights' => $uniformWeights] as $name => $writes) {
        yield [$name, 'rank_pilots_by_score', 0xf4e, [[4, SCROLL_SCORES], [4, SCROLL_ORDER]], [SCROLL_SCORES, SCROLL_ORDER], $writes];
    }
    foreach ([2, 19] as $pilot) {
        yield ["reset pilot $pilot", 'reset_pilot_record', 0x1106, [[2, $pilot]], [$pilot], []];
    }
    foreach (['in order', 'reversed', 'few active'] as $label) {
        $writes = [];
        for ($index = 0; $index < 20; ++$index) {
            $writes[] = [SCROLL_ORDER + 2 * $index, 2, $label === 'reversed' ? 19 - $index : $index];
        }
        if ($label === 'few active') {
            for ($pilot = 0; $pilot < 20; ++$pilot) {
                $writes[] = [ID04_ROSTER + 64 * $pilot + 0x20, 2, $pilot < 6 ? 1 : 0];
            }
        }
        yield ["prune pilots $label", 'prune_inactive_pilots_beyond_ten', 0x116a, [[4, SCROLL_ORDER]], [SCROLL_ORDER], $writes];
    }
    yield ['draw scrolling text', 'draw_scrolling_text_item', 0x14a0, [[4, $dialog], [2, 5]], [$dialog, 5], []];
    yield ['scrolling text user item (Pascal)', 'scrolling_text_user_item_proc', 0x14f2, [[2, 5], [4, $dialog]], [$dialog, 5], []];
    foreach ([[3, 40, 40], [0, 40, 40], [2, 40, 16], [5, 70, -20]] as [$value, $top, $destination]) {
        yield ["sync scroll value $value view $top dest $destination", 'sync_text_scroll_to_control', 0x150e, [], [],
            [[$controlValue, 4, $value], ...scrollTextRecord($top, $destination, 12, 30, 0)]];
    }
    foreach ([30, 5, 10] as $lines) {
        yield ["scroll max $lines lines 10 visible", 'update_scroll_bar_maximum', 0x1562, [], [],
            [...scrollTextRecord(40, 40, 12, $lines, 0), [$a5 - 0x2232, 2, 10]]];
    }
    foreach ([[3, 30], [3, 21], [3, 90], [3, 0], [0, 150], [5, 200]] as [$value, $selection]) {
        yield ["show selection $selection from $value", 'scroll_text_to_show_selection', 0x158c, [], [],
            [[$controlValue, 4, $value], ...scrollTextRecord(40, 40, 12, 30, $selection)]];
    }
    foreach ([[[20, 30, 150, 300], 12], [[0, 0, 37, 100], 10], [[5, 5, 5, 50], 9]] as [$rect, $lineHeight]) {
        $writes = [];
        foreach ($rect as $index => $value) {
            $writes[] = [SCROLL_RECT + 2 * $index, 2, $value];
        }
        $label = implode(', ', $rect);
        yield ["fit view ($label) lines of $lineHeight", 'fit_text_view_to_box', 0x1638,
            [[4, SCROLL_RECT]], [SCROLL_RECT], [...$writes, ...scrollTextRecord(40, 40, $lineHeight, 30, 0)]];
    }
    foreach ([0, 20, 21, 22, 23] as $part) {
        yield ["scroll bar part $part", 'scroll_bar_action_proc', 0x16c4,
            [[2, $part], [4, SCROLL_CONTROL]], [SCROLL_CONTROL, $part], []];
    }
    yield ['create scrolling text', 'create_scrolling_text_item', 0x17e6, [[4, $dialog], [2, 6]], [$dialog, 6], []];
    yield ['dispose scrolling text', 'dispose_scrolling_text_item', 0x189c, [], [], []];
    yield ['append line', 'append_line_to_scrolling_text', 0x18b0, [[4, 0x1234], [2, 9], [4, 0x11b00]],
        [0x1234, 9, 0x11b00], [[$controlValue, 4, 0], ...scrollTextRecord(40, 40, 12, 30, 140)]];
    yield ['play sound', 'play_named_sound_async', 0x3124, [], [], []];
    yield ['play sound, none', 'play_named_sound_async', 0x3124, [], [], [[$trap[0xa9a1] - 4, 4, 0]]];
    yield ['stop sound', 'stop_named_sound', 0x3178, [], [], []];
    yield ['stop sound, no channel', 'stop_named_sound', 0x3178, [], [], [[$a5 - 0x2152, 4, 0]]];
    yield ['stop sound, nothing', 'stop_named_sound', 0x3178, [], [], [[$a5 - 0x2152, 4, 0], [$a5 - 0x2156, 4, 0]]];
    for ($what = 0; $what < 9; ++$what) {
        yield ["poll event $what", 'poll_click_or_key_event', 0x3a56, [], [], [], ['trap' => [0xa970 => [scrollEvent($what), null]]]];
    }
    foreach ([[3, 1], [4, 1], [2, 1], [3, 0], [1, 0]] as [$processor, $color]) {
        yield ["system: processor $processor colour $color", 'check_system_requirements', 0x3d42, [], [], [],
            ['jt' => [0x1f2 => [scrollEnvirons($processor, $color), null]]]];
    }
    yield ['mission title', 'draw_select_mission_title', 0x9ee, [[2, 7], [4, $dialog]], [$dialog, 7], []];
    yield ['mission title, wide', 'draw_select_mission_title', 0x9ee, [[2, 7], [4, $dialog]], [$dialog, 7], [[$trap[0xa88c] - 4, 4, 301]]];
}

try {
    $logs = id04CallLogs(scrollStubs());
    $addresses = id04LogAddresses($logs);
    $base = scrollWrites($logs, $addresses);
    $cases = (static function () use ($logs, $addresses): iterable {
        foreach (scrollCases($addresses['trap']) as $case) {
            [$name, $method, $routine, $frame, $args, $writes] = $case;
            $overrides = $case[6] ?? [];
            $fields = [];
            if ($overrides !== []) {
                $fields['call_logs'] = id04OverrideLogs($logs, $overrides);
            }
            if (in_array($method, ['poll_click_or_key_event', 'check_system_requirements'], true)) {
                $fields['d0'] = 0xffffffff;
            }
            yield [$name, $method, $routine, $frame, $args, $writes, $fields];
        }
    })();
    recordId04Fixture($argv, 'scroll', $base, $logs, $cases, includeId01: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
