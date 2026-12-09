<?php

declare(strict_types=1);

namespace Hellcats\Leyte\Fixtures\Id04;

use Throwable;

use function Hellcats\Leyte\Fixtures\a5World;
use function Hellcats\Leyte\Fixtures\outputCases;
use function Hellcats\Leyte\Fixtures\recordCases;

use const Hellcats\Original\SEGMENT_A5 as A5;

require_once __DIR__.'/reconstructed_fixtures.php';

const FILL = 0x17500;
const ROSTER_H = 0x1c000;
const ROSTER = 0x1c010;
const SCEN_H = 0x1c800;
const SCEN = 0x1c810;
const DIALOG = 0x1d000;
const WINDOW = 0x1d800;
const PORT = 0x1da00;
const PORT2 = 0x1db00;
const RECT = 0x1dc00;
const ICON_H = 0x1dd00;
const ICON = 0x1dd10;
const TALLIES = 0x1de00;
const NAMES = 0x1de40;
const LINE_OUT = 0x1df00;

const ROUTINES = [
    'conclude_mission' => 0x3A2E,
    'show_mission_summary_dialog' => 0x3638,
    'attach_list_scroll_bar' => 0x27E2,
    'dispose_list_scroll_bar' => 0x28CC,
    'advance_mission_summary_text' => 0x29E8,
    'summary_dialog_filter_proc' => 0x28F0,
    'leyte_list_set_scroll_max' => 0x2436,
    'leyte_list_scroll' => 0x24B8,
    'leyte_list_scroll_to_end' => 0x262E,
    'leyte_list_redraw' => 0x23B2,
    'leyte_fill_medals_list' => 0x1FF8,
    'leyte_fill_kill_markers_list' => 0x21C6,
    'leyte_draw_target_row' => 0x1E28,
    'leyte_target_table_item_proc' => 0x1FB8,
    'leyte_medals_item_proc' => 0x23FE,
    'leyte_kill_markers_item_proc' => 0x241A,
    'leyte_rank_insignia_item_proc' => 0x1D9E,
];

const STUBS = [
    ['local', 0x39A8, [], false, 0], ['local', 0x39FC, [], false, 0], ['local', 0x3638, [2, 2, 4], false, 2],
    ['trap', 0xA9AA, [4], true, 0], ['trap', 0xA999, [2], true, 0],
    ['trap', 0xA97C, [4, 4, 2], true, 4], ['jt', 0x4AA, [4], false, 0],
    ['local', 0x13C, [4, 2, 4], false, 0], ['local', 0x6, [4, 2], false, 0], ['local', 0x1A52, [4, 2], false, 0],
    ['local', 0x27E2, [4, 2, 4], false, 0], ['local', 0x114, [4, 2, 4], false, 0], ['local', 0x54, [4, 2], false, 0],
    ['local', 0x78, [4, 2], false, 0], ['local', 0x208, [4, 2, 2], false, 0], ['local', 0x35D8, [4, 2], false, 0],
    ['local', 0x29E8, [4, 2, 2], false, 2], ['local', 0x1B8E, [4, 2], false, 0], ['local', 0x566, [], false, 2],
    ['local', 0x1B08, [4, 2], false, 0], ['local', 0x28CC, [4, 2], false, 0], ['jt', 0x532, [4, 4, 4], false, 0],
    ['trap', 0xA915, [4], true, 0], ['trap', 0xA975, [], true, 4], ['trap', 0xA991, [4, 4], true, 0],
    ['trap', 0xA983, [4], true, 0], ['trap', 0xA916, [4], true, 0],
    ['trap', 0xA98D, [4, 4, 4, 2, 4], true, 0], ['trap', 0xA8A9, [2, 2, 4], true, 0], ['trap', 0xA8A8, [2, 2, 4], true, 0],
    ['trap', 0xA954, [4, 2, 2, 2, 2, 1, 4, 4, 4], true, 4, [7 => 2]], ['trap', 0xA955, [4], true, 0],
    ['local', 0x1B1C, [4, 2, 4], false, 0], ['local', 0x1B4C, [], false, 2], ['local', 0x5D8, [2], false, 4],
    ['local', 0x1E28, [4, 2, 2], false, 0], ['local', 0x23B2, [4, 2], false, 0], ['local', 0x262E, [2], false, 0],
    ['jt', 0x512, [4, 4], false, 4], ['jt', 0x33A, [4], false, 0], ['jt', 0x55A, [4, 4], false, 0],
    ['jt', 0x572, [4, 4], false, 0], ['jt', 0x342, [4], false, 0], ['trap', 0xA873, [4], true, 0],
    ['trap', 0xA8A3, [4], true, 0], ['trap', 0xA928, [4], true, 0],
    ['local', 0x19BE, [4, 4], false, 2], ['local', 0x2732, [4, 4], false, 2], ['jt', 0x4A2, [4], false, 0],
    ['jt', 0x522, [4], false, 2],
    // The summary's item drawers and lists (Leyte only)
    ['trap', 0xA960, [4], true, 2], ['trap', 0xA962, [4], true, 2], ['trap', 0xA963, [2, 4], true, 0],
    ['trap', 0xA965, [2, 4], true, 0], ['trap', 0xA87B, [4], true, 0], ['trap', 0xAA1E, [2], true, 4],
    ['trap', 0xAA1F, [4, 4], true, 0], ['trap', 0xAA25, [4], true, 0], ['trap', 0xA8A6, [4, 4], true, 2],
    ['trap', 0xA8AA, [4, 4, 4], true, 1], ['trap', 0xA8EC, [4, 2, 4, 4, 4, 4], true, 0],
    ['trap', 0xA887, [2], true, 0], ['trap', 0xA88B, [4], true, 0], ['trap', 0xA893, [2, 2], true, 0],
    ['trap', 0xA884, [4], true, 0], ['trap', 0xA88C, [4], true, 2],
    ['local', 0x170, [4, 2], false, 0], ['local', 0x2436, [2], false, 0], ['local', 0x24B8, [2], false, 0],
    ['addr', FILL, [4, 4], false, 0],
];

