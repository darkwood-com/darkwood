<?php

declare(strict_types=1);

namespace Hellcats\Leyte\Fixtures\Id03;

use Throwable;

use function Hellcats\Leyte\Fixtures\a5World;
use function Hellcats\Leyte\Fixtures\outputCases;
use function Hellcats\Leyte\Fixtures\recordCases;

use const Hellcats\Original\SEGMENT_A5 as A5;

require_once __DIR__.'/reconstructed_fixtures.php';

const CACHE_H = 0x1c000;
const CACHE = 0x1c010;
const PORT = 0x1c800;
const PIXMAP_H = 0x1c810;
const PIXMAP = 0x1c820;
const BITMAP_H = 0x1c900;
const NEW_PORT = 0x1ca00;
const CACHE_ENTRY_SIZE = 0x194;
const POLYGON_H = 0x1f000;
const POLYGON = 0x1f010;

const ROUTINES = [
    'prepare_instrument_panel' => 0x5EB4,
    'release_panel_bitmaps' => 0x5BE4,
    'store_panel_bitmaps_as_resources' => 0x5CA6,
    'remap_panel_colours_identity' => 0x741E,
    'remap_cached_panel_colours' => 0x6E5E,
    'draw_panel_section_with_numbered_boxes' => 0x4304,
    'draw_split_display_box' => 0x4B32,
    'draw_percent_scale_gauge' => 0x4790,
    'draw_six_cell_display_box' => 0x4C42,
];

