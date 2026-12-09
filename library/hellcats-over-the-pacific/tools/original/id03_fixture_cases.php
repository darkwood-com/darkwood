<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id03_fixture_setup.php';
require_once __DIR__.'/fixture_random.php';

function id03Words(array $words): array
{
    return array_map(static fn (int $value): array => [2, $value], $words);
}

function id03HelpersCases(): iterable
{
    $a5 = SEGMENT_A5;
    $data = ID03_DATA;
    foreach ([[12, 1], [12, 8], [-7, 1], [30, 4]] as [$size, $mode]) {
        yield ["text style $size in mode $mode", 'set_scaled_text_style', 0x6, [[2, $size]], [$size], [[$a5 - 0x137a, 2, $mode]]];
    }
    foreach ([[10, 640], [0, 640], [1000, 480], [-50, 640], [3, 9000]] as [$value, $scale]) {
        $writes = [[$a5 - 0x149e, 4, $scale]];
        foreach ([
            ['/480', 'scale_design_480_min10', 0x56], ['/4800', 'scale_design_4800', 0x8a],
            ['/4800 pen-centred', 'scale_design_4800_pen_centred', 0xa6],
        ] as [$label, $method, $routine]) {
            yield ["scale $label $value at $scale", $method, $routine, [[2, $value]], [$value], $writes, true];
        }
    }
    foreach ([[1, 2, 3], [3, 2, 1], [-5, -9, -7], [0x7fffffff, -1, 5], [4, 4, 4]] as [$a, $b, $c]) {
        yield ["max3 $a $b $c", 'max3_int', 0xc8, [[4, $a], [4, $b], [4, $c]], [$a, $b, $c], [], true];
    }
    foreach ([
        ['grey, 8-bit', [0x8000, 0x8000, 0x8000], 8, count(ID03_EXTRAS)],
        ['near an extra, 8-bit', [0x9100, 0x9100, 0x9100], 8, count(ID03_EXTRAS)],
        ['red, 1-bit', [0xf000, 0x1000, 0x0800], 1, count(ID03_EXTRAS)],
        ['blue, 4-bit, no extras', [0x0100, 0x0200, 0xee00], 4, 0],
        ['brown, 2-bit', [0x4100, 0x2100, 0x0f00], 2, count(ID03_EXTRAS)],
        ['no extras, 2-bit', [0x4100, 0x2100, 0x0f00], 2, 0],
    ] as [$label, [$r, $g, $b], $mode, $extra]) {
        yield ["nearest colour: $label", 'nearest_palette_index_rgb', 0xf4, [[4, $data]], [$data],
            [[$data, 2, $r], [$data + 2, 2, $g], [$data + 4, 2, $b], [$a5 - 0x137a, 2, $mode], [$a5 - 0x14a2, 2, $extra]], true];
    }
    foreach ([[100, 50], [17, 3], [0, 0]] as [$width, $height]) {
        yield ["offscreen port $width x $height", 'new_offscreen_bw_port', 0x2a8, [[2, $width], [2, $height]], [$width, $height], [], true];
    }
    yield ['dispose offscreen port', 'dispose_offscreen_bw_port', 0x33c, [[4, ID03_BWPORT]], [ID03_BWPORT], [[ID03_BWPORT + 2, 4, ID03_BITS]]];
    $rect = [[$data + 0x40, 4, (10 << 16) | 20], [$data + 0x44, 4, (110 << 16) | 120]];
    foreach ([[0, 30], [90, -20], [300, 5], [-45, 0]] as [$start, $sweep]) {
        yield ["dial arc from $start for $sweep", 'dial_point_at_angle', 0x5718,
            [[4, $data + 0x40], [2, $start], [2, $sweep], [4, $data + 0x50], [4, $data + 0x52]],
            [$data + 0x40, $start, $sweep, $data + 0x50, $data + 0x52], $rect];
    }
    $topLeft = (5 << 16) | 6;
    $bottomRight = (205 << 16) | 306;
    yield ['colour port on a buffer', 'open_cport_on_buffer', 0x5c36,
        [[4, $data + 0x200], [2, 0x140], [4, 0x50000], [4, $topLeft], [4, $bottomRight]],
        [$data + 0x200, 0x140, 0x50000, $topLeft, $bottomRight], [[$data + 0x218, 4, 0x11400]], true];
    yield ['close port', 'close_port_glue', 0x5cb6, [[4, ID03_BWPORT]], [ID03_BWPORT], []];
    yield ['identity colour remap', 'remap_panel_colours_identity', 0x71a2, [], [], []];
}