/** Synthetic pilot roster, scenario, status and kill counts. */
function world(int $status = 0, int $pilot = 2, int $first = 0, int $sound = 1, ?int $recordStatus = null): array
{
    $writes = [
        [A5 - 0x1426, 4, ROSTER_H], [ROSTER_H, 4, ROSTER], [A5 - 0x1422, 2, $pilot],
        [A5 - 0x142a, 4, SCEN_H], [SCEN_H, 4, SCEN], [SCEN + 0x20, 2, 3],
        [A5 - 0x132e, 2, $status], [A5 - 0x1540, 2, $first], [A5 - 0x1542, 2, 0],
        [A5 - 0x136c, 2, $sound], [A5 - 0x1042, 2, 7], [A5 - 0x2322, 2, 9], [A5 - 0x1548, 4, WINDOW],
        [A5 - 0x1376, 2, 4], [A5 - 0x1544, 2, 1], [A5 - 0x153e, 2, 0],
    ];
    for ($pilotIndex = 0; $pilotIndex < 6; ++$pilotIndex) {
        $record = ROSTER + 0x40 * $pilotIndex;
        $writes[] = [$record + 0x20, 2, $recordStatus ?? $status];
        $writes[] = [$record + 0x22, 2, $pilotIndex];
        for ($index = 0; $index < 12; ++$index) {
            $writes[] = [$record + 0x28 + 2 * $index, 2, ($pilotIndex * 3 + $index) & 0xf];
        }
    }
    for ($index = 0; $index < 12; ++$index) {
        $writes[] = [A5 - 0x1420 + 2 * $index, 2, ($index * 5 + 1) & 0xf];
    }
    for ($index = 0; $index < 12; ++$index) {
        $writes[] = [A5 - 0x1348 + 2 * $index, 2, ($index + 2) & 7];
    }

    return $writes;
}

function concludeCases(): iterable
{
    foreach ([
        ['a crash, first death, sound on', 1, ['status' => 1], 3],
        ['a crash, first death, sound off', 1, ['status' => 1, 'sound' => 0], 1],
        ['a crash, already dead', 1, ['status' => 1, 'first' => 1], 1],
        ['result 3', 3, ['status' => 1], 3],
        ['a status 2, result 6', 6, ['status' => 2], 1],
        ['status 0, result 7', 7, ['status' => 0], 1],
        ["the roster's status already the same", 8, ['status' => 2, 'recordStatus' => 2], 1],
        ["the roster's status differing", 9, ['status' => 1, 'recordStatus' => 0], 3],
    ] as [$name, $result, $world, $answer]) {
        yield ["conclude: $name", 'conclude_mission', [$result, 0x1e000], [[2, $result], [4, 0x1e000]],
            world(...$world), ['local' => [0x3638 => [$answer]]], []];
    }
}

