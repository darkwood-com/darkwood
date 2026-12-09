<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const DRAW_DISTANT_DOTS = 0x1629a;
const WORLD = 0x27000;
const OBJECTS = 0x28000;
const LUMA = 0x27400;
const ERASE = 0x30000;
const PLOT = 0x30100;

function distantDotsCase(string $name, array $objects, int $hostLine = 0, int $tally = 0, int $depth = 8): array
{
    $writes = [
        ...clearedFixtureBuffers([WORLD => 0x600, OBJECTS => 0x1000, 0x38000 => 0x800, 0x26288 => 0x200, 0x265d0 => 0x80]),
        [0x1b5a0, 4, WORLD], [WORLD + 0x9e, 2, $hostLine], [WORLD + 0x88, 4, LUMA], [0x1da84, 4, ERASE], [0x1da80, 4, PLOT],
        [0x1d838, 4, 0], [0x1d834, 4, 0], [0x1d830, 4, 0], [0x20b28, 2, 256], [0x20b26, 2, 200], [0x20aee, 2, -160],
        [0x20aec, 2, 160], [0x20aea, 2, -100], [0x20ae8, 2, 100], [0x1da8a, 2, $tally], [0x1da88, 2, 0x5a5a],
        [0x1b826, 2, $depth], [0x265d0, 2, count($objects)], [0x1da8c, 2, 9],
    ];
    foreach ([0x1000, 0, 0, 0, 0x1000, 0, 0, 0, 0x1000] as $index => $value) {
        $writes[] = [0x1d744 + $index * 2, 2, $value];
    }
    for ($index = 0; $index < 0x100; ++$index) {
        $writes[] = [LUMA + $index * 2, 2, 0x100 + $index];
    }
    foreach ($objects as $index => $entry) {
        $object = OBJECTS + $index * 0x100;
        $controller = $object + 0x60;
        $face = $object + 0xa0;
        $vertices = $object + 0xc0;
        [$x, $y, $z] = $entry['position'];
        array_push($writes,
            [0x265d2 + $index * 4, 4, $object], [$object + 8, 4, $controller], [$object + 0x48, 4, $face], [$object + 0x44, 4, $vertices],
            [$object + 0x32, 2, $entry['shift'] ?? 0], [$object + 0x34, 2, $entry['shift34'] ?? 0],
            [$object + 0x18, 4, $x], [$object + 0x1c, 4, $y], [$object + 0x20, 4, $z], [$controller + 0x3b, 1, isset($entry['vertices']) ? 2 : 0],
            [$face + 0xf, 1, $entry['slot'] ?? 0xff], [$face + 6, 2, 0x1234], [$face + 0xc, 1, 0x40], [$face + 0xd, 1, 0x80], [$face + 0xe, 1, 0xc0],
        );
        foreach (($entry['vertices'] ?? [[0, 0, 0], [0, 0, 0], [0, 0, 0]]) as $vertex => $coordinates) {
            foreach ($coordinates as $axis => $value) {
                $writes[] = [$vertices + $vertex * 12 + $axis * 4, 4, $value];
            }
        }
    }

    return [
        'name' => $name, 'routine' => DRAW_DISTANT_DOTS, 'method' => 'draw_distant_object_dots', 'args' => [],
        'writes' => array_map(static fn (array $write): array => [$write[0], $write[1], $write[2] & ((1 << (8 * $write[1])) - 1)], $writes),
    ];
}

function distantDotsCases(): iterable
{
    $dots = [
        ['position' => [100, 50, 3000]], ['position' => [-400, 20, 7000]], ['position' => [800, -300, 9000]],
        ['position' => [2000, 0, 20000]], ['position' => [0, 0, 2]], ['position' => [9000, 0, 1000]], ['position' => [10, 10, 4000], 'shift' => 2],
    ];
    $trails = [
        ['position' => [1000, 0, 6000], 'vertices' => [[0, 0, 0], [200, 50, 300], [-100, 0, 9000]]],
        ['position' => [-500, 100, 4000], 'shift' => 1, 'shift34' => 3, 'vertices' => [[10, 0, 0], [0, 10, 50], [5, 5, 5]]],
        ['position' => [300, -50, 12000], 'shift' => 3, 'vertices' => [[0, 0, 0], [80, 0, 80], [0, 0, 0]]],
    ];
    yield distantDotsCase('single dots at several depths, off screen and behind', $dots);
    yield distantDotsCase('trails: first two vertices', $trails);
    yield distantDotsCase('host line routine: queue emptied first', $dots, hostLine: 1);
    $coloured = array_map(static fn (array $dot): array => $dot + ['slot' => 5], array_slice($dots, 0, 3));
    yield distantDotsCase('colour tally running', $coloured, tally: 0x0107);
    yield distantDotsCase('palette slot assigned at depth 1', [$coloured[0]], depth: 1);
    yield distantDotsCase('empty queue', []);
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_distant_dots_cases.php [OUTPUT.json]\n";
        exit(0);
    }
    if ($argc > 2) {
        throw new \InvalidArgumentException('Specify at most one output file.');
    }
    $fixture = overlayFixtures(distantDotsCases(), callLogs: [[ERASE, 0x38004, 0], [PLOT, 0x38404, 4, 0, 3]],
        stackGuard: [STACK_TOP - 0x1000, STACK_TOP + 0x40]);
    $output = $argv[1] ?? dirname(__DIR__, 2).'/godot/tests/original/port/fixtures/distant_dots_cases.json';
    writeOverlayFixture($fixture, $output);
    foreach ($fixture['cases'] as $case) {
        printf("%s: %d bytes changed\n", $case['name'], count($case['changes']));
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
