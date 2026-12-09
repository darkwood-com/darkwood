<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_fixture_layout.php';

const PALETTE_SOUND = 0x15000;
const PALETTE_MAP = 0x15400;
const PALETTE_NEW_MAP = 0x15800;
const PALETTE_DEVICES = [0x15c00, 0x15d00, 0x15e00];
const PALETTE_LOGS = 0x40000;
const PALETTE_LOG_STRIDE = 0x1000;

function id02PaletteStubs(): array
{
    return [
        ['jt', 0x272, [4], true, 0], ['jt', 0x27a, [4], true, 0], ['jt', 0x282, [4], true, 0], ['jt', 0x28a, [4], true, 0],
        ['jt', 0x212, [], true, 4], ['jt', 0x21a, [4], true, 4, [0 => 0]], ['jt', 0x232, [4], true, 4],
        ['jt', 0x2da, [], true, 2], ['jt', 0x23a, [4], true, 0],
        ['trap', 0xa9a1, [4, 4], true, 4], ['trap', 0xa9a3, [4], true, 0], ['trap', 0xa9a6, [4], true, 2],
        ['trap', 0xa9a7, [2, 4], true, 0], ['trap', 0xa9aa, [4], true, 0], ['trap', 0xaa9e, [2, 2, 2, 4], true, 0],
        ['trap', 0xaa9c, [4, 2, 4], true, 0], ['trap', 0xa924, [], true, 4], ['trap', 0xaa32, [], true, 4],
        ['trap', 0xaa31, [4], true, 0], ['trap', 0xaa97, [2], true, 0], ['trap', 0xaa29, [], true, 4],
        ['trap', 0xaa2a, [], true, 4], ['trap', 0xaa2b, [4], true, 4, [], [PALETTE_DEVICES[1], PALETTE_DEVICES[2], 0]], ['trap', 0xa87d, [4], true, 0],
    ];
}

function id02PaletteBaseWrites(array $logs, array $result): array
{
    $a5 = SEGMENT_A5;
    $writes = [
        [$result['trap'][0xa9a1], 4, PALETTE_SOUND], [$result['jt'][0x212], 4, 0x100000], [$result['jt'][0x21a], 4, 0x200000],
        [$result['trap'][0xa9a6], 4, 4], [$result['trap'][0xaa32], 4, 0x15f00], [$result['jt'][0x232], 4, PALETTE_NEW_MAP],
        [$result['trap'][0xaa29], 4, PALETTE_DEVICES[0] + 0x80], [$result['trap'][0xaa2a], 4, PALETTE_DEVICES[1] + 0x80],
        [$a5 - 0x14ae, 4, 0x15a00], [$a5 - 0x14aa, 4, 0x15b00], [$a5 - 0x2cc, 2, 8], [$a5 - 0x137a, 2, 8],
        [ID02_PORT + 0x52, 2, 0x41], [$a5 - 0x14ca, 4, 0x15f80], [$a5 - 0x103a, 4, 0],
    ];
    for ($index = 1; $index <= 3; ++$index) {
        $base = $a5 - 0x136e + 0x16 * $index;
        $writes[] = [$base, 4, 0];
        $writes[] = [$base + 4, 4, PALETTE_MAP + 0x200 * ($index - 1)];
    }

    return [...id02BaseWrites(), ...clearedFixtureBuffers([PALETTE_LOGS => PALETTE_LOG_STRIDE * count($logs), 0x15000 => 0x1000]), ...$writes];
}

function id02PaletteDevice(int $index, int $top, int $left, int $bottom, int $right, int $depth = 8, int $flags = 1, int $kind = 2): array
{
    return id02DeviceWrites(PALETTE_DEVICES[$index], $index, $top, $left, $bottom, $right, $depth, $flags, $kind);
}