function summaryCases(): iterable
{
    foreach ([
        ['the mission, item 3', 0xffff, 1, 0, 3, [2], 0],
        ['the mission, item 1 confirmed', 0xffff, 1, 0, 1, [2], 1],
        ['the mission, item 1 asked twice', 0xffff, 0x106, 2, 1, [0, 2], 0],
        ['the mission, phase 3', 0xffff, 3, 1, 3, [2], 1],
        ['the mission, flagged, phase 7', 0xffff, 7, 1, 3, [2], 0],
        ['a pilot, item 1', 2, 1, 0, 1, [2], 0],
        ['a pilot, item 3, phase 3', 4, 3, 1, 3, [2], 1],
    ] as [$name, $pilot, $phase, $status, $item, $confirm, $first]) {
        $writes = world($status);
        if ($phase === 7) {
            $writes[] = [A5 - 0x1542, 2, 1];
        }
        yield ["summary: $name", 'show_mission_summary_dialog', [$pilot, $phase, 0x1e100],
            [[2, $pilot], [2, $phase], [4, 0x1e100]], $writes,
            ['trap' => [0xa97c => [DIALOG], 0xa975 => [0x12345]], 'local' => [0x566 => $confirm, 0x29e8 => [$first]]],
            ['trap' => [0xa991 => [0 => ['out', $item, 2]]]]];
    }
}

function scrollCases(): iterable
{
    foreach ([6, 7] as $item) {
        $list = 0x1e200 + $item;
        $bar = 0x1e400 + $item;
        yield ["list scroll bar: item $item attached", 'attach_list_scroll_bar', [DIALOG, $item, $list],
            [[4, DIALOG], [2, $item], [4, $list]], [], ['trap' => [0xa954 => [$bar]]],
            ['trap' => [0xa98d => [0 => ['out', [0x00100020, 0x00800120]]]]]];
        yield ["list scroll bar: item $item disposed", 'dispose_list_scroll_bar', [DIALOG, $item],
            [[4, DIALOG], [2, $item]], [[A5 - 0x22d6 + 0x1a * ($item - 6), 4, $bar]], [], []];
    }
}

