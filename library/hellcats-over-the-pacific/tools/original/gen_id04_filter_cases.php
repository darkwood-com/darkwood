<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id04_dialog_fixtures.php';

function id04EventWrites(int $what, int $character = 0): array
{
    return [[ID04_FILTER_EVENT, 2, $what], [ID04_FILTER_EVENT + 2, 4, 0x2400 | $character]];
}

function filterCases(int $pointInRectResult): iterable
{
    $a5 = SEGMENT_A5;
    $dialog = ID04_DIALOG;
    $event = ID04_FILTER_EVENT;
    $hit = ID04_FILTER_HIT;
    $filters = [
        'duty_roster_filter_proc' => 0x5e4, 'scenario_selection_filter_proc' => 0xbda,
        'refuel_dialog_filter_proc' => 0xe48, 'map_dialog_filter_proc' => 0x3902,
    ];
    $events = [
        'Return' => [3, 13], 'Enter' => [3, 3], 'key x' => [3, 0x78], 'update' => [6],
        'click' => [1], 'auto-key' => [5, 13], 'null' => [0],
    ];
    foreach ($filters as $method => $routine) {
        foreach ($events as $label => $input) {
            yield ["$method: $label", $method, $routine, [[4, $hit], [4, $event], [4, $dialog]],
                [$dialog, $event, $hit], id04EventWrites(...$input), 0xffffffff];
        }
    }

    $click = id04EventWrites(1);
    $slider = [
        ['drag to the right edge', $click, []],
        ['Return', id04EventWrites(3, 13), []],
        ['click outside', [...$click, [$pointInRectResult, 4, 0]], []],
        ['released at once', $click, [0xa973 => [null, [0]]]],
        ['same percent', [...$click, [$a5 - 0x225c, 2, 50]], [0xa972 => [[0 => ['out', id04Point(40, 140)]], null]]],
        ['left of the box', $click, [0xa871 => [[0 => ['out', id04Point(40, -5)]], null]]],
        ['on the left edge', $click, [0xa871 => [[0 => ['out', id04Point(40, 40)]], null]]],
    ];
    foreach ($slider as [$label, $writes, $overrides]) {
        yield ["slider: $label", 'fuel_slider_dialog_filter', 0xa8e, [[4, $dialog], [4, $event], [4, $hit], [2, 4]],
            [$dialog, $event, $hit, 4], $writes, 0xffffffff, $overrides];
    }

    $buttonStates = [
        'no mission' => [[$a5 - 0x14c4, 2, 0]], 'mission' => [[$a5 - 0x14c4, 2, 1]],
        'mission, default 1' => [[$a5 - 0x14c4, 2, 1], [$a5 - 0x225e, 2, 1]],
        'mission, pending' => [[$a5 - 0x14c4, 2, 1], [$a5 - 0x12f0, 2, 1]],
        'mission, choice made' => [[$a5 - 0x14c4, 2, 1], [$a5 - 0x2228, 2, 2]],
    ];
    foreach ($buttonStates as $label => $writes) {
        foreach ([1, 3] as $which) {
            yield ["summary buttons $which: $label", 'update_summary_dialog_buttons', 0x192e,
                [[4, $dialog], [2, $which]], [$dialog, $which], [...$writes, [$a5 - 0x2230, 4, 0x1234]], null];
        }
    }
    yield ['rank and name', 'build_rank_and_name_string', 0x1a0e, [[2, 4], [4, $dialog]], [$dialog, 4], [], null];
    yield ['score text', 'set_score_item_text', 0x2d86, [[4, $dialog], [2, 5]], [$dialog, 5], [], null];

    $missionStates = [
        'quiet' => [],
        'first death with sound' => [[$a5 - 0x12b4, 2, 1], [$a5 - 0x12ee, 2, 1]],
        'first death' => [[$a5 - 0x12b4, 2, 1]],
        'already dead' => [[$a5 - 0x12b4, 2, 1], [$a5 - 0x14c2, 2, 1]],
        'state 2' => [[$a5 - 0x12b4, 2, 1], [$a5 - 0x12f8, 2, 2]],
        'captured' => [[$a5 - 0x12b4, 2, 2]],
        'status unchanged' => [[$a5 - 0x12b4, 2, 1], [ID04_ROSTER + 64 * 2 + 0x20, 2, 1]],
    ];
    foreach ($missionStates as $label => $writes) {
        foreach ([0, 3] as $which) {
            yield ["conclude $which: $label", 'conclude_mission', 0x31aa,
                [[2, $which], [4, 0x11e00]], [$which, 0x11e00], $writes, 0xffff];
        }
    }

    $grids = [
        'night' => [[$a5 - 0x137a, 2, 1]], 'day' => [],
        'odd sizes' => [[$a5 - 0x214c, 2, 301], [$a5 - 0x214a, 2, -7]],
        'big sizes' => [[$a5 - 0x214c, 2, 30000], [$a5 - 0x214a, 2, 20000]],
    ];
    foreach ($grids as $label => $writes) {
        yield ["map grid: $label", 'draw_map_grid_and_centre_mark', 0x3260, [], [], $writes, null];
    }
    foreach ([
        ['first symbol', 0x41, 10, 20, []],
        ['grid drawn', 0x2a, -5, 300, [[$a5 - 0x214e, 2, 1]]],
        ['high byte', 0x1234_56f0, 0x12345, -70000, [[$a5 - 0x214e, 2, 1]]],
    ] as [$label, $symbol, $x, $y, $writes]) {
        yield ["plot: $label", 'plot_map_symbol_callback', 0x3352,
            [[4, $symbol], [4, $x], [4, $y]], [$symbol, $x & 0xffffffff, $y & 0xffffffff], $writes, null];
    }
}

try {
    $dialogStubs = id04DialogStubs();
    $dialogLogs = id04CallLogs($dialogStubs);
    $logs = id04CallLogs([...$dialogStubs, ...id04FilterStubs()]);
    $base = id04FilterWrites($dialogLogs, $logs);
    $cases = (static function () use ($logs): iterable {
        foreach (filterCases(id04LogAddresses($logs)['trap'][0xa8ad] - 4) as $case) {
            [$name, $method, $routine, $frame, $args, $writes, $mask] = $case;
            $overrides = $case[7] ?? [];
            $fields = ['a7' => true];
            if ($overrides !== []) {
                $fields['call_logs'] = id04OverrideLogs($logs, ['trap' => $overrides]);
            }
            if ($mask !== null) {
                $fields['d0'] = $mask;
                if ($mask === 0xffff) {
                    $fields['d0_mask'] = $mask;
                }
            }
            yield [$name, $method, $routine, $frame, $args, $writes, $fields];
        }
    })();
    recordId04Fixture($argv, 'filter', $base, $logs, $cases, includeId01: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