const STUBS = [
    ['jt', 0x372, [2], false, 2], ['jt', 0x262, [4], true, 4], ['jt', 0x28A, [4], true, 0], ['jt', 0x292, [4], true, 0],
    ['trap', 0xA9A0, [2, 4], true, 4], ['trap', 0xA9AB, [4, 2, 4, 4], true, 0], ['trap', 0xA8D9, [4], true, 0],
    ['trap', 0xA862, [4], true, 0], ['trap', 0xA8A2, [4], true, 0], ['trap', 0xA873, [4], true, 0],
    ['trap', 0xA9AA, [4], true, 0], ['trap', 0xA999, [2], true, 0],
    ['local', 0x5A50, [], false, 0], ['local', 0x5EA6, [4], false, 0], ['local', 0x5E26, [4, 2, 4, 4, 4], false, 4],
    ['local', 0x3832, [4, 2, 2, 2], false, 4], ['local', 0x5BE4, [], false, 0], ['local', 0x741E, [], false, 0],
    ['trap', 0xA9A3, [4], true, 0], ['jt', 0x26A, [4], true, 0], ['trap', 0xA99B, [1], true, 0],
    ['trap', 0xA9AD, [4], true, 0], ['trap', 0xA9AF, [], true, 2], ['local', 0x6E5E, [4, 4], false, 0],
    ['jt', 0x4B2, [2, 2, 2], false, 2], ['jt', 0x49A, [], false, 0],
    ['jt', 0x3B2, [2], false, 0], ['jt', 0x3A2, [2], false, 2],
    ['trap', 0xA8A9, [2, 2, 4], true, 0], ['trap', 0xA891, [2, 2], true, 0, [-1 => 'digest']], ['trap', 0xA893, [2, 2], true, 0, [-1 => 'digest']],
    ['trap', 0xA89B, [2, 2], true, 0], ['trap', 0xA8A7, [2, 2, 2, 2, 4], true, 0], ['trap', 0xA8A1, [4], true, 0],
    ['jt', 0x402, [2], false, 0], ['trap', 0xA8CB, [], true, 4], ['trap', 0xA8CC, [], true, 0],
    ['trap', 0xA8CD, [4], true, 0], ['trap', 0xA8C6, [4], true, 0], ['trap', 0xA8C7, [4], true, 0],
    ['trap', 0xA8C8, [4], true, 0], ['trap', 0xA8C9, [4], true, 0], ['trap', 0xA8CA, [4, 4], true, 0],
    ['jt', 0x42A, [], false, 4],
    ['jt', 0x242, [4], true, 4], ['jt', 0x24A, [4], true, 0], ['trap', 0xA86F, [4], true, 0],
    ['trap', 0xA875, [4], true, 0], ['trap', 0xA876, [2, 2], true, 0], ['trap', 0xA8DF, [4, 4], true, 0],
    ['trap', 0xA87D, [4], true, 0], ['trap', 0xA89D, [4], true, 0], ['trap', 0xA892, [2, 2], true, 0, [-1 => 'digest']],
    ['trap', 0xA878, [2, 2], true, 0],
    ['jt', 0x4F2, [], false, 4], ['jt', 0x25A, [4], true, 4], ['jt', 0x282, [4, 4], true, 0], ['jt', 0x36A, [], false, 0],
    ['trap', 0xA8D8, [], true, 4], ['trap', 0xA8DA, [], true, 0], ['trap', 0xA8DB, [4], true, 0],
    ['trap', 0xA8E6, [4, 4, 4], true, 0], ['trap', 0xA8D6, [4, 4], true, 0], ['trap', 0xA8D3, [4], true, 0],
    ['trap', 0xA983, [4], true, 0],
    // Further QuickDraw calls the new panel's instruments make (signatures from quickdraw_traps.gd).
    ['trap', 0xA879, [4], true, 0, [-1 => 'digest']], ['trap', 0xA87A, [4], true, 0, [-1 => 'digest']],
    ['trap', 0xA884, [4], true, 0, [-1 => 'digest']], ['trap', 0xA887, [2], true, 0, [-1 => 'digest']],
    ['trap', 0xA888, [2], true, 0, [-1 => 'digest']], ['trap', 0xA88A, [2], true, 0, [-1 => 'digest']],
    ['trap', 0xA88B, [4], true, 0, [0 => ['out', [0x000A0003, 0x000C0001]]]], ['trap', 0xA88C, [4], true, 2, [-1 => 'digest']],
    ['trap', 0xA8A8, [2, 2, 4], true, 0, [-1 => 'digest']], ['trap', 0xA8E8, [4, 4], true, 2, [-1 => 'digest']],
    ['trap', 0xA8EC, [4, 2, 4, 4, 4, 4], true, 0, [-1 => 'digest']], ['trap', 0xAA00, [4], true, 0, [-1 => 'digest']],
    ['jt', 0x34A, [2, 4, 4, 4], false, 4], ['jt', 0x44A, [4], false, 0],
    // The overlay's point rotation (A5 - 0x10a0; C: 0, 0, angle, count, src, dst): the turn indicator's shapes.
    ['addr', 0x3200, [4, 4, 4, 4, 4, 4], false, 0, [-1 => 'digest']],
    // The overlay's cosine / sine the set-up copies (A5 - 0x10a8 / - 0x10a4 into - 0x21a2 / - 0x219e):
    // C (angle long), a fixed 14-bit result.
    ['trap', 0xA8B8, [4], true, 0, [-1 => 'digest']], ['trap', 0xA8B7, [4], true, 0, [-1 => 'digest']],
    ['addr', 0x3000, [4], false, 4, [-1 => 'digest']], ['addr', 0x3100, [4], false, 4, [-1 => 'digest']],
];

/** Build the display configuration shared by the live state and cache entries. */
function displayConfiguration(int $depth): array
{
    return [0 => $depth, 2 => 0x10, 4 => 0x20, 6 => 0x200, 8 => 0x150];
}

