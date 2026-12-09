<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_display_layout.php';

function id02DisplayCases(array $logs, array $result): iterable
{
    $a5 = SEGMENT_A5;
    $a7 = ['a7' => true];
    $screen = [20, 0, 480, 640];
    $depth = $a5 - 0x137a;
    $size = DISPLAY_SETTINGS + 0xe;
    $two = [[DISPLAY_SETTINGS + 0x1c, 2, 1], [$a5 - 0x1032, 2, 1]];
    foreach ([
        ['whole view, depth 8', $screen, []],
        ['half view, depth 4', $screen, [[$size, 2, 2], [$depth, 2, 4]]],
        ['three quarters, depth 8', $screen, [[$size, 2, 3]]],
        ['quarter, depth 1', $screen, [[$size, 2, 4], [$depth, 2, 1]]],
        ['no size option', $screen, [[$size, 2, 0]]],
        ['two screens with a left device', $screen, [...$two, [$a5 - 0x1342, 4, DISPLAY_HANDLES[0]]]],
        ['two screens, no left device', $screen, [...$two, [$a5 - 0x1342, 4, 0]]],
        ['512 x 322 skips the menu bar', [20, 0, 342, 512], [[$a5 - 0x137e, 2, 512], [$a5 - 0x137c, 2, 322], [$a5 - 0x1028, 2, 0]]],
        ['menu bar already skipped', [0, 0, 342, 512], [[$a5 - 0x137e, 2, 512], [$a5 - 0x137c, 2, 342], [$a5 - 0x1028, 2, 1]]],
        ['skipped, now a wider screen', $screen, [[$a5 - 0x1028, 2, 1]]],
        ['short rect shrinks the view', [20, 0, 200, 640], []],
        ['short rect, depth 2', [20, 0, 300, 640], [[$depth, 2, 2]]],
        ['new window at depth 4', $screen, [[$a5 - 0x14ca, 4, 0], [$depth, 2, 4]]],
        ['new window at depth 8', $screen, [[$a5 - 0x14ca, 4, 0]]],
        ['visible window, offscreen port, resize hook', $screen, [[SESSION_WINDOW + 0x6e, 1, 0xff], [$a5 - 0x103a, 4, 0x17f00]]],
        ['depth 1 buffer fails', $screen, [[$depth, 2, 1]], ['jt' => [0x1aa => [0]]]],
        ['offset rect', [60, 100, 500, 900], [[$size, 2, 2]]],
    ] as $case) {
        [$name, $rect, $writes] = $case;
        $fields = isset($case[3]) ? $a7 + ['call_logs' => id02WithLogResults($logs, $case[3])] : $a7;
        yield id02Case("layout: $name", 'layout_game_window_and_view', 0x2334,
            array_map(static fn (int $value): array => [2, $value], $rect), $rect, $writes, $fields);
    }
    $depthTwo = [[DISPLAY_DEVICES[1] + 0xb0, 2, 2], [SESSION_WINDOW + 0x6e, 1, 1]];
    foreach ([
        ['depth 8', []], ['depth 1', id02DeviceWrites(DISPLAY_DEVICES[1], 1, 0, 0, 480, 640, depth: 1)],
        ['GetMMUMode 32-bit', [[$result['jt'][0x2da], 4, 0x100]]], ['depth 2 stays', $depthTwo],
        ['depth 2, then a depth 8 main', $depthTwo, ['trap' => [0xaa2a => [DISPLAY_HANDLES[1], DISPLAY_HANDLES[2]]]]],
        ['hidden window shown again', [[$a5 - 0xd10, 2, 1]]], ['hidden, no game', [[$a5 - 0xd10, 2, 1], [$a5 - 0x12f8, 2, 0]]],
    ] as $case) {
        [$name, $writes] = $case;
        $fields = isset($case[2]) ? $a7 + ['call_logs' => id02WithLogResults($logs, $case[2])] : $a7;
        yield id02Case("configure: $name", 'configure_display_from_main_device', 0x27e4, [], [], $writes, $fields);
    }
    $same = [[$a5 - 0x12e0, 2, 6], [$a5 - 0x12d8, 2, 10], [$a5 - 0x12e6, 2, 4], [$a5 - 0x12dc, 2, 8], [$a5 - 0x12da, 2, 9], [$a5 - 0x12de, 2, 7]];
    foreach ([
        'all changed, depth 1' => [[$depth, 2, 1]], 'nothing changed' => $same,
        'only +0x16' => [...array_slice($same, 0, 4), [$depth, 2, 1]],
        'depth 8, window down' => [...array_slice($same, 0, 5), [$a5 - 0x14c6, 2, 0]],
        'depth 8, no frame buffer' => [[$a5 - 0x1006, 4, 0]],
    ] as $name => $writes) {
        yield id02Case("settings: $name", 'apply_settings_to_live_options', 0x2a44, [], [], $writes, $a7);
    }
}

try {
    $memoryStubs = id02MemoryStubs();
    $sessionStubs = [...$memoryStubs, ...id02SessionStubs()];
    $stubs = [...$sessionStubs, ...id02DisplayStubs()];
    $logs = id02CallLogs($stubs, MEMORY_LOGS, MEMORY_LOG_STRIDE);
    $result = id02LogResults($logs);
    $base = id02DisplayWrites(id02CallLogs($memoryStubs, MEMORY_LOGS, MEMORY_LOG_STRIDE),
        id02CallLogs($sessionStubs, MEMORY_LOGS, MEMORY_LOG_STRIDE), $logs, $result);
    recordSegmentFixture($argv, 'ID02', 'id02_display', $base, $logs, id02DisplayCases($logs, $result),
        memorySize: MEMORY_FIXTURE_SIZE, includeId01: true, portVars: ['code_base' => SEGMENT_CODE], id01Address: DISPLAY_ID01);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