function id03GlyphCases(): iterable
{
    $a5 = SEGMENT_A5;
    $data = ID03_DATA;
    $port = $data + 0x300;
    yield ['inset face oval', 'make_inset_face_oval_region', 0x3832,
        [[4, $data + 0x40], [2, 600], [2, 100], [2, -40]], [$data + 0x40, 600, 100, -40], [], true];
    yield ['inset face oval, small', 'make_inset_face_oval_region', 0x3832,
        [[4, $data + 0x40], [2, 15], [2, 0], [2, 0]], [$data + 0x40, 15, 0, 0], [[$a5 - 0x149e, 4, 4800]], true];
    foreach ([1, 8] as $mode) {
        $writes = [[$a5 - 0x137a, 2, $mode]];
        yield ["composite, mode $mode", 'composite_instrument_bitmap', 0x146a,
            [[4, $port], [2, 300], [2, 0], [2, 250], [2, -120]], [$port, 300, 0, 250, -120], $writes];
        yield ["finish supersample, mode $mode", 'finish_instrument_supersample', 0x1844,
            [[4, $port], [2, 300], [2, 250], [2, -120]], [$port, 300, 250, -120], $writes];
    }
    foreach ([['NEWS', 40], ['N', 25], ['S-W 0', 18], ['QNXE', 30], ['', 10], ['EE', -12]] as [$text, $scale]) {
        yield ["glyphs b'$text' at $scale", 'draw_vector_glyph_string_centred', 0x77e,
            [[4, $data + 0x80], [2, $scale], [2, 300], [2, -50]], [$data + 0x80, $scale, 300, -50],
            segmentByteWrites($data + 0x80, $text."\0")];
    }
    foreach ([[0, 20], [7, 30], [1945, 12], [32767, 8], [10, 50]] as [$number, $scale]) {
        $args = [$number, $scale, -200, 80];
        yield ["number $number at $scale", 'draw_vector_number', 0x912, id03Words($args), $args, []];
    }
}

function id03PanelCases(): iterable
{
    foreach (['frame' => [10, 20, 14, 24, 96, 66, 100, 70], 'thin frame' => [0, 0, 1, 1, 9, 9, 10, 10],
        'negative' => [-50, -30, -46, -26, 46, 26, 50, 30]] as $label => $args) {
        yield ["bevelled $label", 'draw_bevelled_frame', 0x3f24, id03Words($args), $args, []];
    }
    foreach ([[800, 300, 1200, 2400], [61, 33, -100, 0], [0, 0, 5, 5]] as [$width, $height, $a, $b]) {
        yield ["split box {$width}x$height at $a,$b", 'draw_split_display_box', 0x4b32,
            [[2, $width], [2, $height], [4, 0xdeadbeef], [2, $a], [2, $b]], [$width, $height, 0xdeadbeef, $a, $b], []];
    }
    foreach ([[90, 3, 25, 200, 300, 1], [90, 3, 25, 200, 300, 0], [40, 6, 61, -10, 0, 1], [500, 1, 10, 0, 0, 0]] as $args) {
        yield ['arc ticks ('.implode(', ', $args).')', 'draw_arc_scale_ticks', 0x5158, id03Words($args), $args, []];
    }
}

function id03BoxesCases(): iterable
{
    $rect = ID03_DATA + 0x40;
    foreach ([['12 in 8-bit', 12, 8, 640], ['7 in 1-bit', 7, 1, 640], ['305, small scale', 305, 4, 30]] as [$label, $number, $mode, $scale]) {
        yield ["numbered box $label", 'draw_numbered_bevel_box', 0x4110, [[4, $rect], [2, $number]], [$rect, $number],
            [[$rect, 4, (100 << 16) | 200], [$rect + 4, 4, (180 << 16) | 420],
             [SEGMENT_A5 - 0x137a, 2, $mode], [SEGMENT_A5 - 0x149e, 4, $scale]]];
    }
    foreach ([1, 4, 8] as $mode) {
        yield ["panel addresses, depth $mode", 'compute_panel_screen_addresses', 0x5860, [], [], [[SEGMENT_A5 - 0x137a, 2, $mode]]];
    }
    yield ['store panel bitmaps', 'store_panel_bitmaps_as_resources', 0x5ab6, [], [], []];
    yield ['store panel bitmaps, an error', 'store_panel_bitmaps_as_resources', 0x5ab6, [], [], [], false,
        ['trap' => [0xa9af => [0, 0xff40, 0, 0], 0xa9a0 => [0, 0, 0, 0]]]];
}

