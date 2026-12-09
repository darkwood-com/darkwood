<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id04_dialog_fixtures.php';

function dialogCases(): iterable
{
    $dialog = ID04_DIALOG;
    $a5 = SEGMENT_A5;
    $controls = [
        'disable_dialog_control' => 0x6, 'enable_dialog_control' => 0x2e,
        'hide_dialog_control' => 0x54, 'show_dialog_control' => 0x78,
        'frame_dialog_item_box' => 0x120, 'draw_percent_bar_item' => 0x220,
    ];
    foreach ($controls as $method => $routine) {
        yield [$method, $method, $routine, [[4, $dialog], [2, 3]], [$dialog, 3], [], null];
    }
    foreach (['set_dialog_item_text' => 0x9c, 'set_dialog_control_title' => 0xc4, 'set_dialog_user_item_proc' => 0xec] as $method => $routine) {
        yield [$method, $method, $routine, [[4, $dialog], [2, 4], [4, 0x11c00]], [$dialog, 4, 0x11c00], [], null];
    }
    foreach (['draw_default_button_outline' => 0x16e, 'draw_grey_user_item' => 0x1f2, 'percent_bar_user_item_proc' => 0x2c0] as $method => $routine) {
        yield ["$method (Pascal)", $method, $routine, [[2, 2], [4, $dialog]], [$dialog, 2], [], null];
    }
    foreach ([0, 100, -10, 250] as $percent) {
        yield ["percent bar at $percent%", 'draw_percent_bar_item', 0x220, [[4, $dialog], [2, 3]],
            [$dialog, 3], [[$a5 - 0x225c, 2, $percent]], null];
    }
    foreach (['third set' => 4, 'none of two set' => 2, 'empty' => 0] as $label => $count) {
        yield ["radio group: $label", 'get_radio_group_selection', 0x362, [[4, $dialog], [4, ID04_DATA], [2, $count]],
            [$dialog, ID04_DATA, $count], [], 0xffff];
    }
    yield ['temporary window made', 'run_with_temporary_window', 0x3c2, [], [], [], null];
    yield ['temporary window reused', 'run_with_temporary_window', 0x3c2, [], [], [[$a5 - 0x225a, 4, 0x11b00]], null];
    yield ['scenery error alert', 'show_scenery_open_error_alert', 0x44e, [[4, 0x11d00]], [0x11d00], [], 0xffff];
    yield ['save changes?', 'ask_save_changes', 0x4f0, [], [], [], 0xffff];
    yield ['erase scores?', 'confirm_erase_high_scores', 0x560, [], [], [], 0xffff];
    $missionStates = [
        'no mission' => [],
        'mission, nothing to report' => [[$a5 - 0x12f8, 2, 3], [$a5 - 0x14c0, 2, 1]],
        'mission with kills' => [[$a5 - 0x12f8, 2, 4], [$a5 - 0x14c0, 2, 1], [$a5 - 0x12ce + 2 * 7, 2, 1]],
        'mission, report pending' => [[$a5 - 0x12f8, 2, 3], [$a5 - 0x12ba, 2, 2]],
        'mission in mode 1' => [[$a5 - 0x12f8, 2, 5], [$a5 - 0x14c4, 2, 1], [$a5 - 0x12ba, 2, 2]],
        'state 2' => [[$a5 - 0x12f8, 2, 2], [$a5 - 0x12ba, 2, 2]],
    ];
    foreach ($missionStates as $label => $writes) {
        yield ["end mission: $label", 'confirm_end_mission', 0x516, [], [], $writes, 0xffff];
        yield ["kill report: $label", 'get_mission_kill_report_state', 0x18e0, [], [], $writes, 0xffffffff];
    }
    for ($pilot = 0; $pilot < 4; ++$pilot) {
        yield ["pilot $pilot score", 'compute_pilot_score', 0x588, [[2, $pilot]], [$pilot], [], 0xffffffff];
    }
}

try {
    $logs = id04CallLogs(id04DialogStubs());
    $base = id04DialogWrites($logs);
    $cases = (static function (): iterable {
        foreach (dialogCases() as [$name, $method, $routine, $frame, $args, $writes, $mask]) {
            $fields = [];
            if ($mask !== null) {
                $fields['d0'] = $mask;
                if ($mask === 0xffff) {
                    $fields['d0_mask'] = $mask;
                }
            }
            yield [$name, $method, $routine, $frame, $args, $writes, $fields];
        }
    })();
    recordId04Fixture($argv, 'dialog', $base, $logs, $cases);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