function panelCases(): iterable
{
    foreach ([
        ['the current entry, depth 8', 2, 2, 8, true, false],
        ['a stored entry loaded, depth 4', 1, 3, 4, true, false],
        ['the current entry after a near miss, depth 1', 3, 3, 1, true, true],
        ['the cache made, its entry stored', 0, 1, 8, false, false],
    ] as [$name, $match, $current, $depth, $cached, $nearMiss]) {
        $writes = [
            [A5 - 0x13f8, 2, $depth], [A5 - 0x13fc, 2, 0x10], [A5 - 0x13fa, 2, 0x20], [A5 - 0x13f0, 2, 0x200],
            [A5 - 0x13ee, 2, 0x150], [A5 - 0x10a8, 4, 0x3000], [A5 - 0x10a4, 4, 0x3100], [A5 - 0xe38, 4, 0x1cf00],
            [A5 - 0x1246, 4, 0x1cb00], [A5 - 0x1434, 4, 0x1cc00], [A5 - 0x1514, 4, PORT], [A5 - 0x142c, 2, $current],
            [PORT + 2, 4, PIXMAP_H], [NEW_PORT + 2, 4, PIXMAP_H], [PIXMAP_H, 4, PIXMAP], [A5 - 0x132a, 4, BITMAP_H],
            [BITMAP_H, 4, 0x50000], [A5 - 0x1268, 2, 4], [A5 - 0x1266, 2, 6], [A5 - 0x1264, 2, 0x40], [A5 - 0x1262, 2, 0x30],
            [A5 - 0x125e, 2, 0x60], [A5 - 0x125c, 2, 0x20], [A5 - 0x1258, 2, 8], [A5 - 0x168a, 4, 0x1cd00], [CACHE_H, 4, CACHE],
        ];
        for ($index = 0; $index < 4; ++$index) {
            $entry = CACHE + CACHE_ENTRY_SIZE * $index;
            for ($offset = 0; $offset < CACHE_ENTRY_SIZE; ++$offset) {
                $writes[] = [$entry + $offset, 1, ($index * 31 + $offset * 7) & 0xff];
            }
            if ($index === $match || ($nearMiss && $index === $match - 1)) {
                foreach (displayConfiguration($depth) as $offset => $value) {
                    $writes[] = [$entry + $offset, 2, $index === $match ? $value : $value ^ 1];
                }
            }
            $writes[] = [$entry + 0xc, 2, (int) ($index === $match)];
            $writes[] = [$entry + 0xe, 4, 0x10 + $index];
        }
        yield ["panel: $name", 'prepare_instrument_panel', [], [], $writes, [
            'trap' => [0xa9a0 => [$cached ? CACHE_H : 0, 0x1d100, 0x1d200, 0x1d300, 0x1d400]],
            'local' => [0x5e26 => [NEW_PORT, 0x1ce00], 0x3832 => [0x1d500]],
            'jt' => [0x372 => [0x2a0], 0x262 => [CACHE_H]],
        ], []];
    }
}

function bitmapCases(): iterable
{
    $cache = [[A5 - 0x1430, 4, CACHE_H], [CACHE_H, 4, CACHE]];
    for ($index = 0; $index < 4; ++$index) {
        $cache[] = [CACHE + CACHE_ENTRY_SIZE * $index + 0xc, 2, 0x7700 + $index];
    }
    foreach ([
        ['all held, resources', [1, 1, 1, 1], 1],
        ['two held, handles', [1, 0, 1, 0], 0],
        ['none held', [0, 0, 0, 0], 1],
    ] as [$name, $held, $flag]) {
        $writes = [...$cache, [A5 - 0x21a4, 2, 2], [CACHE + CACHE_ENTRY_SIZE * 2 + 0xc, 2, $flag]];
        foreach ([-0x1270, -0x1256, -0x124e, -0x132a] as $index => $slot) {
            $writes[] = [A5 + $slot, 4, $held[$index] ? 0x1e000 + 0x10 * $index : 0];
        }
        yield ["release bitmaps: $name", 'release_panel_bitmaps', [], [], $writes, [], [], ['recordStackPointer' => false]];
    }
    foreach ([
        ['first store', [0, 0, 0, 0], [0]],
        ['over old ones', [0x1e100, 0, 0x1e200, 0x1e300], [0]],
        ['an add failing', [0, 0, 0, 0], [0, 0xff94, 0, 0]],
    ] as [$name, $old, $errors]) {
        $writes = [...$cache, [A5 - 0x142c, 2, 1], [A5 - 0x1042, 2, 7], [A5 - 0x151e, 2, 0]];
        for ($index = 0; $index < 4; ++$index) {
            $writes[] = [A5 - 0xe48 + 4 * $index, 4, 0x1e400 + 0x20 * $index];
        }
        foreach ([-0x132a, -0x1270, -0x1256, -0x124e] as $index => $slot) {
            $writes[] = [A5 + $slot, 4, 0x1e800 + 0x10 * $index];
        }
        yield ["store bitmaps: $name", 'store_panel_bitmaps_as_resources', [], [], $writes,
            ['trap' => [0xa9a0 => $old, 0xa9af => $errors]], [], ['recordStackPointer' => false]];
    }
    yield ['identity remap', 'remap_panel_colours_identity', [], [], [[A5 - 0x13d2, 4, 0x1e900]], [], []];
}