function id03SupersampleCases(): iterable
{
    $a5 = SEGMENT_A5;
    $out = ID03_DATA + 0x400;
    $pointers = range($out, $out + 4 * 8, 4);
    foreach ([['1-bit', 1, 900, 40, 7, 640], ['1-bit, b kept', 1, 600, 3, 22, 1000],
        ['8-bit', 8, 900, 40, 7, 640], ['4-bit, odd scale', 4, 755, -5, 30, 0x12345]] as [$label, $mode, $size, $a, $b, $scale]) {
        yield ["supersample $label", 'begin_instrument_supersample', 0x1538,
            array_map(static fn (int $ptr): array => [4, $ptr], $pointers), $pointers,
            [[$out, 2, $size], [$out + 4, 2, $a], [$out + 8, 2, $b], [$a5 - 0x137a, 2, $mode], [$a5 - 0x149e, 4, $scale]]];
    }
    foreach (range(0, 4) as $phase) {
        yield ["spinning disc, phase $phase", 'draw_spinning_disc_indicator', 0x35e, [[2, 150], [2, -60]], [150, -60],
            [[$a5 - 0x2114, 2, 300], [$a5 - 0x2112, 2, $phase]]];
    }
    yield ['spinning disc, too small', 'draw_spinning_disc_indicator', 0x35e, [[2, 0], [2, 0]], [0, 0],
        [[$a5 - 0x2114, 2, 20], [$a5 - 0x2112, 2, 1]]];
    foreach ([0, 0x1f, 0x5, 0x12, 0xe0] as $flags) {
        $args = [900, 25, -200, 400, $flags];
        yield ['ring, flags 0x'.dechex($flags), 'draw_ring_with_status_indicators', 0x514,
            id03Words($args), $args, [[$a5 - 0x2114, 2, 300], [$a5 - 0x2112, 2, 3]]];
    }
}

function id03GaugesCases(): iterable
{
    $depth = SEGMENT_A5 - 0x137a;
    foreach ([
        ['1-bit', 1, [700, 900, 12, 25, -100, 300]], ['8-bit', 8, [700, 900, 12, 25, -100, 300]],
        ['4-bit, odd', 4, [461, 777, 9, 41, 50, -20]],
    ] as [$label, $mode, $args]) {
        yield ["percent scale, $label", 'draw_percent_scale_gauge', 0x4790, id03Words($args), $args, [[$depth, 2, $mode]]];
    }
    foreach ([1, 4, 8] as $mode) {
        yield ["panel section, depth $mode", 'draw_panel_section_with_numbered_boxes', 0x4304, [], [], [[$depth, 2, $mode]]];
    }
    foreach ([['horizon, spans', 'draw_artificial_horizon', 0x38fc], ['gyro, card', 'draw_gyro_instrument', 0x32b8]] as [$label, $method, $routine]) {
        foreach ([0, 1] as $flag) {
            foreach ([1, 8] as $mode) {
                $args = [900, 3, 25, -100, 250, $flag];
                yield ["$label $flag, depth $mode", $method, $routine, id03Words($args), $args, [[$depth, 2, $mode]]];
            }
        }
    }
    foreach (range(-1, 10) as $kind) {
        $args = [$kind, 700, 3, 25, -100, 250];
        yield ["instrument kind $kind", 'draw_instrument', 0x3c02, id03Words($args), $args, [[$depth, 2, 8]]];
    }
    foreach ([
        'draw_fuel_gauge' => 0x532e, 'draw_landing_gear_indicator' => 0x54fe, 'draw_flaps_indicator' => 0x4c42,
        'draw_ammo_counter' => 0x4ecc, 'draw_climb_indicator' => 0x1fee, 'draw_tachometer' => 0x22fe,
        'draw_manifold_pressure_gauge' => 0x2600, 'draw_altimeter' => 0x1876, 'draw_airspeed_indicator' => 0x1b48,
        'draw_direction_indicator' => 0x2950, 'draw_turn_and_bank_indicator' => 0x2d1c,
    ] as $method => $routine) {
        foreach ([['1-bit', 1, [900, 3, 25, -200, 400]], ['8-bit', 8, [900, 3, 25, -200, 400]],
                  ['4-bit, small', 4, [480, 2, 40, 100, -300]]] as [$label, $mode, $args]) {
            yield ["$method, $label", $method, $routine, id03Words($args), $args, [[$depth, 2, $mode]]];
        }
    }
}