function id02PaletteCases(array $result): iterable
{
    $a5 = SEGMENT_A5;
    $data = ID02_DATA;
    foreach ([
        'plenty of memory' => [], 'low memory: released' => [[$result['jt'][0x212], 4, 0x1000], [$result['jt'][0x21a], 4, 0x2fff]],
        'FreeMem low, MaxMem enough' => [[$result['jt'][0x212], 4, 0x1000]],
        'already purgeable on disk' => [[$result['trap'][0xa9a6], 4, 0x24]], 'missing' => [[$result['trap'][0xa9a1], 4, 0]],
    ] as $label => $writes) {
        yield id02Case("load sound: $label", 'load_named_sound_into_slot', 0x1edc, [[4, $data], [2, 5]], [$data, 5], $writes,
            ['d0' => 0xffffffff]);
    }
    foreach ([4, 8, 1] as $depth) {
        yield id02Case("palette entries depth $depth", 'configure_palette_entries', 0x4738, [[2, $depth]], [$depth]);
    }
    $resultWord = ['d0' => 0xffff, 'd0_mask' => 0xffff];
    foreach ([[8, 0x41], [4, 0x07]] as [$depth, $colour]) {
        yield id02Case("index map device 2, palette depth $depth", 'build_palette_index_map', 0x48ae,
            [[2, 2], [4, $data], [4, PALETTE_MAP], [4, $data + 0x100]], [2, $data, PALETTE_MAP, $data + 0x100],
            [[$a5 - 0x136e + 0x16 * 2, 4, 0x15f10], [$a5 - 0x2cc, 2, $depth], [ID02_PORT + 0x52, 2, $colour]], $resultWord);
    }
    yield id02Case('index map without a device', 'build_palette_index_map', 0x48ae,
        [[2, 1], [4, $data], [4, PALETTE_MAP], [4, $data + 0x100]], [1, $data, PALETTE_MAP, $data + 0x100], fields: $resultWord);
    $devices = [[$a5 - 0x136e + 0x16, 4, 0x15f10], [$a5 - 0x136e + 0x16 * 3, 4, 0x15f20]];
    foreach ([
        'at depth 8 (port closed)' => [[$a5 - 0x103a, 4, 0x15f40]],
        'at palette depth 4' => [[$a5 - 0x2cc, 2, 4], [ID02_PORT + 0x52, 2, 3]],
        'at depth 1' => [[$a5 - 0x137a, 2, 1]], 'without a palette' => [[$a5 - 0x2cc, 2, 0]],
    ] as $label => $writes) {
        yield id02Case("rebuild maps $label", 'rebuild_all_palette_index_maps', 0x46b4, [], [], [...$devices, ...$writes]);
    }
    $layout = [...id02PaletteDevice(0, 0, -640, 480, 0), ...id02PaletteDevice(1, 0, 0, 480, 640), ...id02PaletteDevice(2, 0, 640, 480, 1280)];
    foreach ([
        'main between two neighbours' => $layout, 'main record has its map' => [...$layout, [$a5 - 0x1358 + 4, 4, 0x15f60]],
        'GetMMUMode 32-bit' => [...$layout, [$result['jt'][0x2da], 4, 0x100]],
        'mismatched devices' => [
            ...id02PaletteDevice(0, 20, -640, 480, 0, flags: 0), ...id02PaletteDevice(1, 0, 0, 480, 640, kind: 0),
            ...id02PaletteDevice(2, 0, 640, 480, 1280, depth: 4),
        ],
    ] as $label => $writes) {
        yield id02Case("scan: $label", 'scan_display_devices', 0x2192, [], [], $writes);
    }
}

try {
    $logs = id02CallLogs(id02PaletteStubs(), PALETTE_LOGS, PALETTE_LOG_STRIDE);
    $result = id02LogResults($logs);
    recordSegmentFixture($argv, 'ID02', 'id02_palette', id02PaletteBaseWrites($logs, $result), $logs, id02PaletteCases($result), memorySize: 0x60000);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