function textCases(string $root): iterable
{
    $tallies = 0x1d400;
    $common = [...a5World($root), [A5 - 0x22da, 4, $tallies]];
    for ($index = 0; $index < 12; ++$index) {
        $common[] = [$tallies + 2 * $index, 2, $index];
    }
    for ($index = 0; $index < 10; ++$index) {
        $common[] = [A5 - 0x1014 + 4 * $index, 4, 0x40 * $index * $index];
    }

    $case = static function (string $name, int $stage, int $phase, int $status = 0, array $extra = [],
        array $returns = [], int $pilot = 0xffff, array $pointers = []) use ($common): array {
        return ["summary text: $name", 'advance_mission_summary_text', [DIALOG, 8, $phase], [[4, DIALOG], [2, 8], [2, $phase]],
            [...$common, ...world($status), [A5 - 0x22a2, 2, $stage], [A5 - 0x22dc, 2, $pilot], ...$extra], $returns, $pointers];
    };
    for ($tick = 0; $tick < 4; ++$tick) {
        yield $case("collect, a crash, tick $tick", 0, 1, 1, returns: ['trap' => [0xa975 => [4 * $tick + 2]]]);
    }
    yield $case('collect, a crash replayed', 0, 1, 1, [[A5 - 0x132c, 2, 1]]);
    yield $case('collect, phase 1 status 0', 0, 1);
    foreach ([6, 7, 8] as $low) {
        foreach ([0, 1, 2] as $high) {
            foreach ([0, 1, 3, 4, 5] as $status) {
                yield $case("collect, phase $low high $high status $status", 0, ($high << 8) | $low, $status);
            }
        }
    }
    foreach ([0, 1] as $high) {
        foreach ([0, 3] as $status) {
            yield $case("collect, phase 9 high $high status $status", 0, ($high << 8) | 9, $status);
        }
    }
    yield $case('collect, phase 10', 0, 10);
    yield $case('collect, phase 2 (none)', 0, 2);
    foreach ([0, 1, 2] as $report) {
        yield $case("collect, phase 3, report $report", 0, 3, returns: ['local' => [0x1b4c => [$report]]]);
    }
    yield $case('collect, phase 3, status 1', 0, 3, 1, returns: ['local' => [0x1b4c => [1]]]);
    foreach ([2, 3, 5, 6, 7, 8] as $state) {
        yield $case("collect, phase 3, unreported, state $state", 0, 3, 0, [[A5 - 0x1334, 2, 0xffff], [A5 - 0x1376, 2, $state]]);
    }
    yield $case('collect, phase 3, report word -2', 0, 3, 0, [[A5 - 0x1334, 2, 0xfffe]]);
    yield $case('collect, phase 3, early death', 0, 3, 0, [[A5 - 0x1334, 2, 0xffff], [A5 - 0x153e, 2, 1]]);
    foreach ([[1, 0], [2, 1], [3, 2], [5, 0]] as [$count, $record]) {
        yield $case("collect, promotion $count, record $record", 0, 6, 0,
            [[A5 - 0x1330, 2, $count], [ROSTER + 0x40 * 2 + 0x24, 2, $record]]);
    }
    foreach ([3, 0, 0xffff] as $word) {
        yield $case(sprintf('collect, phase 6, kill word %x', $word), 0, 6, 0, [[A5 - 0x1334, 2, $word]]);
    }
    yield $case('messages, two left', 1, 6, 0, [[A5 - 0x21f6, 2, 2], [A5 - 0x224a, 4, A5 - 0x2246], [A5 - 0x2246, 4, 0x1e500]]);
    yield $case('messages, done, the mission', 1, 6, 0, [[A5 - 0x21f6, 2, 0]]);
    yield $case('messages, done, a pilot', 1, 6, 0, [[A5 - 0x21f6, 2, 0]], pilot: 2);
    $noKills = $oneKill = [];
    for ($index = 0; $index < 12; ++$index) {
        $noKills[] = [A5 - 0x1348 + 2 * $index, 2, 0];
        $oneKill[] = [A5 - 0x1348 + 2 * $index, 2, (int) ($index === 7)];
    }
    foreach ([3, 5, 9, 10] as $state) {
        yield $case("medal, state $state, kills", 2, 1, 0, [[A5 - 0x1376, 2, $state]]);
    }
    yield $case('medal skipped, status 1', 2, 1, 1);
    yield $case('no kills, nothing to report', 2, 6, 0, $noKills, ['local' => [0x1b4c => [0]]]);
    yield $case('no kills, a report, ranked up', 2, 6, 0, $noKills, ['local' => [0x1b4c => [2], 0x5d8 => [0x2000]]]);
    yield $case('no kills, a report, not ranked', 2, 6, 0, $noKills, ['local' => [0x1b4c => [1], 0x5d8 => [0x10]]]);
    foreach ([0 => [], 3 => [], 4 => $oneKill] as $start => $counts) {
        yield $case("kills from $start", 3, 6, 0, [[A5 - 0x21f6, 2, $start], ...$counts], ['jt' => [0x512 => [0x1e600]]]);
    }
    yield $case('kills done, ranked up', 3, 6, 1, [[A5 - 0x21f6, 2, 0xa]], ['local' => [0x5d8 => [0x2000]]]);
    yield $case('kills done, not ranked', 3, 6, 0, [[A5 - 0x21f6, 2, 0xa]], ['local' => [0x5d8 => [0x10]]]);
    yield $case('rank, status 1, ranked', 4, 6, 1, returns: ['local' => [0x5d8 => [0x2000]]]);
    yield $case('rank line, messages left', 5, 6, 0, [[A5 - 0x21f6, 2, 1], [A5 - 0x224a, 4, A5 - 0x2246], [A5 - 0x2246, 4, 0x1e700]]);
    foreach ([0, 1] as $status) {
        yield $case("rank line, status $status", 5, 6, $status, [[A5 - 0x21f6, 2, 0]],
            pointers: ['trap' => [0xa98d => [0 => ['out', [0x00100020, 0x00800120]]]]]);
    }
    yield $case('stage 7', 7, 6);
}