function id03DownsampleCases(): iterable
{
    foreach ([
        ['sparse, 8-bit', 6, 8, 1, 0.2, 8, true], ['dense, 8-bit', 5, 10, 2, 0.8, 8, false],
        ['blank', 4, 6, 3, 0.0, 8, true], ['half, 4-bit', 7, 12, 4, 0.5, 4, true],
        ['one row', 1, 5, 5, 0.5, 8, true],
    ] as [$label, $rows, $cols, $seed, $density, $mode, $withOutput]) {
        $out = $withOutput ? ID03_DOWNSAMPLE_OUT : 0;
        $random = new FixtureRandom($seed);
        $writes = [];
        for ($index = 0; $index < 0x200; ++$index) {
            $byte = 0;
            for ($bit = 0; $bit < 8; ++$bit) {
                if ($random->fraction() < $density) {
                    $byte |= 1 << $bit;
                }
            }
            $writes[] = [ID03_DOWNSAMPLE_BITS + $index, 1, $byte];
        }
        $writes[] = [SEGMENT_A5 - 0x137a, 2, $mode];
        yield ["downsample $label", 'antialias_downsample_bw_3x', 0xa3c,
            [[4, ID03_DOWNSAMPLE_SOURCE], [2, 40], [2, -7], [2, $rows], [2, $cols], [4, $out]],
            [ID03_DOWNSAMPLE_SOURCE, 40, -7, $rows, $cols, $out], $writes];
    }
}

function id03RemapCases(): iterable
{
    $a5 = SEGMENT_A5;
    $record = ID03_SCENERY + 0x160 * 2;
    $args = [ID03_COLOUR_MAP, ID03_COLOUR_TABLE];
    $frame = [[4, ID03_COLOUR_MAP], [4, ID03_COLOUR_TABLE]];
    foreach ([
        '4-bit panel' => [], '8-bit panel' => [[$record, 2, 8], [$a5 - 0x137a, 2, 8]],
        '2-bit panel (tail only)' => [[$record, 2, 2], [$a5 - 0x137a, 2, 2]],
        '1-bit panel' => [[$record, 2, 1], [$a5 - 0x137a, 2, 1]],
        'other geometry' => [[$a5 - 0x1372, 2, 0x280]], 'no scenery' => [[$a5 - 0x13ae, 2, -1]],
    ] as $label => $writes) {
        yield [$label, 'remap_cached_panel_colours', 0x6c1c, $frame, $args, $writes];
    }
    yield ['identity, 4-bit', 'remap_panel_colours_identity', 0x71a2, [], [], []];
    yield ['identity, 8-bit', 'remap_panel_colours_identity', 0x71a2, [], [], [[$record, 2, 8], [$a5 - 0x137a, 2, 8]]];
}

function id03PrepareCases(): iterable
{
    $a5 = SEGMENT_A5;
    $one = ID03_SCENERY + 0x160;
    $two = ID03_SCENERY + 0x160 * 2;
    foreach ([
        ['current entry', [], [ID03_SCENERY_HANDLE], []],
        ['stored entry loaded', [
            [$a5 - 0x13ae, 2, 0], [$one, 2, 4], [$one + 2, 2, 0x50], [$one + 4, 2, 0x60], [$one + 6, 2, 0x30],
            [$one + 8, 2, 0x10], [$one + 0xa, 2, 0x8018], [$one + 0xc, 2, 1],
        ], [ID03_SCENERY_HANDLE, 0x13b00, 0x13b00, 0x13e40, 0x13a00], []],
        ['redraw at depth 4', [[$two, 2, 8]], [ID03_SCENERY_HANDLE], []],
        ['redraw at depth 1, no cache', [[$a5 - 0x137a, 2, 1]], [0], [0x252 => [ID03_SCENERY_HANDLE, 0x13b00, 0x13b00, 0x13e40]]],
    ] as [$name, $writes, $resource, $slots]) {
        yield [$name, 'prepare_instrument_panel', 0x5cc4, [], [], $writes, false,
            ['trap' => [0xa9a0 => $resource], 'jt' => [0x3ca => [12], 0x382 => [10]] + $slots]];
    }
}
