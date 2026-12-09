<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/gen_readout_cases.php';
require_once __DIR__.'/overlay_heap_setup.php';

const FRAME_STACK_GUARD = [STACK_TOP - 0x2000, STACK_TOP + 0x40];
const FRAME_HOOKS = [0x78 => 0x30800, 0x80 => 0x30900, 0x84 => 0x30a00, 0x266 => 0x30b00, 0x26a => 0x30c00, 0x26e => 0x30d00];
const MEMORY_HOOKS = [0x2c6 => 0x31c00, 0x2ce => 0x31c40, 0x2d2 => 0x31c80, 0x2d6 => 0x31cc0,
    0x2da => 0x31d00, 0x2de => 0x31d40, 0x2e2 => 0x31d80];
const HANDLES = 0x31e00;
const HANDLE_BUFFERS = 0x3a400;
const CLEAR_PANELS = 0x6eae;
const HOST_BW = 0x30980;
const HOST_COPY = 0x31f00;
const DEPTH_ONE = 0x31f80;
const TAPE_SETUP = 0x31e80;
const TAPE_SWITCH = 0x31ea0;
const TAPE_RELEASE = 0x31ec0;
const TAPE_COPY_BITS = 0x31ee0;
const CHILDREN = [0x33000, 0x33100, 0x33200];
const MAP_A = 0x34000;
const MAP_B = 0x34100;
const SLOT_MAP = 0x34200;
const HOST_WINDOW = 0x34400;
const PAIRS = 0x34500;
const SPAN_A = 0x35000;
const SPAN_B = 0x36000;
const FRAME_EDGES = 0x37000;
const NEAR = 0x31000;
const FAR = 0x32000;
const CAMERA = [100000, 3000, -40000];

function frameCallLogs(): array
{
    $logs = [...READOUT_LOGS, [FRAME_HOOKS[0x78], 0x3a004, 0], [FRAME_HOOKS[0x80], 0x3a044, 1],
        [FRAME_HOOKS[0x84], 0x3a084, 1], [FRAME_HOOKS[0x266], 0x3a0c4, 0], [FRAME_HOOKS[0x26a], 0x3a104, 0],
        [FRAME_HOOKS[0x26e], 0x3a144, 0], [0x30e00, 0x3a184, 0], [0x30f00, 0x3a1c4, 4],
        [HOST_BW, 0x3a204, 3], [HOST_COPY, 0x3a244, 4], [DEPTH_ONE, 0x3a304, 9]];
    foreach (array_values(MEMORY_HOOKS) as $index => $address) {
        $logs[] = [$address, 0x3b404 + 0x80 * $index, [1, 2, 1, 1, 1, 1, 0][$index]];
    }

    return [...$logs, [TAPE_SETUP, 0x3b804, 4, 3, 2], [TAPE_SWITCH, 0x3b884, 1],
        [TAPE_RELEASE, 0x3b904, 1], [TAPE_COPY_BITS, 0x3b984, 5, 2, 2, 4, 2]];
}

function frameChild(int $address, int $index): array
{
    $vertices = 0x33400 + 0x100 * $index;
    $writes = [
        [$address, 1, 3], [$address + 7, 1, 4], [$address + 0x36, 2, 1], [$address + 0x44, 4, $vertices],
        [$address + 0x4c, 4, 0x33800 + 0x100 * $index], [$address + 0x48, 4, 0x33c00 + 0x100 * $index],
        [$address + 0x32, 2, 1], [$address + 0x10, 4, 0x4000],
        [$address + 0x18, 4, CAMERA[0] + 500 * $index], [$address + 0x1c, 4, CAMERA[1]], [$address + 0x20, 4, CAMERA[2] + 3000],
    ];
    for ($vertex = 0; $vertex < 10; ++$vertex) {
        $base = $vertices + 12 * $vertex;
        array_push($writes, [$base, 4, 40 * $vertex - 100], [$base + 4, 4, 7 * $vertex], [$base + 8, 4, 900 + 33 * $vertex]);
    }

    return $writes;
}

