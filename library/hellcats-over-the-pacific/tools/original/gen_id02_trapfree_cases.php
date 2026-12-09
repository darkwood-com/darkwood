<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_fixture_layout.php';

function id02TrapfreeCases(): iterable
{
    $a5 = SEGMENT_A5;
    $data = ID02_DATA;
    $long = ['d0' => 0xffffffff];
    $word = ['d0' => 0xffff, 'd0_mask' => 0xffff];

    foreach ([1, 8] as $depth) {
        foreach ([5, -3] as $colour) {
            yield id02Case("back colour $colour at depth $depth", 'set_back_color_index', 0x1632, [[2, $colour]], [$colour],
                [[$a5 - 0x137a, 2, $depth]]);
        }
    }
    foreach ([0, 100, -100, 4800, -4800, 0x7fff, -0x8000] as $value) {
        yield id02Case("design x $value", 'design_x_to_screen', 0x1656, [[2, $value]], [$value], fields: $long);
        yield id02Case("design y $value", 'design_y_to_screen', 0x1680, [[2, $value]], [$value], [[$a5 - 0x149e, 4, 0x81234]], $long);
    }
    foreach ([0, 7, -7, 1234567890, -1234567890, 0x7fffffff, -0x80000000, 10, -10] as $value) {
        yield id02Case("decimal $value", 'format_int_decimal_pstring', 0x1c8a, [[4, $value], [4, $data]], [$value, $data], fields: $long);
    }
    foreach ([
        ['\\x05hello', "\x05hello"], ['\\x00', "\x00"], ['\\x01a', "\x01a"], ['\\x90longe', "\x90longer than it says"],
    ] as [$label, $bytes]) {
        yield id02Case("pascal copy b'$label'", 'copy_pascal_string', 0x2ee4,
            [[4, $data], [4, $data + 0x200]], [$data, $data + 0x200], segmentByteWrites($data, $bytes));
    }
    yield id02Case('silence the sound buffer', 'clear_sound_buffer_to_silence', 0x3d36, [], []);
    foreach ([[0, 1], [1, 0]] as [$channel, $chain]) {
        yield id02Case("alloc node ch $channel chain $chain", 'alloc_sound_buffer_node', 0x3d50,
            [[4, $channel], [4, $data], [4, 0x40], [4, 0x900], [2, $chain]], [$channel, $data, 0x40, 0x900, $chain], fields: $long);
    }
    foreach ([0, 1, 2] as $channel) {
        yield id02Case("two-channel handler for ch $channel", 'select_two_channel_sound_handler', 0x3db8, [[4, $channel]], [$channel]);
    }
    foreach (['play_sample_on_channel' => 0x3f54, 'enqueue_sample_on_channel' => 0x4050] as $method => $routine) {
        foreach ([[0, 0, 0], [1, 0x100, 0x400], [0, 0x500, 0x200], [2, 0, 0], [-1, 0, 0]] as [$channel, $start, $end]) {
            $args = [$channel, $data, 0x10, 0x800, $start, $end];
            yield id02Case(sprintf('%s ch %d loop 0x%x..0x%x', $method, $channel, $start, $end), $method, $routine,
                array_map(static fn (int $arg): array => [4, $arg], $args), $args, fields: $long);
        }
        yield id02Case("$method with sound off", $method, $routine, [[4, 0], [4, $data], [4, 0], [4, 10], [4, 0], [4, 0]],
            [0, $data, 0, 10, 0, 0], [[$a5 - 0xc38, 2, 0]], $long);
    }
    foreach ([0x10000, 0x4000, 0x8000, 0x30000, 0x40000, 0x18000, 0xffffffff] as $rate) {
        yield id02Case('rate 0x'.dechex($rate), 'set_sound_playback_rate', 0x412e, [[4, $rate]], [$rate]);
    }
    yield id02Case('rate with sound off', 'set_sound_playback_rate', 0x412e, [[4, 0x10000]], [0x10000], [[$a5 - 0xc38, 2, 0]]);

    $looping = [
        [$a5 - 0x7d0 + 4, 4, ID02_POOL + 0x60], [ID02_POOL + 0x18, 4, ID02_POOL + 0x20],
        [ID02_POOL + 0x38, 4, ID02_POOL + 0x40], [ID02_POOL + 0x58, 4, ID02_POOL + 0x40],
        [ID02_POOL + 8, 4, $data], [ID02_POOL + 0x28, 4, $data], [ID02_POOL + 0x48, 4, $data],
    ];
    foreach ([0, 1, 3] as $channel) {
        yield id02Case("release loop ch $channel", 'release_channel_loop', 0x41a6, [[4, $channel]], [$channel], $looping);
        yield id02Case("silence ch $channel", 'silence_sound_channel', 0x4242, [[4, $channel]], [$channel], $looping);
        yield id02Case("playing? ch $channel (sample)", 'is_channel_playing', 0x42b0, [[4, $channel]], [$channel], $looping, $word);
    }
    yield id02Case('playing? ch 1 (silence)', 'is_channel_playing', 0x42b0, [[4, 1]], [1], fields: $word);
    yield id02Case('clear ctab size', 'clear_ctab_size_callback', 0x488a, [], []);
    foreach ([1, 4, 8, 2] as $depth) {
        foreach ([[0, 0, 0], [4, 4, 4], [3, 3, 3], [1, 0, 4], [4, 2, 0], [2, 3, 1], [1, 1, 2]] as [$r, $g, $b]) {
            yield id02Case("palette ($r,$g,$b) depth $depth", 'lookup_palette_index_for_rgb_level', 0x49fe,
                [[2, $r], [2, $g], [2, $b]], [$r, $g, $b], [[$a5 - 0x137a, 2, $depth]], $word);
        }
    }
    yield id02Case('palette not found, empty extra table, depth 2', 'lookup_palette_index_for_rgb_level', 0x49fe,
        [[2, 1], [2, 1], [2, 2]], [1, 1, 2], [[$a5 - 0x137a, 2, 2], [$a5 - 0x14a2, 2, 0]], $word);
    foreach ([1, 8] as $depth) {
        yield id02Case("standard colour indices depth $depth", 'init_standard_colour_indices', 0x4b62,
            [], [], [[$a5 - 0x137a, 2, $depth]]);
    }
}

try {
    recordSegmentFixture($argv, 'ID02', 'id02_trapfree', id02BaseWrites(), null, id02TrapfreeCases(), recordStackTop: false);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
