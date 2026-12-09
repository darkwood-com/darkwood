<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_event_layout.php';

function id02MenuCommand(array $logs, int $menu, int $item, array $writes = [], array $results = [], string $note = ''): array
{
    $packed = ($menu << 16) | $item;
    $results['trap'] = array_replace([0xa86a => [$menu], 0xa86b => [$item]], $results['trap'] ?? []);

    return id02Case("menu $menu item $item".($note === '' ? '' : " ($note)"), 'do_menu_command', 0x36a2,
        [[4, $packed]], [$packed], [...EVENT_MONOCHROME, ...$writes], id02EventCaseFields($logs, results: $results));
}

function id02CommandCases(array $logs): iterable
{
    $a5 = SEGMENT_A5;
    $counters = [];
    foreach ([[$a5 - 0x13a2, 0x100], [$a5 - 0x12ce, 0x200]] as [$base, $bias]) {
        for ($index = 0; $index < 12; ++$index) {
            $counters[] = [$base + 2 * $index, 2, $bias + $index];
        }
    }
    foreach ([-0x12b4, -0x12b6, -0x12b2, -0x14c4, -0x14c2, -0x14c0, -0x12f0] as $offset) {
        $counters[] = [$a5 + $offset, 2, 7];
    }
    yield id02MenuCommand($logs, 1, 1);
    yield id02MenuCommand($logs, 1, 3);
    foreach (range(1, 13) as $item) {
        yield id02MenuCommand($logs, 2, $item);
    }
    yield id02MenuCommand($logs, 2, 9, results: ['jt' => [0x13a => [0]]], note: 'kept open');
    yield id02MenuCommand($logs, 2, 4, $counters, note: 'counters set');
    yield id02MenuCommand($logs, 2, 4, results: ['jt' => [0x82 => [0]]], note: 'check declines');
    yield id02MenuCommand($logs, 3, 2);
    yield id02MenuCommand($logs, 3, 4, results: ['trap' => [0xa9c2 => [0x100]]], note: 'taken by a desk accessory');
    foreach ([4 => 10, 5 => 11] as $menu => $last) {
        foreach (range(1, $last) as $item) {
            yield id02MenuCommand($logs, $menu, $item);
        }
    }
    yield id02MenuCommand($logs, 0, 1);
    yield id02MenuCommand($logs, 6, 2);
    foreach ([
        ['started', [], []], ['not ready', [], ['jt' => [0x132 => [0]]]], ['check declines', [], ['jt' => [0x82 => [0]]]],
        ['window down', [[$a5 - 0x14c6, 2, 0]], []], ['no game', [[$a5 - 0x12f8, 2, 0xfffe]], []],
    ] as [$label, $writes, $results]) {
        yield id02Case("mission: $label", 'start_new_mission', 0x35e4, [], [], [...EVENT_MONOCHROME, ...$counters, ...$writes],
            id02EventCaseFields($logs, results: $results));
    }
}

try {
    [$base, $logs] = id02EventSetup();
    writeId02EventFixture($argv, 'commands', $base, $logs, id02CommandCases($logs));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