function filterCases(): iterable
{
    $event = 0x1d600;
    $item = 0x1d700;
    $case = static function (string $name, int $type, int $message = 0, array $extra = [], array $returns = []) use ($event, $item): array {
        $writes = [[$event, 2, $type], [$event + 2, 4, $message], [$item, 2, 0], [A5 - 0x2322, 2, 2],
            [A5 - 0x2318, 4, 0], [A5 - 0x2314, 4, 0x1000], [A5 - 0x22a0, 2, 6], ...$extra];
        return ["summary filter: $name", 'summary_dialog_filter_proc', [DIALOG, $event, $item],
            [[4, $item], [4, $event], [4, DIALOG], [2, 0]], $writes, $returns, []];
    };
    foreach ([['Return, text done', 0xd, 0], ['Enter, text done', 3, 0],
        ['Return, text running', 0xd, 0x2d], ['a letter', 0x41, 0]] as [$name, $key, $waiting]) {
        yield $case("key $name", 3, 0x2400 | $key, [[A5 - 0x2318, 4, $waiting]], ['jt' => [0x522 => [0]]]);
    }
    yield $case("click on the text's bar", 1, returns: ['local' => [0x19be => [1]]]);
    yield $case("click on a list's bar", 1, returns: ['local' => [0x19be => [0], 0x2732 => [7]]]);
    yield $case('click elsewhere', 1, returns: ['local' => [0x19be => [0], 0x2732 => [0]], 'jt' => [0x522 => [0]]]);
    yield $case('update', 6, 0x1d000, returns: ['jt' => [0x522 => [0]]]);
    yield $case('idle, waiting', 0, extra: [[A5 - 0x2318, 4, 0x2d]], returns: ['jt' => [0x522 => [3]], 'trap' => [0xa975 => [0x1010]]]);
    foreach ([0 => 'a step', 1 => 'the last step'] as $done => $name) {
        yield $case("idle, $name", 0, extra: [[A5 - 0x2318, 4, 1]],
            returns: ['jt' => [0x522 => [5]], 'trap' => [0xa975 => [0x1010, 0x1020]], 'local' => [0x29e8 => [$done]]]);
    }
}

/** Prepare the drawing port, list records, icon handle, targets and separator. */
function drawersWorld(): array
{
    $writes = [
        ...world(), [A5 - 0x168a, 4, PORT], [PORT + 0x10, 4, 0],
        [PORT + 0x14, 4, 0x01e00280], [PORT + 0x44, 2, 3], [PORT + 2, 4, 0x40000],
        [ROSTER + 0x40 * 2 + 0x26, 2, 0x8f05], [ICON_H, 4, ICON], [ICON + 6, 4, 0], [ICON + 10, 4, 0x00200018],
    ];
    for ($index = 0; $index < 2; ++$index) {
        $record = A5 - 0x22d6 + 0x1a * $index;
        $writes[] = [$record, 4, 0x1e400 + $index];
        $writes[] = [$record + 4, 4, FILL];
        foreach ([0x10, 0x20, 0x50, 0x120, 0xfff0, 0x20, 0x80, 0x120] as $position => $coordinate) {
            $writes[] = [$record + 8 + 2 * $position, 2, $coordinate];
        }
    }
    $writes[] = [A5 - 0x22da, 4, TALLIES];
    foreach ([0, 3, 1, 0, 7, 2, 0, 1, 0xffff, 4] as $index => $tally) {
        $writes[] = [TALLIES + 2 * $index, 2, $tally];
    }
    for ($index = 0; $index < 10; ++$index) {
        $writes[] = [A5 - 0xfc4 + 4 * $index, 4, NAMES + 8 * $index];
    }
    for ($index = 0; $index < 10; ++$index) {
        $writes[] = [A5 - 0xf9c + 2 * $index, 2, ($index + 1) * 50];
    }
    $writes[] = [A5 - 0x21be, 4, 0x20782000];

    return $writes;
}

