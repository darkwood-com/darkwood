<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id06_raster_layout.php';

function rasterCaseDefinitions(array $base, array $logs): iterable
{
    $scene = rasterScene($base, $logs);
    $polygons = rasterScene($base, $logs, [rasterPolygon(RASTER_TRIANGLE, 7, 1), rasterPolygon(RASTER_WIDE, 9, 2)]);
    $allocationFails = [[RASTER_NEW_PTR_COUNT, 4, 10]];
    $targetWidths = [4, 2, 2, 2, 2];
    $target = [0x60000, 0x40, 5, RASTER_WIDTH, RASTER_HEIGHT];
    $pattern = 'alloc_pattern_tables';
    $getPattern = 'get_pattern_table';
    $aligned = 'alloc_aligned_clear';
    $initialize = 'init_raster_target';
    yield ['init pattern tables', 'init_pattern_tables', [], [], $scene];
    yield ['alloc pattern tables from scratch', $pattern];
    yield ['alloc pattern tables already there', $pattern, [], [], $scene];
    yield ['alloc pattern tables, out of memory', $pattern, [], [], $allocationFails];
    yield ['get pattern table from scratch', $getPattern];
    yield ['get pattern table existing', $getPattern, [], [], $scene];
    yield ['get pattern table, out of memory', $getPattern, [], [], $allocationFails];
    yield ['alloc aligned, low free memory', $aligned, [4], [0x123], [[RASTER_LOGS, 4, 0x1000]]];
    yield ['alloc aligned, plenty', $aligned, [4], [0x10]];
    yield ['alloc aligned fails', $aligned, [4], [0x10], $allocationFails];
    yield ['free aligned null', 'free_aligned', [4], [0]];
    yield ['free aligned block', 'free_aligned', [4], [rasterAllocation(0) + 0xc], $scene];
    yield ['init raster target from scratch', $initialize, $targetWidths, $target];
    yield ['init raster target, odd sizes', $initialize, $targetWidths, [0x61000, 0x21, 0x1ff, 0x101, 0x31]];
    yield ['init raster target again (reuse)', $initialize, $targetWidths, [0x62000, 0x40, 3, RASTER_WIDTH, 0x20], $scene];
    yield ['init raster target, pattern alloc fails', $initialize, $targetWidths, $target, $allocationFails];
    yield ['set raster base', 'set_raster_target_base', [4], [0x70000], $scene];
    yield ['set raster base without a target', 'set_raster_target_base', [4], [0x70000]];
    yield ['raster size', 'get_raster_target_size', [4, 4], [RASTER_OUT, RASTER_OUT + 2], $scene];
    yield ['raster size without a target', 'get_raster_target_size', [4, 4], [RASTER_OUT, RASTER_OUT + 2]];
    yield ['row table fields colour 9, 40 rows', 'init_row_table_fields', [2, 2], [9, 40], $scene];
    yield ['free row table', 'free_row_table', [], [], $scene];
    yield ['alloc row table, more rows (re-made)', 'alloc_row_table', [2, 2], [2, 0x80], $scene];
    yield ['alloc row table, fewer rows (kept)', 'alloc_row_table', [2, 2], [2, 0x10], $scene];
    yield ['alloc row table without a target', 'alloc_row_table', [2, 2], [2, 0x10]];
    yield ['init edge pool on the scene', 'init_edge_pool', [], [], $scene];
    yield ['init edge pool without rows', 'init_edge_pool'];
    yield ['realloc row table', 'realloc_row_table', [2], [0x30], $scene];
    yield ['reset edge table', 'reset_edge_table', [], [], $polygons];
    yield ['reset edge table, flag set', 'reset_edge_table', [], [], [...$polygons, [rasterAllocation(3) + 0xc + 0x14, 4, 1]]];
    yield ['rebase rows for a band', 'rebase_edge_rows_for_band', [2], [0x20], $polygons];
    yield ['restore rows after a band', 'restore_edge_rows_after_band', [2], [0x20], $polygons];
    yield ['rect polygon', 'add_rect_polygon', [2, 2, 2, 2, 2], [4, -30, -10, 50, 20], $scene];
    yield ['rect polygon off the left', 'add_rect_polygon', [2, 2, 2, 2, 2], [4, -500, -10, -300, 20], $scene];

    foreach ([0, 7, 0x100, 0x7fff, -1, 0x1ff] as $value) {
        yield ["colour map $value", 'lookup_colour_map', [2], [$value], $scene];
    }
    foreach ([0x07e0, 0x0400, 0x1234] as $value) {
        yield [sprintf('reverse colour 0x%x', $value), 'reverse_lookup_colour_map', [2], [$value], $scene];
    }
    foreach ([[0, 0, 0], [0xffff, 0xffff, 0xffff], [0x8000, 0x4000, 0xc000], [0x1200, 0xff00, 0x0100]] as $rgb) {
        yield [sprintf('grey pattern 0x%x,0x%x,0x%x', ...$rgb), 'rgb_to_bw_pattern', [2, 2, 2], $rgb, $scene];
    }
    foreach ([10, 0, 1000, 1, -5] as $rows) {
        yield ["active rows $rows", 'set_active_row_count', [4], [$rows], $scene];
    }
    yield ['active rows without a target', 'set_active_row_count', [4], [10]];

    $shapes = [
        'triangle' => RASTER_TRIANGLE,
        'wide' => RASTER_WIDE,
        'tall' => [[-30, -80], [30, -60], [10, 90]],
        'wholly left' => [[-600, 0], [-300, 10], [-400, 30]],
        'wholly right' => [[300, 0], [600, 10], [400, 30]],
        'flat edges' => [[-20, 5], [40, 5], [40, 25], [-20, 25]],
        'corner sliver' => [[-256, -48], [255, 47], [-256, 47]],
    ];
    foreach ($shapes as $name => $points) {
        [$routine, $widths, $arguments, $writes] = rasterPolygon($points, 6, 3);
        yield ["polygon $name", $routine, $widths, $arguments, [...$scene, ...$writes]];
    }
    [$routine, $widths, $arguments, $writes] = rasterPolygon(RASTER_TRIANGLE, 6, 3);
    $pool = rasterAllocation(5) + 0xc;
    yield ['polygon with a full pool', $routine, $widths, $arguments, [...$polygons, ...$writes, [$pool + 0x8a4, 4, $pool + 0x5b7c]]];
}

function rasterCases(array $base, array $logs): iterable
{
    $returnVoid = [
        'free_row_table', 'set_raster_target_base', 'set_active_row_count', 'reset_edge_table',
        'add_rect_polygon', 'rebase_edge_rows_for_band', 'restore_edge_rows_after_band',
    ];
    $returnWord = ['lookup_colour_map', 'reverse_lookup_colour_map', 'add_polygon_edges'];
    foreach (rasterCaseDefinitions($base, $logs) as $definition) {
        [$name, $method] = $definition;
        $arguments = $definition[3] ?? [];
        $fields = match (true) {
            in_array($method, $returnVoid, true) => [],
            in_array($method, $returnWord, true) => ['d0' => 0xffff, 'd0_mask' => 0xffff],
            default => ['d0' => 0xffffffff],
        };
        yield [$name, $method, RASTER_ROUTINES[$method], rasterFrame($definition[2] ?? [], $arguments),
            array_map(static fn (int $value): int => $value & 0xffffffff, $arguments), $definition[4] ?? [], $fields];
    }
}

try {
    $base = rasterBase();
    $logs = rasterLogs();
    recordSegmentFixture($argv, 'ID06', 'id06_raster', $base, $logs, rasterCases($base, $logs), RASTER_MEMORY_SIZE);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
