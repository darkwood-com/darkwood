<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';
require_once __DIR__.'/fixture_random.php';

const NEW_ROWS = 0x27000;
const OLD_ROWS = 0x27800;
const POINTERS = 0x27f00;
const SCREEN = 0x28000;
const WIDTH = 160;
const INIT_DEPTH8 = 0x3714;
const FILL_DEPTH8 = 0x3794;
const PALETTE_DEPTH8 = [0x1111, 0x2222, 0x3434, 0x5656, 0x7a7a];
const PALETTE_DEPTH4 = [0x1122, 0x3344, 0x5a6b, 0x7c8d, 0x9eaf];
const VARIANTS = [
    'a' => [0x3246, 0x329a, 0x3222, 'init_span_table_32ba', true],
    'b' => [0x33f2, 0x3446, 0x33ce, 'init_span_table_3466', false],
    'c' => [0x3594, 0x35e8, 0x3570, 'init_span_table_3608', false],
];

function spanRow(FixtureRandom $random, array $colours, int $maxCuts, ?array $base = null): array
{
    if ($base !== null && $random->fraction() < 0.5) {
        return array_map(static fn (array $span): array => [
            $span[0],
            $random->fraction() < 0.6 ? $span[1] : $colours[$random->below(count($colours))],
        ], $base);
    }
    $count = $random->below($maxCuts + 1);
    // For this 159-element range CPython samples by drawing distinct positions.
    $selected = [];
    while (count($selected) < $count) {
        $selected[$random->below(WIDTH - 1) + 1] = true;
    }
    $cuts = array_keys($selected);
    sort($cuts, SORT_NUMERIC);
    $cuts[] = WIDTH;

    return array_map(static fn (int $end): array => [$end, $colours[$random->below(count($colours))]], $cuts);
}

function spanRecords(int $address, array $rows): array
{
    $writes = [];
    foreach ($rows as $spans) {
        $writes[] = [$address, 4, count($spans)];
        $address += 4;
        foreach ($spans as [$end, $colour]) {
            $writes[] = [$address, 4, ($end << 16) | $colour];
            $address += 4;
        }
    }
    $writes[] = [$address, 4, 0xdead0001];

    return $writes;
}

/** Copy the original initializer's words into each filler case. */
function initializedSpanTables(int $routine, array $tables, int $words): array
{
    $emulator = initializedOverlay();
    $emulator->call($routine, [], STACK_TOP);
    $memory = $emulator->snapshot();
    $writes = [];
    foreach ($tables as $address) {
        foreach (array_values(unpack('N*', substr($memory, $address, $words * 4))) as $offset => $value) {
            $writes[] = [$address + 4 * $offset, 4, $value];
        }
    }

    return $writes;
}

function blankSpanTables(array $tables, int $words): array
{
    $writes = [];
    foreach ($tables as $address) {
        for ($index = 0; $index < $words; ++$index) {
            $writes[] = [$address + 4 * $index, 4, 0];
        }
    }

    return $writes;
}

function spanFillerWrites(int $depth, int $seed, int $rows, array $tables): array
{
    [$colours, $maxCuts, $screenSize] = $depth === 8 ? [PALETTE_DEPTH8, 5, 0x200] : [PALETTE_DEPTH4, 6, 0x180];
    $random = new FixtureRandom($seed);
    $oldRows = $newRows = [];
    for ($row = 0; $row < $rows; ++$row) {
        $oldRows[] = spanRow($random, $colours, $maxCuts);
    }
    foreach ($oldRows as $oldRow) {
        $newRows[] = spanRow($random, $colours, $maxCuts, $oldRow);
    }
    $writes = blankSpanTables([NEW_ROWS], intdiv(POINTERS + 0x10 - NEW_ROWS, 4));
    for ($index = 0; $index < $screenSize; ++$index) {
        $writes[] = [SCREEN + 4 * $index, 4, (0xc0c1c2c3 + 0x04040404 * $index) & 0xffffffff];
    }

    return [...$writes, ...$tables, ...spanRecords(NEW_ROWS, $newRows), ...spanRecords(OLD_ROWS, $oldRows),
        [POINTERS, 4, NEW_ROWS], [POINTERS + 4, 4, OLD_ROWS]];
}

function spanCase(string $name, int $routine, string $method, array $arguments, array $writes): array
{
    return ['name' => $name, 'routine' => $routine, 'method' => $method, 'args' => $arguments, 'writes' => $writes];
}

function spanDepth8Cases(): iterable
{
    $addresses = [0x20cec, 0x22cec];
    yield spanCase('init: both run-writer tables', INIT_DEPTH8, 'init_code_pointer_tables', [], blankSpanTables($addresses, 0x800));
    $tables = initializedSpanTables(INIT_DEPTH8, $addresses, 300);
    for ($seed = 0; $seed < 8; ++$seed) {
        yield spanCase("fill: seed $seed, 6 rows, even start", FILL_DEPTH8, 'fill_span_rows_8bit',
            [POINTERS, POINTERS + 4, 6, SCREEN + 0x10, 0x100 - WIDTH], spanFillerWrites(8, $seed, 6, $tables));
        yield spanCase("fill: seed $seed, 5 rows, odd start", FILL_DEPTH8, 'fill_span_rows_8bit',
            [POINTERS, POINTERS + 4, 5, SCREEN + 0x11, 0x101 - WIDTH], spanFillerWrites(8, 100 + $seed, 5, $tables));
    }
    yield spanCase('fill: one row, start +2', FILL_DEPTH8, 'fill_span_rows_8bit',
        [POINTERS, POINTERS + 4, 1, SCREEN + 0x12, 0], spanFillerWrites(8, 999, 1, $tables));
}

function spanDepth4Cases(): iterable
{
    $caseCount = 0;
    foreach (VARIANTS as $variant => [$init, $fill, $table, $initMethod, $handles]) {
        yield spanCase("init $variant: run-writer table", $init, $initMethod, [], blankSpanTables([$table], 9));
        ++$caseCount;
        $tables = initializedSpanTables($init, [$table], 9);
        $pointers = $handles ? [POINTERS, POINTERS + 4] : [NEW_ROWS, OLD_ROWS];
        for ($index = 0; $index < 5; ++$index) {
            $seed = 10 * $index + $caseCount;
            yield spanCase("fill $variant: seed $seed, 5 rows", $fill, "fill_span_rows_4bit_$variant",
                [...$pointers, 5, SCREEN + 0x10, 0x100 - intdiv(WIDTH, 2)], spanFillerWrites(4, $seed, 5, $tables));
            ++$caseCount;
        }
    }
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_span_cases.php 4|8 [OUTPUT.json]\n";
        exit(0);
    }
    if ($argc > 3 || !in_array($argv[1] ?? '', ['4', '8'], true)) {
        throw new \InvalidArgumentException('Specify the pixel depth (4 or 8).');
    }
    $depth = (int) $argv[1];
    $fixture = overlayFixtures($depth === 4 ? spanDepth4Cases() : spanDepth8Cases());
    $filename = $depth === 4 ? 'span4_cases.json' : 'span_fill_cases.json';
    $output = $argv[2] ?? dirname(__DIR__, 2).'/godot/tests/original/port/fixtures/'.$filename;
    writeOverlayFixture($fixture, $output);
    foreach ($fixture['cases'] as $case) {
        printf("%s: %d bytes changed\n", $case['name'], count($case['changes']));
    }
    if ($depth === 8) {
        printf("%d bytes\n", filesize($output));
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
