<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/segment_fixtures.php';

const ID03_MEMORY = 0x60000;
const ID03_ID02 = 0x40000;
const ID03_ID01 = 0x46000;
const ID03_DATA = 0x10000;
const ID03_LOGS = 0x14000;
const ID03_LOG_STRIDE = 0x200;
const ID03_SIN = 0x3a000;
const ID03_COS = 0x3a100;
const ID03_BITS = 0x12000;
const ID03_BWPORT = 0x12800;
const ID03_PANEL = 0x11600;
const ID03_SCENERY_HANDLE = 0x12a00;
const ID03_SCENERY = 0x12a40;
const ID03_COLOUR_MAP = 0x13c00;
const ID03_COLOUR_TABLE = 0x13e00;
const ID03_DOWNSAMPLE_SOURCE = 0x13900;
const ID03_DOWNSAMPLE_BITS = 0x13a00;
const ID03_DOWNSAMPLE_OUT = 0x13980;
const ID03_EXTRAS = [[0x1000, 0x1000, 0x1000], [0x9000, 0x9000, 0x9000], [0x7000, 0x7000, 0x7000], [0x8100, 0x8000, 0x7f00]];

function id03MaskedWrites(array $writes): array
{
    return array_map(static fn (array $write): array => [$write[0], $write[1], $write[2] & ((1 << (8 * $write[1])) - 1)], $writes);
}

