<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/cockpit_fixtures.php';

const TEXT_OUT = 0x30500;
const SUBJECT = 0x27e00;
const SUBJECT_PLANE = 0x27f00;
const STRINGS = 0x28000;
const CURSOR = 0x30600;
const SPAN_FILLER = 0x30700;
const FRAME = 0x2a000;
const READOUT_LOGS = [...GAUGE_LOGS, [TEXT_OUT, 0x39a04, 6, 0, 3], [SPAN_FILLER, 0x39e04, 5], [CURSOR, 0x39e84, 0]];

function readoutCase(string $name, string $method, array $args = [], array $extra = [], int $panels = 0, int $drawn = 0, int $hostLine = 0): array
{
    $world = COCKPIT_WORLD;
    $player = COCKPIT_PLAYER;
    $writes = [
        ...gaugeBase($drawn, $hostLine),
        ...clearedFixtureBuffers([0x39a00 => 0x600, SUBJECT => STRINGS + 0x100 - SUBJECT]),
        ...cockpitWrites([
            [$world + 0x27a, 4, TEXT_OUT], [$world + 0x2c2, 4, CURSOR], [0x20ac0, 4, SPAN_FILLER],
            [0x20ad8, 4, 0x2b000], [0x20ad4, 4, 0x2b400], [0x25f34, 4, 0], [0x25f38, 4, 0],
            [0x25f3c, 4, 0], [0x25f40, 4, 0], [0x25f44, 4, 0], [0x1b828, 2, 80],
            [0x20b2a, 2, 64], [0x20b2c, 2, 40], [0x1bd90, 4, 3], [0x1bd94, 4, 0],
            [0x1bd98, 4, 0], [0x1bd9c, 4, 0], [0x1bda0, 4, 0], [0x25f48, 2, 0],
            [0x20ae4, 2, $panels], [0x1d858, 2, 0], [0x1b888, 4, SUBJECT], [SUBJECT, 4, SUBJECT_PLANE],
            [0x20ae2, 2, 0], [0x25ff2, 2, 0], [0x26672 + 2, 2, 0], [0x26676 + 2, 2, 0], [$world + 0xe2, 2, 7],
            [COCKPIT_PLANE + 0x1c, 4, 12345], [$player + 0x62a, 4, 0x1500], [$player + 0x22, 2, 0x1234], [0x1bc80, 4, -2400],
            [SUBJECT_PLANE + 0x1c, 4, -777], [SUBJECT + 0x62a, 4, -100], [SUBJECT + 0x22, 2, -0x2000],
            [0x1b826, 2, 8], [$world + 0x25c, 2, 0x3c], [$world + 0x238, 2, 2], [$world + 0x23a, 2, 9],
            [$world + 0x23c, 2, 1], [$world + 0x23e, 2, 5], [$world + 0x242, 2, 0], [$world + 0x244, 2, 12],
            [$world + 0x246, 2, 3], [$world + 0x248, 2, 10], [$world + 0x24c, 4, FRAME], [$world + 0x250, 4, FRAME + 0x30],
            [$world + 0x254, 4, FRAME + 0x400], [$world + 0x258, 4, FRAME + 0x500],
        ]),
        ...clearedFixtureBuffers([FRAME => 0x800]),
        ...cockpitWrites($extra),
    ];
    $routines = ['update_view_readouts_and_overlays' => 0xcfec, 'mark_view_overlays_drawn' => 0xd25c, 'c_strlen' => 0x1a73e];

    return ['name' => $name, 'routine' => $routines[$method], 'method' => $method, 'args' => $args,
        'writes' => $writes, 'recordD0' => $method === 'c_strlen'];
}

function readoutCache(array $values): array
{
    $writes = [];
    foreach ($values as $index => $value) {
        $writes[] = [0x25ff4 + 2 * $index, 2, $value];
    }

    return $writes;
}

function readoutCases(): iterable
{
    $update = 'update_view_readouts_and_overlays';
    yield readoutCase('readouts: inset 4 resets and prints all four (five passes)', $update, [0], [[0x20ae2, 2, 4]]);
    yield readoutCase('readouts: inset 0, nothing', $update, [0]);
    yield readoutCase('readouts: one pass from index 2 (heading)', $update, [0], [[0x20ae2, 2, 1], [0x25ff2, 2, 2], ...readoutCache([0, 0, 0, 0])]);
    yield readoutCase('readouts: two passes, index 3 wraps to 0', $update, [0], [[0x20ae2, 2, 2], [0x25ff2, 2, 3], ...readoutCache([1, 1, 1, 1])]);
    yield readoutCase('readouts: cached values unchanged', $update, [0], [[0x20ae2, 2, 3], [0x25ff2, 2, 0], ...readoutCache([1234, 0x48a, 0x0f6, 0x7fff])]);
    yield readoutCase('readouts: view 7, designated aircraft, climb skipped', $update, [0], [[0x20ae2, 2, 4], [0x1d858, 2, 7]]);
    yield readoutCase('readouts: negative altitude and speed', $update, [0], [[0x20ae2, 2, 2], [COCKPIT_PLANE + 0x1c, 4, -99999], [COCKPIT_PLAYER + 0x62a, 4, -9000]]);
    yield readoutCase('readouts: zero values', $update, [0], [[0x20ae2, 2, 4], [COCKPIT_PLANE + 0x1c, 4, 0],
        [COCKPIT_PLAYER + 0x62a, 4, 0], [COCKPIT_PLAYER + 0x22, 2, 0], [0x1bc80, 4, 0]]);
    yield readoutCase('readouts: heading word -1 and climb 0x7fff', $update, [0],
        [[0x20ae2, 2, 4], [COCKPIT_PLAYER + 0x22, 2, -1], [0x1bc80, 4, 0x7fff]]);
    yield readoutCase('panels drawn: sky, tape, frame and instruments', $update, [1], panels: 1);
    yield readoutCase('panels drawn, readouts drawn: offset kept, unchanged needles skipped', $update, [0], [[0x1bd7c, 4, 0x4321]], panels: 1, drawn: 1);
    yield readoutCase('panels drawn, host line routine: no sky or tape', $update, [5], panels: 1, hostLine: 1);
    yield readoutCase('mark overlays drawn', 'mark_view_overlays_drawn', [], [[0x25ffc, 2, 0], [0x20ae4, 2, 7]]);
    yield readoutCase('mark overlays drawn with the host line routine', 'mark_view_overlays_drawn', [], [[0x20ae4, 2, 7]], hostLine: 1);
    foreach (['', 'a', 'hello, world', pack('C*', ...range(1, 199))] as $text) {
        $writes = [];
        foreach (str_split($text."\0") as $index => $byte) {
            $writes[] = [STRINGS + $index, 1, ord($byte)];
        }
        yield readoutCase(sprintf('strlen of %d bytes', strlen($text)), 'c_strlen', [STRINGS], $writes);
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

try {
    $output = overlayFixtureOutput($argv, 'readout');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(readoutCases(), callLogs: READOUT_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
