<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id04_dialog_fixtures.php';

const DRAW_PLOT_SERVICE = 0x3b000;
const DRAW_SETTINGS_HANDLE = 0x12200;
const DRAW_SETTINGS = 0x12240;
const DRAW_COUNTS = 0x122c0;

function drawWrites(array $dialogLogs, array $filterLogs, array $logs): array
{
    $a5 = SEGMENT_A5;
    $jumpTable = id04LogAddresses($logs)['jt'];
    $writes = [
        [$a5 - 0x1052, 4, DRAW_PLOT_SERVICE], [$a5 - 0x13ac, 4, DRAW_SETTINGS_HANDLE],
        [DRAW_SETTINGS_HANDLE, 4, DRAW_SETTINGS], [DRAW_SETTINGS + 0x26, 2, 50],
        [$a5 - 0x2226, 4, DRAW_COUNTS], [$a5 - 0xe5a, 4, 0x11d80], [0x11900 + 0x44, 2, 3],
        [$jumpTable[0x1ca] - 4, 4, 0x11dc0], [$jumpTable[0x4a2] - 4, 4, 0x11e40],
    ];
    foreach ([[-0xf86, 0x11b00, 10], [-0xfae, 0x11a00, 4], [-0xffe, 0x11c00, 8]] as [$offset, $strings, $count]) {
        for ($index = 0; $index < $count; ++$index) {
            $writes[] = [$a5 + $offset + 4 * $index, 4, $strings + 0x10 * $index];
        }
    }
    foreach ([3, 0, 5, 1, 2, 0, 7, -2, 4, 9] as $index => $count) {
        $writes[] = [DRAW_COUNTS + 2 * $index, 2, $count];
    }
    foreach ([[0x22, 8], [0x20, 4]] as [$offset, $period]) {
        for ($pilot = 0; $pilot < 20; ++$pilot) {
            $writes[] = [ID04_ROSTER + 64 * $pilot + $offset, 2, $pilot % $period];
        }
    }

    return [
        ...id04FilterWrites($dialogLogs, $filterLogs),
        ...id04ExtendedLogWrites($filterLogs, $logs),
        ...id04MaskedWrites($writes),
    ];
}

function drawCases(): iterable
{
    $dialog = ID04_DIALOG;
    $roster = ID04_ROSTER;
    $named = [];
    for ($pilot = 0; $pilot < 13; ++$pilot) {
        $named[] = [$roster + 64 * $pilot, 1, 4];
    }
    $noTallies = [];
    for ($pilot = 0; $pilot < 4; ++$pilot) {
        for ($index = 0; $index < 12; ++$index) {
            $noTallies[] = [$roster + 64 * $pilot + 0x28 + 2 * $index, 2, 0];
        }
    }
    $noTallies[] = [$roster + 64 * 5, 1, 2];
    $noTallies[] = [$roster + 64 * 9, 1, 1];
    foreach (['high scores' => [], 'high scores, thirteen named' => $named,
        'high scores, two named with no tallies' => $noTallies] as $name => $writes) {
        yield [$name, 'draw_high_scores_table', 0x1200, [[2, 3], [4, $dialog]], [$dialog, 3], $writes];
    }
    for ($index = 0; $index < 10; ++$index) {
        yield ["targets row $index", 'draw_targets_destroyed_row', 0x1bc8,
            [[4, $dialog], [2, 6], [2, $index]], [$dialog, 6, $index], []];
    }
    yield ['targets list', 'draw_targets_destroyed_list', 0x1d9e, [[2, 6], [4, $dialog]], [$dialog, 6], []];

    $pilotTwoTallies = $roster + 128 + 0x28;
    $killCounts = [
        '49 kills' => [], 'none' => [[$pilotTwoTallies, 2, 0], [$pilotTwoTallies + 2, 2, 0]],
        'seven' => [[$pilotTwoTallies, 2, 3], [$pilotTwoTallies + 2, 2, 4]],
        'negative' => [[$pilotTwoTallies, 2, -9], [$pilotTwoTallies + 2, 2, 4]],
    ];
    foreach ($killCounts as $label => $writes) {
        yield ["kill markers: $label", 'draw_aircraft_kill_markers', 0x1f5e, [[4, $dialog], [2, 8]], [$dialog, 8], $writes];
    }
    yield ['kill markers (Pascal)', 'aircraft_kill_markers_user_item_proc', 0x20e8, [[2, 8], [4, $dialog]], [$dialog, 8], []];

    $mapStates = [
        'day' => [], 'night' => [[SEGMENT_A5 - 0x137a, 2, 1]],
        'scale 3' => [[DRAW_SETTINGS + 0x26, 2, 3]], 'big scale' => [[DRAW_SETTINGS + 0x26, 2, 0x5000]],
    ];
    foreach ($mapStates as $label => $writes) {
        yield ["map view: $label", 'draw_map_view_item', 0x33d6, [[4, $dialog], [2, 9]], [$dialog, 9], $writes];
    }
    yield ['map view (Pascal)', 'map_view_user_item_proc', 0x35f8, [[2, 9], [4, $dialog]], [$dialog, 9], []];
}

try {
    $dialogStubs = id04DialogStubs();
    $dialogLogs = id04CallLogs($dialogStubs);
    $filterStubs = [...$dialogStubs, ...id04FilterStubs()];
    $filterLogs = id04CallLogs($filterStubs);
    $logs = id04CallLogs([
        ...$filterStubs,
        ['trap', 0xa887, [2], true, 0], ['trap', 0xaa14, [4], true, 0, [0 => 2]],
        ['trap', 0xa8b8, [4], true, 0, [0 => 2]], ['trap', 0xa8a2, [4], true, 0],
        ['jt', 0x1ca, [2, 4], false, 0], ['jt', 0x2ea, [4, 4], true, 2, [], [1, 0xffff, 0]],
        ['addr', DRAW_PLOT_SERVICE, [4, 4], false, 0],
    ]);
    $base = drawWrites($dialogLogs, $filterLogs, $logs);
    $cases = (static function (): iterable {
        foreach (drawCases() as $case) {
            yield [...$case, ['a7' => true]];
        }
    })();
    recordId04Fixture($argv, 'draw', $base, $logs, $cases, includeId01: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