function id03StubLayers(): array
{
    return [
        'helpers' => [
            ['trap', 0xa888, [2], true, 0], ['trap', 0xa88a, [2], true, 0],
            ['jt', 0x232, [4], true, 4, [], [ID03_BITS, ID03_BWPORT]], ['jt', 0x23a, [4], true, 0],
            ['trap', 0xa86f, [4], true, 0], ['trap', 0xa875, [4], true, 0, [0 => 3]],
            ['trap', 0xa876, [2, 2], true, 0], ['trap', 0xa8df, [4, 4], true, 0, [0 => 2]], ['trap', 0xa87d, [4], true, 0],
            ['addr', ID03_SIN, [4], false, 0, [], [0x1000, 0xb50, 0, -0xb50, -0x1000, -0x800, 0x400]],
            ['addr', ID03_COS, [4], false, 0, [], [0, 0xb50, 0x1000, 0xb50, 0, 0x800, -0x400]],
            ['trap', 0xa893, [2, 2], true, 0, [-1 => 'digest']], ['trap', 0xa891, [2, 2], true, 0, [-1 => 'digest']],
            ['trap', 0xa892, [2, 2], true, 0, [-1 => 'digest']], ['trap', 0xa89d, [4], true, 0],
            ['trap', 0xaa00, [4], true, 0, [0 => ['out', [1, 0x11000000]]]], ['trap', 0xa873, [4], true, 0],
        ],
        'glyph' => [
            ['trap', 0xa89b, [2, 2], true, 0], ['trap', 0xa8a9, [2, 2, 4], true, 0, [2 => 2]],
            ['trap', 0xa8d8, [], true, 4], ['trap', 0xa8da, [], true, 0], ['trap', 0xa8db, [4], true, 0],
            ['trap', 0xa8b7, [4], true, 0, [0 => 2]], ['trap', 0xa8a8, [2, 2, 4], true, 0, [2 => 2]],
            ['trap', 0xa8ec, [4, 2, 4, 4, 4, 4], true, 0, [2 => 2, 3 => 2]],
            ['jt', 0x3ca, [2], false, 0, [], [12, 40, 7]], ['jt', 0x382, [2], false, 0, [], [30, 8, 99]],
            ['jt', 0x36a, [2], false, 0, [-1 => 'digest']],
        ],
        'panel' => [
            ['jt', 0x45a, [2, 2, 2], false, 0, [], [11, 22, 33, 44, 55, 66, 77]], ['jt', 0x3a2, [2], false, 0],
            ['jt', 0x3e2, [], false, 0, [], [0x11a00, 0x11a10, 0x11a20]],
            ['trap', 0xa8cb, [], true, 4, [], [0x11b00, 0x11b10, 0x11b20, 0x11b30]], ['trap', 0xa8cc, [], true, 0],
            ['trap', 0xa8ca, [4, 4], true, 0], ['trap', 0xa8cd, [4], true, 0], ['trap', 0xa8c7, [4], true, 0],
            ['trap', 0xa8a2, [4], true, 0, [0 => 2]], ['trap', 0xa8a1, [4], true, 0, [0 => 2]],
        ],
        'boxes' => [
            ['trap', 0xa99b, [1], true, 0], ['trap', 0xa9a0, [2, 4], true, 4, [], [0x11c00, 0, 0x11c40, 0x11c80]],
            ['trap', 0xa9ad, [4], true, 0], ['trap', 0xa9ab, [4, 2, 4, 4], true, 0],
            ['trap', 0xa9af, [], true, 2, [], [0]], ['trap', 0xa999, [2], true, 0], ['trap', 0xa9aa, [4], true, 0],
        ],
        'supersample' => [
            ['trap', 0xa879, [4], true, 0], ['trap', 0xa8d9, [4], true, 0], ['trap', 0xa878, [2, 2], true, 0],
            ['trap', 0xa87a, [4], true, 0], ['trap', 0xa8b8, [4], true, 0, [0 => 2]],
        ],
        'gauges' => [
            ['trap', 0xa887, [2], true, 0], ['trap', 0xa88b, [4], true, 0, [0 => ['out', (11 << 16) | 3]]],
            ['trap', 0xa88c, [4], true, 2], ['trap', 0xa884, [4], true, 0], ['trap', 0xa8a7, [2, 2, 2, 2, 4], true, 0],
            ['addr', 0x3a200, [4, 4, 4, 4, 4, 4], false, 0], ['trap', 0xa8e6, [4, 4, 4], true, 0],
            ['jt', 0x402, [2, 4, 4, 4], false, 0], ['jt', 0x392, [4], false, 0], ['jt', 0x272, [4], true, 0],
            ['jt', 0x27a, [4], true, 0], ['trap', 0xa8e8, [4, 4], true, 2, [], [0x100, 0x100, 0, 0x100, 0, 0x100, 0x100, 0x100, 0, 0x100, 0]],
            ['jt', 0x26a, [4, 4], true, 0],
        ],
        'remap' => [['jt', 0x482, [], false, 0]],
        'prepare' => [
            ['trap', 0xa862, [4], true, 0], ['trap', 0xa994, [], true, 2, [], [5]], ['trap', 0xa998, [2], true, 0],
            ['trap', 0xa8d6, [4, 4], true, 0], ['trap', 0xa8d3, [4], true, 0], ['trap', 0xa983, [4], true, 0],
            ['jt', 0x24a, [4], true, 4, [], [0x13a00]], ['jt', 0x252, [4], true, 4, [], [0x13b00, 0x13b00, 0x13e40]],
            ['jt', 0x49a, [], false, 0], ['jt', 0x3ba, [], false, 0], ['local', 0x59f4, [], false, 0],
        ],
    ];
}

