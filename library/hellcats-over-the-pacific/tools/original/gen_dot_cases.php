<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const ERASE8 = 0x15e9e;
const PLOT8 = 0x15f1e;
const ERASE4 = 0x15f98;
const PLOT4 = 0x16108;
const PLOT_BW = 0x16210;
const FILL_POLYGON = 0x3f400;
const WORLD = 0x23000;
const SCREEN = 0x28000;
const ROW = 64;
const RECORDS = 0x26288;
const RECORD = RECORDS + 14 * 2;

function dotCase(string $name, int $routine, array $args, array $extra = []): array
{
    $method = match ($routine) {
        ERASE8 => 'erase_dots_depth8', PLOT8 => 'plot_dot_depth8',
        ERASE4 => 'erase_dots_depth4', PLOT4 => 'plot_dot_depth4', PLOT_BW => 'plot_dot_bw',
    };
    $writes = [
        ...clearedFixtureBuffers([WORLD => 0x100, RECORDS => 14 * 32]),
        [0x3f4fc, 4, 0], [0x3f500, 4, 0],
        [0x1b5a0, 4, WORLD], [WORLD + 6, 4, SCREEN], [WORLD + 0x10, 2, ROW], [WORLD + 0x7c, 4, FILL_POLYGON],
        [0x20b2a, 2, 64], [0x20b2c, 2, 32], [0x1da88, 2, 0xffa7], [0x1da8c, 2, 0], [0x1c1be, 2, 5],
        ...$extra,
    ];

    return ['name' => $name, 'routine' => $routine, 'method' => $method, 'args' => $args, 'writes' => $writes];
}

/** Stored dot record followed by the four on-screen bytes around the dot. */
function dotRecord(int $index, int $pixel, int $phase, int $size, int $colour, array $saved, array $screen): array
{
    $record = RECORDS + 14 * $index;

    return [
        [$record, 4, $pixel], [$record + 4, 2, $phase], [$record + 6, 2, $size], [$record + 8, 1, $colour],
        [$record + 9, 1, $saved[0]], [$record + 10, 1, $saved[1]], [$record + 11, 1, $saved[2]], [$record + 12, 1, $saved[3]],
        [$pixel, 1, $screen[0]], [$pixel + 1, 1, $screen[1]], [$pixel + ROW, 1, $screen[2]], [$pixel + ROW + 1, 1, $screen[3]],
    ];
}

function dotCases(): iterable
{
    $p1 = SCREEN + 5 * ROW + 7;
    $p2 = SCREEN + 20 * ROW + 30;
    $p3 = SCREEN + 40 * ROW + 50;
    foreach (range(1, 4) as $size) {
        yield dotCase("plot 8-bit dot size $size", PLOT8, [RECORD, 0xffffffca, 0xfffffff0, $size]);
    }
    yield dotCase('plot 8-bit dot at negative screen x', PLOT8, [RECORD, 0xffffff90, 3, 2]);
    yield dotCase('erase 8-bit dots: matching and overdrawn pixels', ERASE8, [], [
        [0x1da8c, 2, 3],
        ...dotRecord(0, $p1, 0, 4, 0xa7, [1, 2, 3, 4], [0xa7, 0xa7, 0x11, 0xa7]),
        ...dotRecord(1, $p2, 0, 2, 0xa7, [5, 6, 7, 8], [0xa7, 0xa7, 0xa7, 0xa7]),
        ...dotRecord(2, $p3, 0, 1, 0x33, [9, 10, 11, 12], [0x34, 0x33, 0x33, 0x33]),
    ]);
    yield dotCase('erase 8-bit dots: none', ERASE8, []);
    foreach (range(1, 4) as $size) {
        yield dotCase("plot 4-bit dot, even pixel, size $size", PLOT4, [RECORD, 0xffffffca, 4, $size]);
        yield dotCase("plot 4-bit dot, odd pixel, size $size", PLOT4, [RECORD, 0xffffffcb, 4, $size]);
    }
    yield dotCase('plot 4-bit dot at negative odd x (phase -1)', PLOT4, [RECORD, 0xffffffbd, 2, 4]);
    yield dotCase('erase 4-bit dots: phase 0 and phase 1, partly overdrawn', ERASE4, [], [
        [0x1da8c, 2, 4],
        ...dotRecord(0, $p1, 0, 4, 0xa7, [0x12, 0x34, 0x56, 0x78], [0xa7, 0x99, 0x7a, 0x99]),
        ...dotRecord(1, $p2, 1, 4, 0xa7, [0x12, 0x34, 0x56, 0x78], [0x97, 0xa9, 0x37, 0xa3]),
        ...dotRecord(2, $p3, 1, 2, 0xa7, [0xfe, 0xdc, 0xba, 0x98], [0x87, 0xa0, 0x07, 0x00]),
        ...dotRecord(3, $p1 + 3, 0, 3, 0x5a, [0xff, 0xee, 0xdd, 0xcc], [0x5a, 0, 0, 0]),
    ]);
    yield dotCase('plot 1-bit dot size 1 (polygon logged)', PLOT_BW, [RECORD, 100, 60, 1]);
    yield dotCase('plot 1-bit dot size 4 (polygon logged)', PLOT_BW, [RECORD, 0xfffffff6, 0xfffffffe, 4]);
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_dot_cases.php [OUTPUT.json]\n";
        exit(0);
    }
    if ($argc > 2) {
        throw new \InvalidArgumentException('Specify at most one output file.');
    }
    $fixture = overlayFixtures(dotCases(), callLogs: [[FILL_POLYGON, 0x3f500, 4, 3, 8]]);
    $output = $argv[1] ?? dirname(__DIR__, 2).'/godot/tests/original/port/fixtures/dot_cases.json';
    writeOverlayFixture($fixture, $output);
    foreach ($fixture['cases'] as $case) {
        printf("%s: %d bytes changed\n", $case['name'], count($case['changes']));
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
