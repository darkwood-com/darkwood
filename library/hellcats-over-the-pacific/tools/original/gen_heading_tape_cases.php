<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/cockpit_fixtures.php';

const MARKS = 0x27400;
const STRIP = 0x27600;
const TAPE_PERIOD = 40;
const TAPE_LOGS = [
    [0x30000, 0x38004, 4, 3, 2], [0x30100, 0x38404, 1], [0x30200, 0x38804, 1],
    [0x30300, 0x38c04, 2, 0, 2], [0x30400, 0x39004, 5, 2, 2, 4, 2],
    [0x30500, 0x39804, 0], [0xbf90, 0x39c04, 6],
];

function headingTapeCase(
    string $name,
    string $method = 'update_heading_tape',
    array $args = [0],
    int $depth = 8,
    int $panels = 0,
    int $heading = 0x1000,
    int $cached = 0,
    int $offset = 3,
    array $marks = [],
    int $width = 16,
): array {
    $world = COCKPIT_WORLD;
    $writes = [
        ...clearedFixtureBuffers([$world => 0x300, MARKS => 0x100, 0x38000 => 0x2000]),
        ...cockpitWrites([
            [0x1b5a0, 4, $world], [0x1b826, 2, $depth], [0x20ae4, 2, $panels], [0x1d80e, 2, $heading], [0x25ffe, 2, $cached],
            [$world + 6, 4, 0x100000], [$world + 0x10, 2, 0x280], [$world + 0x16, 2, 0x200], [$world + 0x18, 2, 0x30],
            [$world + 0xdc, 4, 0x200000], [$world + 0xe0, 2, 0x140], [$world + 0xe2, 2, 0x150],
            [$world + 0x19a, 2, 0x160], [$world + 0x19c, 2, 0x48], [$world + 0x19e, 2, $width], [$world + 0x1a0, 2, 9],
            [$world + 0x1a4, 2, TAPE_PERIOD], [$world + 0x1a6, 2, 9], [$world + 0x1a8, 2, $offset], [$world + 0x1aa, 2, 0x8060],
            [$world + 0x1b0, 4, STRIP], [$world + 0x1b8, 4, MARKS], [$world + 0x1bc, 4, 0x123400], [$world + 0x25c, 2, 0x77],
            [$world + 0x282, 4, 0x30000], [$world + 0x286, 4, 0x30100], [$world + 0x28a, 4, 0x30200],
            [$world + 0x28e, 4, 0x30300], [$world + 0x29a, 4, 0x30400], [$world + 0x2c2, 4, 0x30500], [0x38400, 4, 0xabcd0000],
        ]),
    ];
    foreach ($marks as $index => $byte) {
        $writes[] = [MARKS + $index, 1, $byte];
    }
    $routines = ['update_heading_tape' => 0xc18a, 'begin_offscreen_drawing' => 0xc0fe, 'end_offscreen_drawing' => 0xc15e];

    return ['name' => $name, 'routine' => $routines[$method], 'method' => $method, 'args' => $args, 'writes' => $writes];
}

function headingMarks(int ...$active): array
{
    return array_map(static fn (int $index): int => (int) in_array($index, $active, true), range(0, TAPE_PERIOD - 1));
}

function headingTapeCases(): iterable
{
    yield headingTapeCase('depth 4, panels undrawn, cursor hook: clear, copy', args: [1], depth: 4);
    yield headingTapeCase('depth 4, panels undrawn: copy split at the period', depth: 4, heading: -0x3000);
    yield headingTapeCase('depth 4, panels drawn: direct copy', depth: 4, panels: 1, heading: 0x2345);
    yield headingTapeCase('depth 4, panels drawn, split', args: [1], depth: 4, panels: 1, heading: -0x3800);
    yield headingTapeCase('depth 4, unchanged, undrawn, cursor hook: clear, then release', args: [1], depth: 4, heading: 0, cached: 35);
    yield headingTapeCase('depth 4, unchanged, panels drawn: nothing', depth: 4, panels: 1, heading: 0, cached: 35);
    yield headingTapeCase('depth 8, panels undrawn: clear, then the marked runs', marks: headingMarks(0, 1, 2, 9, 10, 14, 20, 21, 22, 23, 30, 39));
    yield headingTapeCase('depth 8, panels drawn: runs wrap at the period', panels: 1, heading: -0x3000, cached: 30,
        marks: headingMarks(0, 1, 5, 6, 7, 26, 27, 28, 36, 37, 38, 39));
    yield headingTapeCase('depth 8, nothing marked: no copies', panels: 1, heading: 0x777);
    yield headingTapeCase('depth 8, all marked', panels: 1, heading: 0x2000, marks: array_fill(0, TAPE_PERIOD, 1));
    yield headingTapeCase('depth 8, unchanged: nothing', panels: 1, heading: 0, cached: 35);
    yield headingTapeCase('depth 8, negative position raised twice', panels: 1, heading: 0x3f00, offset: -70, marks: headingMarks(...range(0, 39, 3)));
    yield headingTapeCase('depth 8, wide window over two periods', panels: 1, heading: 0x100, marks: headingMarks(3, 4, 17, 39), width: 90);
    yield headingTapeCase('begin offscreen drawing', 'begin_offscreen_drawing', [0x28000, 0x140, 0x200000, 0x150]);
    yield headingTapeCase('end offscreen drawing', 'end_offscreen_drawing', [0x28000, 0x12345678]);
}

try {
    $output = overlayFixtureOutput($argv, 'heading_tape');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(headingTapeCases(), callLogs: TAPE_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