function overlayFrameCase(
    string $name,
    int $step = 1,
    int $newFrame = 0,
    int $view = 0,
    int $depth = 8,
    int $panels = 1,
    int $hostCursor = 0,
    int $hostLine = 0,
    int $haze = 0,
    int $retire = 0,
    int $near = 0,
    array $far = [],
    array $pairs = [],
    bool $heap = false,
    bool $session = false,
    bool $keepPending = false,
    array $extra = [],
): array {
    $base = readoutCase($name, 'update_view_readouts_and_overlays', panels: $panels, hostLine: $hostLine)['writes'];
    $world = COCKPIT_WORLD;
    $zero = clearedFixtureBuffers([
        0x33000 => 0x1600, SPAN_A => SPAN_B + 0x1000 - SPAN_A, NEAR => FAR + 0x800 - NEAR,
        0x3a000 => 0x400, 0x3b800 => 0x400, 0x1bdbc => 0x400, 0x1c9dc => 0x100, 0x1d4a4 => 0x40,
        0x1b5a4 => 0x40, 0x265d0 => 0x80, FRAME_EDGES => 0x400, 0x1eaac => 0x200, 0x1daa4 => 0x100,
    ]);

    $writes = [[$world + 0x76, 2, $hostCursor], [$world + 0x9e, 2, $hostLine], [$world + 0xaa, 2, $haze],
        [$world + 0xac, 2, 0], [$world + 0x72, 4, HOST_WINDOW], [HOST_WINDOW + 6, 2, 1]];
    foreach (FRAME_HOOKS as $offset => $address) {
        $writes[] = [$world + $offset, 4, $address];
    }
    array_push($writes,
        [$world + 0x80, 4, $hostLine ? HOST_BW : FRAME_HOOKS[0x80]], [$world + 0x296, 4, HOST_COPY], [$world + 0x27e, 4, DEPTH_ONE],
        [$world + 0x282, 4, TAPE_SETUP], [$world + 0x286, 4, TAPE_SWITCH], [$world + 0x28a, 4, TAPE_RELEASE], [$world + 0x29a, 4, TAPE_COPY_BITS],
        [0x1da84, 4, 0x30e00], [0x1da80, 4, 0x30f00], [0x1d864, 4, MAP_A], [0x1d860, 4, MAP_B], [0x1da8a, 2, 5],
        [0x1d85c, 4, SLOT_MAP], [SLOT_MAP + 0x10, 2, 0x44], [SLOT_MAP + 0x1a0, 2, 0x88], [0x24cf0, 4, $retire],
        [0x1b826, 2, $depth], [0x1d858, 2, $view], [0x1b794, 4, SPAN_B], [0x1b798, 4, SPAN_A], [0x20ae6, 2, 6],
        [0x1b82a, 2, 0x40], [0x20af0, 4, 0x3f8000], [0x1b76c, 4, FRAME_EDGES], [0x20ab0, 4, 0],
        [0x1b834, 4, 0], [0x20aea, 2, 2], [0x1b73e, 2, 30], [0x20ae8, 2, 20],
        [0x1bdb4, 4, CHILDREN[0]], [0x1bdb0, 4, CHILDREN[1]], [0x1bdac, 4, CHILDREN[2]], [0x1bda4, 4, CHILDREN[0]],
        [0x1c1d4, 4, 0], [0x1c1d0, 4, 0], [0x1c1dc, 4, 0], [0x1c1d8, 4, 0], [0x1c1cc, 4, 0],
        [0x1c1e0, 4, $near], [0x1b734, 4, count($far)], [0x1b85c, 2, count($pairs)], [0x1b860, 4, PAIRS],
        [0x1d838, 4, CAMERA[0]], [0x1d834, 4, CAMERA[1]], [0x1d830, 4, CAMERA[2]], [0x1d70c, 4, 2048], [0x1d704, 2, 11],
        [0x1d810, 2, 0x100], [0x1d80e, 2, -0x200], [0x1d80c, 2, 0x300], [0x1d808, 4, 0x2400], [0x1d804, 4, 0x123],
        [0x1d800, 4, -0x456], [0x20b26, 2, 200], [0x20b28, 2, 256], [0x2666e, 4, 1], [0x2666a, 4, 0x26ac0],
        [$world + 0x1e0, 2, 20], [$world + 0x1e4, 2, 100], [$world + 0x1da, 2, 9], [$world + 0x1dc, 2, 3],
    );
    foreach (array_reverse(CAMERA) as $index => $value) {
        array_push($writes, [0x1d71c + 4 * $index, 4, $value], [0x1d710 + 4 * $index, 4, $value]);
    }
    foreach (CHILDREN as $index => $address) {
        array_push($writes, ...frameChild($address, $index));
    }
    for ($index = 0; $index < $near; ++$index) {
        $object = NEAR + 0x80 * $index;
        array_push($writes, [0x1d4a4 + 4 * $index, 4, $object], [$object, 1, 4], [$object + 0xc, 4, 0x7fffffff],
            [$object + 0x18, 4, CAMERA[0] + 100 * $index], [$object + 0x1c, 4, CAMERA[1]], [$object + 0x20, 4, CAMERA[2] - 50 * $index]);
    }
    foreach ($far as $index => $offset) {
        $object = FAR + 0x80 * $index;
        array_push($writes, [0x1b5a4 + 4 * $index, 4, $object], [$object, 1, 4], [$object + 4, 4, 0x40], [$object + 0xc, 4, 0x7fffffff],
            [$object + 0x18, 4, CAMERA[0] + $offset], [$object + 0x1c, 4, CAMERA[1] + 10 * $index], [$object + 0x20, 4, CAMERA[2]]);
    }
    foreach ($pairs as $index => [$carrier, $rider, $level]) {
        $carrierAddress = FAR + 0x80 * $carrier;
        $controller = 0x34580 + 0x40 * $index;
        array_push($writes, [PAIRS + 8 * $index, 4, $carrierAddress], [PAIRS + 8 * $index + 4, 4, FAR + 0x80 * $rider],
            [$carrierAddress + 8, 4, $controller], [$controller + 0x54, 2, $level], [$carrierAddress + 0x14, 4, 0x3000 + 0x100 * $index]);
    }
    if ($session) {
        array_push($zero, ...clearedFixtureBuffers([HANDLES => 0x100, 0x3b400 => 0x400, 0x1b744 => 0x5c]));
        foreach (MEMORY_HOOKS as $offset => $address) {
            $writes[] = [$world + $offset, 4, $address];
        }
        array_push($writes, [0x3b700, 4, 0x100000], [0x3b400, 4, HANDLES + 0xf0], [$world, 1, 1], [$world + 0xe, 2, 8],
            [$world + 0xc, 2, 0x140], [0x20c4c, 4, 0x77], [$world + 0xa2, 2, 1], [0x1b794, 4, SPAN_B], [0x1b798, 4, SPAN_A]);
        foreach ([0x1b744, 0x1b750, 0x1b754, 0x1b758, 0x1b760, 0x1b764, 0x1b768] as $index => $slot) {
            $handle = HANDLES + 0x10 * $index;
            array_push($writes, [$slot, 4, $handle], [$handle, 4, HANDLE_BUFFERS + 0x200 * $index]);
        }
    }
    if ($keepPending) {
        $writes[] = [$world + 0x26a, 4, CLEAR_PANELS];
    }

    $writes = [...$base, ...$zero, ...cockpitWrites([...$writes, ...$extra])];
    if ($heap) {
        $setup = new OverlayHeapSetup();
        $setup->apply([[OVERLAY_HEAP_BLOCK, 4, 0x800]]);
        $writes = [...$setup->writes(), ...$writes, [0x1b778, 4, 0x2a000], [0x1b77c, 4, 0x2a200], [0x1b780, 4, 0]];
    }

    return ['name' => $name, 'routine' => 0x6578, 'method' => 'overlay_frame_step', 'args' => [$step, $newFrame], 'writes' => $writes];
}