function drawerCases(): iterable
{
    $box = ['out', [0x00100020, 0x00c00120]];
    $font = ['out', [0x000a0003, 0x000c0002]];
    $world = drawersWorld();
    // Log the contents of the rectangles instead of their temporary stack addresses.
    $rectangles = [
        'trap' => [0xa8a3 => [0 => 2], 0xa87b => [0 => 2], 0xa8a9 => [2 => 2], 0xa8a8 => [2 => 2],
            0xa8aa => [0 => 2, 1 => 2, 2 => 2], 0xa8ec => [2 => 2, 3 => 2], 0xaa1f => [1 => 2]],
        'addr' => [FILL => [1 => 2]],
    ];
    $case = static function (string $name, string $method, array $args, array $frame, array $extra = [],
        array $returns = [], array $pointers = []) use ($world, $rectangles): array {
        return ["summary drawers: $name", $method, $args, $frame, [...$world, ...$extra],
            $returns, ['trap' => ($pointers['trap'] ?? []) + $rectangles['trap'], 'addr' => $rectangles['addr']]];
    };
    foreach ([0, 1] as $index) {
        yield $case("scroll maximum, list $index", 'leyte_list_set_scroll_max', [$index], [[2, $index]],
            [[A5 - 0x22d6 + 0x1a + 0x14, 2, 0x30]]);
    }
    foreach (['unmoved' => 0x20, 'down' => 0x10, 'up' => 0x30, 'far up' => 0x7f] as $name => $position) {
        yield $case("list scrolled, $name", 'leyte_list_scroll', [0], [[2, 0]],
            returns: ['trap' => [0xa960 => [$position], 0xa8aa => [1, 1, 0]]]);
    }
    foreach ([[6, 5, 5], [7, 5, 9], [6, 0, 0x40]] as [$item, $value, $top]) {
        yield $case("list $item to its end ($value of $top)", 'leyte_list_scroll_to_end', [$item], [[2, $item]],
            returns: ['trap' => [0xa960 => [$value], 0xa962 => [$top, $top]]]);
    }
    foreach ([6, 7] as $item) {
        yield $case("list item $item redrawn", 'leyte_list_redraw', [DIALOG, $item], [[4, DIALOG], [2, $item]]);
    }
    foreach ([0x8f05, 0, 0xffff] as $medals) {
        foreach ([1 => 'kept', 0 => 'changed'] as $same => $label) {
            yield $case(sprintf('medals 0x%04x, content %s', $medals, $label), 'leyte_fill_medals_list', [PORT2, RECT],
                [[4, PORT2], [4, RECT]], [[ROSTER + 0x40 * 2 + 0x26, 2, $medals]],
                ['trap' => [0xaa1e => array_fill(0, 16, ICON_H), 0xa8a6 => [$same << 8]]]);
        }
    }
    foreach ([[6, 7, 8], [0, 0, 0], [2, 0, 3]] as $tallies) {
        foreach ([1 => 'kept', 0 => 'changed'] as $same => $label) {
            $writes = [];
            foreach ($tallies as $index => $value) {
                $writes[] = [ROSTER + 0x40 * 2 + 0x28 + 2 * $index, 2, $value];
            }
            $counts = implode(', ', $tallies);
            yield $case("kill markers ($counts), content $label", 'leyte_fill_kill_markers_list', [PORT2, RECT],
                [[4, PORT2], [4, RECT]], $writes, ['trap' => [0xaa1e => [ICON_H, ICON_H + 0x100, ICON_H + 0x200], 0xa8a6 => [$same << 8]]]);
        }
    }
    foreach ([0, 1, 4, 8, 9] as $kind) {
        yield $case("target row $kind", 'leyte_draw_target_row', [DIALOG, 5, $kind], [[4, DIALOG], [2, 5], [2, $kind]],
            returns: ['jt' => [0x512 => [LINE_OUT, LINE_OUT + 0x40], 0x33a => [LINE_OUT]], 'trap' => [0xa88c => [0x2c]]],
            pointers: ['trap' => [0xa98d => [0 => $box], 0xa88b => [0 => $font]]]);
    }
    yield $case('target table', 'leyte_target_table_item_proc', [DIALOG, 5], [[2, 5], [4, DIALOG]]);
    yield $case('medals item', 'leyte_medals_item_proc', [DIALOG, 6], [[2, 6], [4, DIALOG]]);
    yield $case('kill markers item', 'leyte_kill_markers_item_proc', [DIALOG, 7], [[2, 7], [4, DIALOG]]);
    foreach ([0, 3, 7] as $rank) {
        yield $case("rank insignia $rank", 'leyte_rank_insignia_item_proc', [DIALOG, 4], [[2, 4], [4, DIALOG]],
            [[ROSTER + 0x40 * 2 + 0x22, 2, $rank]], ['trap' => [0xaa1e => [ICON_H]]], ['trap' => [0xa98d => [0 => $box]]]);
    }
}

function cases(string $root): iterable
{
    yield from concludeCases();
    yield from summaryCases();
    yield from scrollCases();
    yield from textCases($root);
    yield from filterCases();
    yield from drawerCases();
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        $root = dirname(__DIR__, 2);
        $fixture = recordCases($root, 'ID04', ROUTINES, STUBS, cases($root));
        exit(outputCases($root, 'ID04', $fixture, in_array('--check', $argv, true)));
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
