<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_fixture_layout.php';

const DRAW_SERVICE = 0x58000;
const DRAW_PORT = 0x15000;
const DRAW_PIXMAP_HANDLE = 0x15080;
const DRAW_PIXMAP = 0x15090;
const DRAW_IMAGE_HANDLE = 0x15100;
const DRAW_IMAGE_DATA = 0x15200;
const DRAW_ROW_HANDLE = 0x15300;
const DRAW_ROWS = 0x15400;
const DRAW_MAPS = 0x15800;
const DRAW_LOGS = 0x40000;
const DRAW_LOG_STRIDE = 0x1000;

function id02DrawStubs(): array
{
    return [
        ['jt', 0x1ca, [2, 2, 2], false, 0], ['jt', 0x272, [4], true, 0], ['jt', 0x27a, [4], true, 0],
        ['jt', 0x2d2, [4], true, 2], ['jt', 0x182, [4, 4], false, 0, [1 => 0]], ['addr', DRAW_SERVICE, [], false, 0],
        ['trap', 0xa8cb, [], true, 4], ['trap', 0xa8cc, [], true, 0], ['trap', 0xa893, [2, 2], true, 0],
        ['trap', 0xa891, [2, 2], true, 0], ['trap', 0xa892, [2, 2], true, 0], ['trap', 0xa8ca, [4, 4], true, 0],
        ['trap', 0xa8c7, [4], true, 0], ['trap', 0xa8c6, [4], true, 0], ['trap', 0xa8cd, [4], true, 0],
        ['trap', 0xa8ce, [2, 2, 4], true, 0], ['trap', 0xaa14, [4], true, 0, [0 => 2]], ['trap', 0xa89b, [2, 2], true, 0],
        ['trap', 0xa862, [4], true, 0], ['trap', 0xa863, [4], true, 0], ['trap', 0xa89d, [4], true, 0],
        ['trap', 0xa8d8, [], true, 4, [], [0x16100, 0x16200]], ['trap', 0xa8d9, [4], true, 0], ['trap', 0xa8da, [], true, 0],
        ['trap', 0xa8db, [4], true, 0], ['trap', 0xa879, [4], true, 0], ['trap', 0xa87a, [4], true, 0],
        ['trap', 0xa8ec, [4, 2, 4, 4, 4, 4], true, 0], ['trap', 0xa924, [], true, 4], ['trap', 0xaa32, [], true, 4],
        ['trap', 0xaa31, [4], true, 0], ['trap', 0xaa97, [2], true, 0],
    ];
}

function id02DrawWrites(array $logs, array $result): array
{
    $a5 = SEGMENT_A5;
    $writes = [
        [$result['jt'][0x1ca], 4, 0x5a5a1234], [$result['trap'][0xa8cb], 4, 0x16000],
        [$result['jt'][0x2d2], 4, 0], [$result['trap'][0xaa32], 4, 0x16300],
        [$a5 - 0x119c, 2, 300], [$a5 - 0x119a, 2, 20], [$a5 - 0x1198, 2, 360], [$a5 - 0x1196, 2, 200],
        [$a5 - 0x1192, 2, 400], [$a5 - 0x118c, 2, 7], [$a5 - 0x118a, 2, 9], [$a5 - 0x14e2, 4, 0x77],
        [ID02_PORT + 0x34, 2, 3], [ID02_PORT + 0x36, 2, 5], [$a5 - 0x1372, 2, 640], [$a5 - 0x1370, 2, 480],
        [$a5 - 0x149e, 4, 0x1400], [$a5 - 0x137a, 2, 8], [$a5 - 0x1496, 4, DRAW_PORT],
        [DRAW_PORT + 2, 4, DRAW_PIXMAP_HANDLE], [DRAW_PIXMAP_HANDLE, 4, DRAW_PIXMAP],
        [DRAW_PORT + 0x10, 4, 0x00100020], [DRAW_PORT + 0x14, 4, 0x01000180],
        [$a5 - 0x12b0, 4, DRAW_IMAGE_HANDLE], [DRAW_IMAGE_HANDLE, 4, DRAW_IMAGE_DATA],
        [$a5 - 0x13b2, 4, DRAW_ROW_HANDLE], [DRAW_ROW_HANDLE, 4, DRAW_ROWS], [$a5 - 0x13ae, 2, 2],
        [DRAW_ROWS + 2 * 0x160 + 0xa, 2, 0x8280], [$a5 - 0x2cc, 2, 8], [ID02_PORT + 0x52, 2, 0x41],
        [$a5 - 0x1006, 4, 1], [$a5 - 0x1096, 4, DRAW_SERVICE], [$a5 - 0x1354, 4, 0x16400],
    ];
    for ($index = 1; $index <= 3; ++$index) {
        $base = $a5 - 0x136e + 0x16 * $index;
        $writes[] = [$base, 4, 0];
        $writes[] = [$base + 4, 4, DRAW_MAPS + 0x200 * ($index - 1)];
    }
    foreach ([[10, 20], [300, -40], [-50, 70], [0x12345, 0x7fff]] as $index => [$x, $y]) {
        $writes[] = [ID02_DATA + 8 * $index, 4, $x];
        $writes[] = [ID02_DATA + 8 * $index + 4, 4, $y];
    }

    return [...id02BaseWrites(), ...clearedFixtureBuffers([DRAW_LOGS => DRAW_LOG_STRIDE * count($logs), 0x15000 => 0x1000]),
        ...id02MaskedWrites($writes)];
}