function frameHostPointers(int $high = 0): array
{
    $world = COCKPIT_WORLD;

    return [
        [$world + 0x192, 4, 0x34600], [$world + 0x1ac, 4, 0x34604], [$world + 0x1b4, 4, 0x34608], [$world + 0xd8, 4, 0x3460c],
        [0x34600, 4, $high | 0x2a000], [0x34604, 4, $high | 0x2a100], [0x34608, 4, $high | 0x2a200], [0x3460c, 4, $high | 0x50000],
        [0x20ad8, 4, 0], [0x20ad4, 4, 0], [$world + 0x18c, 2, 20],
    ];
}

function overlayFrameCases(): iterable
{
    $far = [3000, -9000, 500, 12000];
    // Depth 1 supplies horizon bounds to the host. A sloped horizon keeps both ends defined.
    $sloped = [[0x1bd94, 4, -30], [0x1bd98, 4, -20], [0x1bd9c, 4, 30], [0x1bda0, 4, 25], [COCKPIT_WORLD + 0x18c, 2, 20], [0x25f3a, 2, 20]];
    yield overlayFrameCase('depth 1, readouts off (step 0)', step: 0, depth: 1);
    yield overlayFrameCase('depth 1, new frame: maps swapped, tally counted, dots drawn', step: 0, newFrame: 1, depth: 1);
    yield overlayFrameCase('depth 1 with the host line routine: present_bw_frame', step: 0, newFrame: 1, depth: 1, hostLine: 1, heap: true);
    yield overlayFrameCase('depth 8: scan converted into the span filler', step: 0);
    yield overlayFrameCase('depth 4, half rows', step: 0, depth: 4, extra: [[0x1b834, 4, 1]]);
    yield overlayFrameCase('depth 8 through present_spans_to_window', step: 0, hostLine: 1, heap: true);
    yield overlayFrameCase('cursor hooks (host +0x76)', step: 0, hostCursor: 1);
    yield overlayFrameCase('view mode 2: six-angle camera', step: 0, view: 2);
    yield overlayFrameCase('haze: child 1 transformed, banded and shaded', step: 0, haze: 1);
    yield overlayFrameCase('twenty retirements reset the distance bases', step: 0, retire: 0x14);
    yield overlayFrameCase('near entities get their camera metric', step: 0, near: 3);
    yield overlayFrameCase('far objects sorted by fresh metric', step: 0, far: $far);
    yield overlayFrameCase('far objects sorted with carried pairs', step: 0, far: $far, pairs: [[0, 1, 2500], [2, 3, 9000], [1, 2, 100]]);
    yield overlayFrameCase('readouts only (panels not drawn)', panels: 0);
    yield overlayFrameCase('readouts only with cursor hooks', panels: 0, hostCursor: 1);
    yield overlayFrameCase('panels drawn: readouts, gauges, radar buttons, bombs');
    yield overlayFrameCase('panels drawn with cursor hooks', hostCursor: 1);
    yield overlayFrameCase('panels drawn at depth 1 (sloped horizon)', depth: 1, extra: $sloped);
    yield overlayFrameCase('panels drawn at depth 1 with cursor hooks', depth: 1, hostCursor: 1, extra: $sloped);
    yield overlayFrameCase('new frame slot 1 with everything', newFrame: 1, hostCursor: 1, near: 2, far: array_slice($far, 0, 3));
    yield overlayFrameCase('view 1 lays out the panels (geometry cached)', view: 1, panels: 0);
    yield overlayFrameCase('view 1 layout with cursor hooks', view: 1, panels: 0, hostCursor: 1);
    yield overlayFrameCase('view 1 layout at depth 1 (odd frame)', view: 1, depth: 1, panels: 0, extra: [...$sloped, [0x25f48, 2, 1]]);
    yield overlayFrameCase('view 1 layout, step 0: session buffers re-created', step: 0, view: 1, panels: 0, session: true);
    yield overlayFrameCase('view 1 layout, step 0 with cursor hooks', step: 0, view: 1, panels: 0, hostCursor: 1, session: true);
    yield overlayFrameCase('view 1 layout, step 0: host keeps the panels pending', step: 0, view: 1, panels: 0, session: true, keepPending: true);
    yield overlayFrameCase('view 1 layout, new frame: host pointers reloaded', newFrame: 1, view: 1, panels: 0, heap: true, extra: frameHostPointers());
    yield overlayFrameCase('view 1 layout, new frame, 24-bit pointers', newFrame: 1, view: 1, panels: 0, hostCursor: 1, heap: true, extra: frameHostPointers(0xab000000));
}

try {
    $output = overlayFixtureOutput($argv, 'frame_step');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(overlayFrameCases(), callLogs: frameCallLogs(), stackGuard: FRAME_STACK_GUARD);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
