<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/segment_fixtures.php';
require_once __DIR__.'/fixture_random.php';

const RASTER_MEMORY_SIZE = 0x80000;
const RASTER_DATA = 0x10000;
const RASTER_OUT = 0x11000;
const RASTER_LOGS = 0x12000;
const RASTER_NEW_PTR_COUNT = RASTER_LOGS + 0x2004;
const RASTER_WIDTH = 0x200;
const RASTER_HEIGHT = 0x60;
const RASTER_TRIANGLE = [[-50, -20], [60, 10], [-10, 40]];
const RASTER_WIDE = [[-400, -10], [400, -30], [380, 30], [-420, 20]];
const RASTER_ROUTINES = [
    'init_pattern_tables' => 0x4, 'alloc_pattern_tables' => 0xb0, 'get_pattern_table' => 0xf4,
    'rgb_to_bw_pattern' => 0x116, 'lookup_colour_map' => 0x17c, 'reverse_lookup_colour_map' => 0x1a2,
    'alloc_aligned_clear' => 0x1dc, 'free_aligned' => 0x24c, 'init_row_table_fields' => 0x26c,
    'render_scanline_spans' => 0x318, 'free_row_table' => 0x512, 'alloc_row_table' => 0x598,
    'init_edge_pool' => 0x666, 'init_raster_target' => 0x7b0, 'set_raster_target_base' => 0x87a,
    'set_active_row_count' => 0x8a2, 'get_raster_target_size' => 0x916, 'realloc_row_table' => 0x942,
    'reset_edge_table' => 0x96e, 'add_polygon_edges' => 0x9d8, 'add_rect_polygon' => 0xd02,
    'rebase_edge_rows_for_band' => 0xd84, 'restore_edge_rows_after_band' => 0xdca, 'rasterize_and_present' => 0xe10,
];

function rasterAllocation(int $index): int
{
    return 0x40000 + 0x6000 * $index;
}

function rasterLogs(): array
{
    return [
        ['jt', 0x212, RASTER_LOGS + 4, [], true, 4, []],
        ['jt', 0x21a, RASTER_LOGS + 0x1004, [4], true, 4, [0 => 0]],
        ['jt', 0x232, RASTER_NEW_PTR_COUNT, [4], true, 4, [], [...array_map(rasterAllocation(...), range(0, 9)), 0]],
        ['jt', 0x23a, RASTER_LOGS + 0x3004, [4], true, 0, []],
    ];
}

function rasterBase(): array
{
    $random = new FixtureRandom(0x1d06);
    $writes = [
        ...clearedFixtureBuffers([
            RASTER_DATA => RASTER_OUT + 0x100 - RASTER_DATA,
            RASTER_LOGS => 0x4000,
            SEGMENT_A5 - 0x1f00 => 0x1f00,
        ]),
        [0x904, 4, SEGMENT_A5],
    ];
    for ($index = 0; $index < 0x200; ++$index) {
        $writes[] = [SEGMENT_A5 - 0x1ed6 + $index, 1, $random->below(256)];
    }
    $writes[] = [RASTER_LOGS, 4, 0x100000];

    return $writes;
}

function rasterPolygon(array $points, int $colour, int $depth): array
{
    $writes = [];
    foreach ($points as $index => [$x, $y]) {
        $writes[] = [RASTER_DATA + 8 * $index, 4, $x & 0xffffffff];
        $writes[] = [RASTER_DATA + 8 * $index + 4, 4, $y & 0xffffffff];
    }

    return ['add_polygon_edges', [4, 4, 4, 4], [count($points), $colour, $depth, RASTER_DATA], $writes];
}

function rasterFrame(array $widths, array $arguments): array
{
    return array_map(static fn (int $width, int $argument): array => [$width, $argument & ((1 << (8 * $width)) - 1)], $widths, $arguments);
}

/** Build the raster target with the original code and retain its longword writes for replay. */
function rasterScene(array $base, array $logs, array $steps = []): array
{
    $emulator = new Unicorn68k('', RASTER_MEMORY_SIZE);
    $emulator->write(SEGMENT_CODE, segmentBinary('ID06'));
    applyFixtureWrites($emulator, $base);
    $emulator->setRegister(Unicorn68k::A5, SEGMENT_A5);
    [$stubs, $traps] = segmentHandlers($logs, SEGMENT_A5, SEGMENT_CODE);
    $before = $emulator->snapshot();
    $init = ['init_raster_target', [4, 2, 2, 2, 2], [0x60000, 0x40, 5, RASTER_WIDTH, RASTER_HEIGHT], []];
    foreach ([$init, ...$steps] as [$routine, $widths, $arguments, $writes]) {
        applyFixtureWrites($emulator, $writes);
        $stack = SEGMENT_STACK_TOP;
        foreach (array_reverse(rasterFrame($widths, $arguments)) as [$width, $value]) {
            $stack -= $width;
            segmentValue($emulator, $stack, $width, $value);
        }
        $emulator->call(SEGMENT_CODE + RASTER_ROUTINES[$routine], [], $stack, $stubs, $traps);
    }
    $after = $emulator->snapshot();
    $changes = [];
    for ($address = 0; $address < RASTER_MEMORY_SIZE; $address += 4) {
        if ($address === SEGMENT_STACK_GUARD[0]) {
            $address = SEGMENT_STACK_GUARD[1];
        }
        $word = substr($after, $address, 4);
        if ($word !== substr($before, $address, 4)) {
            $changes[] = [$address, 4, unpack('N', $word)[1]];
        }
    }

    return $changes;
}