function id02DrawCases(int $handleStateResult): iterable
{
    $a5 = SEGMENT_A5;
    foreach ([1, 8] as $depth) {
        foreach ([[4, 0x11223344], [1, 0xff80ff00], [0, 0x01020300], [-2, 0x80000000]] as [$count, $rgb]) {
            yield id02Case("polygon of $count depth $depth", 'paint_polygon_rgb_a5safe', 0xfd2,
                [[4, ID02_DATA], [4, $count], [4, $rgb]], [ID02_DATA, $count, $rgb], [[$a5 - 0x137a, 2, $depth]]);
        }
    }
    foreach ([1, 0] as $paint) {
        yield id02Case("notched frame pair paint $paint", 'draw_notched_frame_pair_a5safe', 0x11ec,
            [[4, $paint], [4, 0x10003], [4, 0xffff0005]], [$paint, 0x10003, 0xffff0005]);
    }
    yield id02Case('image blit, handle unlocked', 'blit_image_clipped_to_region', 0x1876, [], []);
    yield id02Case('image blit, handle already locked', 'blit_image_clipped_to_region', 0x1876, [], [], [[$handleStateResult, 4, 0x8000]]);
    yield id02Case('image blit at depth 1', 'blit_image_clipped_to_region', 0x1876, [], [], [[$a5 - 0x137a, 2, 1]]);
    yield id02Case('image blit a5safe', 'blit_image_clipped_to_region_a5safe', 0x195c, [], []);
    $devices = [[$a5 - 0x136e + 0x16, 4, 0x16500], [$a5 - 0x136e + 0x16 * 3, 4, 0x16600]];
    $firstMap = $thirdMap = $palette4 = [];
    for ($index = 0; $index < 0xd9; ++$index) {
        $firstMap[] = [DRAW_MAPS + 2 * $index, 2, 0x41];
        $thirdMap[] = [DRAW_MAPS + 0x400 + 2 * $index, 2, 0x41];
    }
    for ($index = 0; $index < 5; ++$index) {
        $palette4[] = [DRAW_MAPS + 2 * $index, 2, 3];
    }
    foreach ([
        'both maps changed' => [], 'unchanged' => [...$firstMap, ...$thirdMap], 'changed, no service' => [[$a5 - 0x1006, 4, 0]],
        'only device 3 changed' => $firstMap, 'palette depth 4' => [[$a5 - 0x2cc, 2, 4], [ID02_PORT + 0x52, 2, 3], ...$palette4],
    ] as $label => $writes) {
        yield id02Case("colour state: $label", 'check_device_color_state_changed', 0x4c18, [], [], [...$devices, ...$writes]);
    }
    yield id02Case('colour state at depth 1', 'check_device_color_state_changed', 0x4c18, [], [], [...$devices, [$a5 - 0x137a, 2, 1]]);
}

try {
    $logs = id02CallLogs(id02DrawStubs(), DRAW_LOGS, DRAW_LOG_STRIDE);
    $result = id02LogResults($logs);
    recordSegmentFixture($argv, 'ID02', 'id02_draw', id02DrawWrites($logs, $result), $logs,
        id02DrawCases($result['jt'][0x2d2]), memorySize: 0x60000);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