/** Cover the cache mismatch and color remapping at each supported pixel depth. */
function remapCases(): iterable
{
    $map = 0x1a000;
    $table = 0x1a400;
    $panelBits = 0x1a800;
    $gyroBits = 0x1a900;
    $panelHandle = 0x1aa00;
    $gyroHandle = 0x1aa10;
    $port = 0x1ab00;
    foreach ([
        ['configuration differs', 8, true], ['depth 1', 1, false],
        ['depth 8', 8, false], ['depth 4', 4, false],
    ] as [$name, $depth, $mismatch]) {
        $writes = [[A5 - 0x1430, 4, CACHE_H], [CACHE_H, 4, CACHE], [A5 - 0x142c, 2, 1], [A5 - 0x13f8, 2, $depth],
            [A5 - 0x13fc, 2, 0x10], [A5 - 0x13fa, 2, 0x20], [A5 - 0x13f0, 2, 0x200], [A5 - 0x13ee, 2, 0x150]];
        $entry = CACHE + CACHE_ENTRY_SIZE;
        foreach (displayConfiguration($depth) as $offset => $value) {
            $writes[] = [$entry + $offset, 2, $mismatch && $offset === 6 ? $value ^ 1 : $value];
        }
        $writes[] = [$entry + 0xa, 2, 0x8008];
        foreach ([[$map, 0xe0, 5, 3], [$table, 0x100, 7, 1]] as [$base, $count, $step, $initial]) {
            for ($index = 0; $index < $count; ++$index) {
                $writes[] = [$base + 2 * $index, 2, ($index * $step + $initial) & 0xff];
            }
        }
        array_push($writes, [A5 - 0x1514, 4, $port], [$port + 0x10, 2, 0], [$port + 0x12, 2, 0], [$port + 0x14, 2, 3],
            [$port + 0x16, 2, 6], [A5 - 0x132a, 4, $panelHandle], [$panelHandle, 4, $panelBits], [A5 - 0x1256, 4, $gyroHandle],
            [$gyroHandle, 4, $gyroBits], [A5 - 0x125e, 2, 4], [A5 - 0x125c, 2, 2], [A5 - 0x1258, 2, 0x8004]);
        foreach ([[$panelBits, 0x20, 13, 5], [$gyroBits, 0x10, 11, 9]] as [$base, $count, $step, $initial]) {
            for ($index = 0; $index < $count; ++$index) {
                $writes[] = [$base + $index, 1, ($index * $step + $initial) & 0xff];
            }
        }
        yield ["remap colours: $name", 'remap_cached_panel_colours', [$map, $table], [[4, $map], [4, $table]], $writes,
            ['jt' => [0x4b2 => [3, 7, 1, 0, 2, 5, 9, 4, 6, 8, 2, 1, 3, 0]]], []];
    }
}

/** Arguments of the two box drawers mix 16-bit words and one long. */
function boxFrame(array $args): array
{
    return [[2, $args[0]], [2, $args[1]], [4, $args[2]], [2, $args[3]], [2, $args[4]]];
}