function id03HelperWrites(): array
{
    $a5 = SEGMENT_A5;
    $writes = [
        [$a5 + 0x3a, 2, 0x4ef9], [$a5 + 0x3c, 4, ID03_ID01 + 0xbe], [$a5 + 0x2a, 2, 0x4ef9], [$a5 + 0x2c, 4, ID03_ID01 + 0x96],
        [$a5 + 0x4da, 2, 0x4ef9], [$a5 + 0x4dc, 4, ID03_ID02 + 0x1e], [$a5 + 0x4f2, 2, 0x4ef9], [$a5 + 0x4f4, 4, ID03_ID02 + 0x2b0],
        [$a5 - 0x149e, 4, 640], [$a5 - 0x137a, 2, 8], [$a5 - 0x160c, 4, 0x11000], [0x11036, 2, 3],
        [$a5 - 0x2118, 4, ID03_SIN], [$a5 - 0x211c, 4, ID03_COS], [$a5 - 0x14a6, 4, 0x11200],
        [$a5 - 0x14a2, 2, count(ID03_EXTRAS)], [0x11100, 4, 0x11140], [$a5 - 0x1354, 4, 0xabcd], [ID03_BWPORT + 0x18, 4, 0x11300],
    ];
    for ($index = 0; $index < 8; ++$index) {
        $writes[] = [$a5 - 0x1fb6 + 2 * $index, 2, 0x80 >> $index];
    }
    $palette = [[0, 0, 0], [0xffff, 0xffff, 0xffff], [0xffff, 0, 0], [0, 0xffff, 0], [0, 0, 0xffff],
        [0x8000, 0x8000, 0x8000], [0xffff, 0xffff, 0], [0x4000, 0x2000, 0x1000]];
    foreach ([$a5 - 0x350 => $palette, 0x11200 => ID03_EXTRAS] as $base => $colours) {
        foreach ($colours as $index => $rgb) {
            foreach ($rgb as $component => $value) {
                $writes[] = [$base + 6 * $index + 2 * $component, 2, $value];
            }
        }
    }

    return $writes;
}

function id03GlyphWrites(int $regionResult): array
{
    $a5 = SEGMENT_A5;
    $data = ID03_DATA;
    $writes = [
        [$a5 - 0x1496, 4, ID03_PANEL], [$regionResult, 4, 0x11700], [$a5 - 0x1fa6, 2, 0x1234],
        [$a5 - 0x1fa4, 4, 0x56789abc], [$data + 0x310, 4, 0], [$data + 0x314, 4, (60 << 16) | 60],
        [$data + 0x318, 4, 0x11800], [$data + 0x302, 4, ID03_BITS],
    ];
    $zero = [0, 0, 3, 0, 0, 6, 0xfd, 0, 0, 0xfa];
    $glyphs = [
        [ord('N'), 4, 0, 0, 0, 0xfa, 4, 6, 0, 0xfa], [ord('E'), 3, 3, 0, 0xfd, 0, 0, 6, 3, 0],
        [ord('S'), 3, 3, 0, 0xfd, 0, 0, 3, 3, 0, 0, 3, 0xfd, 0], [ord('W'), 5, 0, 0, 1, 6, 2, 0xfc, 2, 4, 1, 0xfa],
        [ord('-'), 2, 0, 3, 2, 0], [ord('0'), 3, ...$zero],
    ];
    $digits = [$zero];
    for ($digit = 1; $digit <= 9; ++$digit) {
        $digits[] = [$digit % 3, 0, 1, $digit % 5 + 1, 0xff, 1];
    }
    foreach ([[0x12c00, $a5 - 0x20b0, $glyphs], [0x12e00, $a5 - 0x1fde, $digits]] as [$base, $pointers, $letters]) {
        foreach ($letters as $index => $bytes) {
            $address = $base + 0x20 * $index;
            $writes[] = [$pointers + 4 * $index, 4, $address];
            array_push($writes, ...segmentByteWrites($address, pack('C*', ...$bytes).'c'));
        }
    }

    return $writes;
}

function id03BoxWrites(): array
{
    $a5 = SEGMENT_A5;
    $writes = [
        [$a5 - 0x1378, 2, 0x50], [$a5 - 0x1382, 4, 0x48000], [$a5 - 0x13ae, 2, 2],
        [$a5 - 0x13b2, 4, ID03_SCENERY_HANDLE], [ID03_SCENERY_HANDLE, 4, ID03_SCENERY], [$a5 - 0x1002, 2, 9],
    ];
    foreach ([0x12b0, 0x11f6, 0x11dc, 0x11d4] as $index => $offset) {
        $writes[] = [$a5 - $offset, 4, 0x11d00 + 0x10 * $index];
    }
    for ($index = 0; $index < 4; ++$index) {
        $writes[] = [$a5 - 0xe0a + 4 * $index, 4, 0x11e00 + 0x10 * $index];
    }

    return $writes;
}

