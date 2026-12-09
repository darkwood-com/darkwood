<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id06_raster_layout.php';

const RENDER_DESTINATION = 0x70000;
const RENDER_STRIDE = 0x40;

function renderCases(array $base, array $logs): iterable
{
    // The presenter receives a stub for its indirect renderer call. The other cases run the real renderer.
    $rendererLogs = array_slice($logs, 0, -1);
    $empty = rasterScene($base, $rendererLogs);
    $two = rasterScene($base, $rendererLogs, [rasterPolygon(RASTER_TRIANGLE, 7, 1), rasterPolygon(RASTER_WIDE, 9, 2)]);
    $overlap = [
        rasterPolygon([[-60, -30], [40, -30], [40, 20], [-60, 20]], 3, 5),
        rasterPolygon([[0, -40], [90, 0], [0, 40], [-90, 0]], 12, 2),
    ];
    $overlapping = rasterScene($base, $rendererLogs, $overlap);
    $renderMethod = 'render_scanline_spans';
    $widths = [2, 2, 4, 4];
    $first = [0, 0x20, RENDER_DESTINATION, RENDER_STRIDE];
    $whole = [0, RASTER_HEIGHT, RENDER_DESTINATION, RENDER_STRIDE];
    $afterBand = rasterScene($base, $rendererLogs, [...$overlap, [$renderMethod, $widths, $first, []]]);
    $render = [
        ['no polygons', $whole, $empty],
        ['two polygons', $whole, $two],
        ['overlapping, depth ordered', $whole, $overlapping],
        ['first band', $first, $overlapping],
        ['continued band', [1, 0x40, RENDER_DESTINATION + 0x800, 0x30], $afterBand],
    ];
    foreach ($render as [$name, $arguments, $writes]) {
        yield ["render: $name", $renderMethod, $widths, $arguments, $writes, $rendererLogs];
    }

    $band = [...$two, [SEGMENT_A5 - 0x1372, 2, 0x200], [SEGMENT_A5 - 0x137a, 2, 1]];
    $present = [
        ['whole target', [0, 0, 0], $two],
        ['one band', [RENDER_DESTINATION, 0x100, 5], $band],
        ['bands of 0x20', [RENDER_DESTINATION, 0x20, 5], $band],
        ['bands of 0x25, depth 8', [RENDER_DESTINATION, 0x25, 6], [...$overlapping, [SEGMENT_A5 - 0x1372, 2, 0x1ff], [SEGMENT_A5 - 0x137a, 2, 8]]],
        ['no row table', [RENDER_DESTINATION, 0x20, 5], []],
    ];
    foreach ($present as [$name, $arguments, $writes]) {
        yield ["rasterize: $name", 'rasterize_and_present', [4, 4, 4], $arguments, $writes, $logs];
    }
}

try {
    $output = overlayFixtureOutput($argv, 'id06_render');
    if ($output === null) {
        exit(0);
    }
    $base = [...rasterBase(), ...clearedFixtureBuffers([RASTER_LOGS + 0x3800 => 0x800])];
    $logs = [
        ...rasterLogs(),
        ['jt', 0x322, RASTER_LOGS + 0x3804, [4, 4, 4, 4], false, 0, []],
        ['addr', SEGMENT_A5 + 0x192, RASTER_LOGS + 0x3c04, [2, 2, 4, 4], false, 0, []],
    ];
    $image = segmentBinary('ID06');
    $entries = [];
    foreach (renderCases($base, $logs) as [$name, $method, $widths, $arguments, $writes, $caseLogs]) {
        [$changes, , $a7] = runSegmentCase($image, RASTER_ROUTINES[$method], rasterFrame($widths, $arguments),
            [...$base, ...$writes], $caseLogs, memorySize: RASTER_MEMORY_SIZE);
        $entries[] = ['name' => $name, 'method' => $method, 'args' => $arguments, 'writes' => $writes, 'changes' => $changes, 'a7' => $a7];
    }
    writeOverlayFixture([
        'memory_size' => RASTER_MEMORY_SIZE, 'a5' => SEGMENT_A5, 'stack_top' => SEGMENT_STACK_TOP,
        'stack_guard' => SEGMENT_STACK_GUARD, 'common_writes' => $base, 'call_logs' => fixtureSegmentLogs($logs),
        'port_vars' => ['code_base' => SEGMENT_CODE], 'cases' => $entries,
    ], $output);
    printf("%d cases\n", count($entries));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