function drawerCases(string $root): iterable
{
    $world = a5World($root);
    $rounding = [
        'jt' => [
            0x372 => array_map(static fn (int $index): int => ($index * 37) & 0x1ff, range(1, 39)),
            0x3a2 => array_map(static fn (int $index): int => ($index * 41) & 0x1ff, range(1, 39)),
            0x4b2 => [3, 5, 7, 9], 0x42a => [0x1f100],
        ],
        'trap' => [0xa8cb => [POLYGON_H]],
    ];
    $offscreen = $rounding;
    $offscreen['jt'][0x242] = [0x1f200, 0x1f800];
    $box = [0x30, 0x18, 0, 0x120, 0x80];
    $gauge = [0x40, 0x120, 3, 1, 0x2a0, 0x1c0];
    $gaugeFrame = array_map(static fn (int $value): array => [2, $value], $gauge);
    foreach ([8, 4, 1] as $depth) {
        $writes = [...$world, [A5 - 0x13f8, 2, $depth], [A5 - 0x151c, 4, 0x1e0], [POLYGON_H, 4, POLYGON], [POLYGON, 2, 0xa]];
        yield ["numbered section: depth $depth", 'draw_panel_section_with_numbered_boxes', [], [], $writes, $rounding, []];
        yield ["split box: depth $depth", 'draw_split_display_box', $box, boxFrame($box), $writes, $rounding, []];
        yield ["percent gauge: depth $depth", 'draw_percent_scale_gauge', $gauge, $gaugeFrame, $writes, $offscreen, []];
        for ($offset = 0; $offset < 0x34; ++$offset) {
            $writes[] = [A5 - 0x1200 + $offset, 1, 0x5a];
        }
        foreach (['as the panel draws it' => [0x17c, 0x122, 0x7000a, 0x37f, 0xfd58], 'narrow' => [0x40, 0x30, 0, 0x100, 0x80]] as $label => $cells) {
            yield ["six-cell box $label: depth $depth", 'draw_six_cell_display_box', $cells, boxFrame($cells), $writes, $rounding, []];
        }
    }
}

/** Draw every instrument on an uncached panel, with the original CODE 2 library helpers. */
function newPanelCase(string $root): array
{
    $panel = panelCases()->current();
    $writes = [...a5World($root), ...array_filter($panel[4],
        static fn (array $write): bool => $write[0] < CACHE || $write[0] >= CACHE + 4 * CACHE_ENTRY_SIZE)];
    for ($index = 0; $index < 4; ++$index) {
        $writes[] = [CACHE + CACHE_ENTRY_SIZE * $index + 0xe, 4, 0x10 + $index];
    }
    array_push($writes, [A5 - 0x142c, 2, 0xffff], [A5 - 0x13f8, 2, 8], [POLYGON_H, 4, POLYGON],
        [POLYGON, 2, 0xa], [A5 - 0x10a0, 4, 0x3200], [0x1d700, 4, 0x60000], [0x1d710, 4, 0x5d000],
        [0x1d720, 4, 0x5e000], [0x1d730, 4, 0x5f000]);
    $returns = $panel[5];
    $returns['jt'] = array_replace($returns['jt'], [
        0x4f2 => [0x1d600], 0x25a => [0x1d700], 0x262 => [0x1d710, 0x1d720, 0x1d730], 0x42a => [0x1f100],
        0x242 => [0x1f200, 0x1f800], 0x4b2 => [3, 5, 7, 9, 2, 4],
        0x372 => array_map(static fn (int $index): int => ($index * 37) & 0x1ff, range(1, 399)),
        0x3a2 => array_map(static fn (int $index): int => ($index * 41) & 0x1ff, range(1, 399)),
        0x34a => [0x1d900],
    ]);
    $returns['trap'] += [0xa8d8 => [0x1d800, 0x1d810], 0xa8cb => [POLYGON_H]];
    $returns['addr'] = [
        0x3000 => array_map(static fn (int $index): int => (0x4000 - 97 * $index) & 0xffff, range(0, 199)),
        0x3100 => array_map(static fn (int $index): int => (53 * $index) & 0x3fff, range(0, 199)),
    ];

    return ['new panel: depth 8', 'prepare_instrument_panel', [], [], $writes, $returns, [],
        ['code2Slots' => [0x522 => 0x1e, 0x53a => 0x2b0], 'real' => [0x3832], 'instructionLimit' => 80_000_000]];
}

function cases(string $root): iterable
{
    yield from panelCases();
    yield from bitmapCases();
    yield from remapCases();
    yield from drawerCases($root);
    yield newPanelCase($root);
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        $root = dirname(__DIR__, 2);
        $fixture = recordCases($root, 'ID03', ROUTINES, STUBS, cases($root));
        exit(outputCases($root, 'ID03', $fixture, in_array('--check', $argv, true)));
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