function id03GaugeWrites(int $textWidthResult): array
{
    $a5 = SEGMENT_A5;
    $writes = [[$textWidthResult, 4, 57]];
    foreach ([0xe12, 0xe0e, 0xe1a, 0xe16, 0xe36, 0xe32, 0xe2e, 0xe2a, 0xe42, 0xe3e, 0xe3a, 0xe26] as $index => $offset) {
        $writes[] = [$a5 - $offset, 4, ($index < 8 ? 0x11f00 : 0x11d40) + 0x20 * $index];
    }
    array_push($writes, [$a5 - 0x1ee6, 2, 0x4e00], [$a5 - 0x1ee4, 2, 0x4500], [$a5 - 0x1ee2, 2, 0x5300], [$a5 - 0x1ee0, 2, 0x5700],
        [0x11d10, 4, 0x13400], [0x11d30, 4, 0x13480], [0x11d20, 4, 0x134c0], [$a5 - 0x105e, 4, 0x3a200],
        [$a5 - 0xe22, 4, 0x11ec0], [$a5 - 0xe1e, 4, 0x11ee0], [$a5 - 0x2114, 2, 300], [$a5 - 0x149e, 4, 160]);
    foreach ([0x62, -20, -10, 20, -10, 20, 15, 0x62, 0, 15, 0, 30, -5, 35, 0x63] as $index => $value) {
        $writes[] = [$a5 - 0x1f80 + 2 * $index, 2, $value];
    }
    foreach ([0xf6, 0, 0x0a, 0, 0, 0xfc] as $index => $value) {
        $writes[] = [$a5 - 0x1fa0 + $index, 1, $value];
    }
    for ($index = 0; $index < 20; ++$index) {
        $writes[] = [$a5 - 0x1f9a + $index, 1, (7 * $index + 3) % 40 - 20];
    }

    return $writes;
}

function id03RemapWrites(): array
{
    $a5 = SEGMENT_A5;
    $record = ID03_SCENERY + 0x160 * 2;
    $writes = [
        [$a5 - 0x13ae, 2, 2], [$a5 - 0x13b2, 4, ID03_SCENERY_HANDLE], [ID03_SCENERY_HANDLE, 4, ID03_SCENERY],
        [$record, 2, 4], [$record + 2, 2, 0x50], [$record + 4, 2, 0x60], [$record + 6, 2, 0x200],
        [$record + 8, 2, 0x10], [$record + 0xa, 2, 0x8006], [$a5 - 0x137a, 2, 4], [$a5 - 0x137e, 2, 0x50],
        [$a5 - 0x137c, 2, 0x60], [$a5 - 0x1372, 2, 0x200], [$a5 - 0x1370, 2, 0x10], [$a5 - 0x1496, 4, ID03_PANEL],
        [ID03_PANEL + 0x10, 4, (2 << 16) | 4], [ID03_PANEL + 0x14, 4, (5 << 16) | 14], [$a5 - 0x12b0, 4, 0x13a00], [0x13a00, 4, 0x13a40],
        [$a5 - 0x11dc, 4, 0x13b00], [0x13b00, 4, 0x13b40], [$a5 - 0x11de, 2, 0x8004],
        [$a5 - 0x11e2, 2, 2], [$a5 - 0x11e4, 2, 6], [$a5 - 0x1354, 4, ID03_COLOUR_TABLE],
    ];
    foreach ([[0x13a40, 0x30, 37, 5], [0x13b40, 0x10, 53, 9]] as [$base, $length, $step, $start]) {
        for ($index = 0; $index < $length; ++$index) {
            $writes[] = [$base + $index, 1, ($index * $step + $start) & 0xff];
        }
    }
    for ($index = 0; $index < 0x100; ++$index) {
        $writes[] = [ID03_COLOUR_MAP + 2 * $index, 2, ($index * 7) % 300 - 20];
    }
    for ($index = 0; $index < 0x100; ++$index) {
        $writes[] = [ID03_COLOUR_TABLE + 2 * $index, 2, ($index * 11 + 3) & 0xfff];
    }

    return $writes;
}

function id03PrepareWrites(int $planeResult): array
{
    $a5 = SEGMENT_A5;
    $record = ID03_SCENERY + 0x160 * 2;
    return [
        [$a5 - 0x1372, 2, 0x30], [$a5 - 0x1370, 2, 0x10], [$a5 - 0x137e, 2, 0x50], [$a5 - 0x137c, 2, 0x60], [$a5 - 0x1002, 2, 9],
        [$a5 - 0x1066, 4, ID03_SIN], [$a5 - 0x1062, 4, ID03_COS], [$a5 - 0x1496, 4, 0x13d00], [$a5 - 0x11cc, 4, 0x13d80],
        [$a5 - 0x13b6, 4, 0x13dc0], [$a5 - 0xdfa, 4, 0x11e00], [0x13e40, 4, 0x13e60], [$planeResult, 4, 0x13e80],
        [$record, 2, 4], [$record + 6, 2, 0x30], [$record + 8, 2, 0x10], [$record + 0xa, 2, 0x8018], [$record + 0xe, 4, 7],
        [ID03_SCENERY + 0xe, 4, 3], [ID03_SCENERY + 0x160 + 0xe, 4, 9], [ID03_SCENERY + 0x160 * 3 + 0xe, 4, 2],
    ];
}

function id03FixtureSetup(string $suite): array
{
    $writes = clearedFixtureBuffers([ID03_DATA => 0x3000]);
    $logs = [];
    foreach (id03StubLayers() as $layer => $stubs) {
        $oldSize = ID03_LOG_STRIDE * count($logs);
        foreach ($stubs as $stub) {
            [$kind, $key, $args, $pascal, $result] = $stub;
            $base = ID03_LOGS + ID03_LOG_STRIDE * count($logs) + 4;
            $logs[] = [$kind, $key, $base, $args, $pascal, $result, $stub[5] ?? [], ...array_slice($stub, 6)];
            $resultAddresses[$kind][$key] = $base - 4;
        }
        // Keep the ordering of writes in the historical fixtures as the log area grows.
        $writes = array_values(array_filter($writes, static fn (array $write): bool => $write[0] < ID03_LOGS || $write[0] >= ID03_LOGS + $oldSize));
        array_push($writes, ...clearedFixtureBuffers([ID03_LOGS => ID03_LOG_STRIDE * count($logs)]));
        $extra = match ($layer) {
            'helpers' => [...clearedFixtureBuffers([SEGMENT_A5 - 0x2200 => 0x2200]), ...id03HelperWrites()],
            'glyph' => id03GlyphWrites($resultAddresses['trap'][0xa8d8]),
            'boxes' => id03BoxWrites(),
            'gauges' => id03GaugeWrites($resultAddresses['trap'][0xa88c]),
            'remap' => [...clearedFixtureBuffers([0x13a00 => 0x600]), ...id03RemapWrites()],
            'prepare' => id03PrepareWrites($resultAddresses['jt'][0x49a]),
            default => [],
        };
        array_push($writes, ...id03MaskedWrites($extra));
        if ($layer === $suite || ($layer === 'gauges' && $suite === 'downsample')) {
            break;
        }
    }
    if ($suite === 'downsample') {
        $writes = [...$writes, ...clearedFixtureBuffers([ID03_DOWNSAMPLE_SOURCE => 0x300]),
            [ID03_DOWNSAMPLE_SOURCE + 2, 4, ID03_DOWNSAMPLE_BITS], [ID03_DOWNSAMPLE_SOURCE + 6, 2, 0x10]];
    }
    if ($suite === 'prepare') {
        foreach ($logs as &$entry) {
            $entry[6][-1] = 'digest';
        }
        unset($entry);
    }

    return [$writes, $logs];
}
