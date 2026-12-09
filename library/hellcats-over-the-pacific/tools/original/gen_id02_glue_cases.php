<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_fixture_layout.php';

function id02GlueStubs(): array
{
    return [
        ['jt', 0x23a, [4], true, 0], ['jt', 0x232, [4], true, 4], ['jt', 0x25a, [4], true, 0], ['jt', 0x272, [4], true, 0],
        ['jt', 0x27a, [4], true, 0], ['jt', 0x282, [4], true, 0], ['jt', 0x28a, [4], true, 0], ['jt', 0x2e2, [4], true, 0],
        ['jt', 0x1ca, [2, 2, 2], false, 0], ['trap', 0xa87d, [4], true, 0], ['trap', 0xa873, [4], true, 0],
        ['trap', 0xaa00, [4], true, 0], ['trap', 0xa8df, [4, 4], true, 0, [0 => 2]], ['trap', 0xa89d, [4], true, 0],
    ];
}

function id02GlueCases(): iterable
{
    $a5 = SEGMENT_A5;
    foreach ([
        ['close_and_dispose_port', 0xd24, []], ['close_port_a5safe', 0xf52, []],
        ['swap_port_a5safe', 0xf74, ['d0' => 0xffffffff]], ['dispose_handle_a5safe', 0x1a04, []],
        ['hlock_a5safe', 0x1a84, []], ['hunlock_a5safe', 0x1aa8, []], ['hpurge_a5safe', 0x1acc, []], ['hnopurge_a5safe', 0x1af0, []],
    ] as [$method, $routine, $fields]) {
        foreach ([0x16000, 0] as $arg) {
            yield id02Case($method.' 0x'.dechex($arg), $method, $routine, [[4, $arg]], [$arg], fields: $fields);
        }
    }
    yield id02Case('swap mmu mode', 'swap_mmu_mode_a5safe', 0x14e6, [], []);
    foreach ([1, 8] as $depth) {
        foreach ([[2, 5], [9, 3], [10, 11], [0, 8], [-1, 4]] as [$fore, $back]) {
            yield id02Case("blended pattern depth $depth ($fore, $back)", 'get_blended_fill_pattern', 0x150a, [], [],
                [[$a5 - 0x137a, 2, $depth], [$a5 - 0x13ba, 2, $fore], [$a5 - 0x13b8, 2, $back]], ['d0' => 0xffffffff]);
        }
        foreach ([3, 9, 11, 8, -2] as $index) {
            yield id02Case("draw colour $index depth $depth", 'set_draw_color_index', 0x15cc, [[2, $index]], [$index],
                [[$a5 - 0x137a, 2, $depth]]);
        }
    }
    foreach ([[0x8140, 0x40000000, 0x00000000, 0x01e00280], [0x8020, 0x12345678, 0xfff0ffe0, 0x00100020]] as [$row, $bits, $tl, $br]) {
        yield id02Case('offscreen port rowbytes 0x'.dechex($row), 'new_offscreen_cport', 0xca6,
            [[2, $row], [4, $bits], [4, $tl], [4, $br]], [$row, $bits, $tl, $br], fields: ['d0' => 0xffffffff]);
    }
}

try {
    $logs = id02CallLogs(id02GlueStubs(), 0x14000, 0x100);
    $result = id02LogResults($logs);
    $base = [
        ...id02BaseWrites(), ...clearedFixtureBuffers([0x14000 => 0x100 * count($logs)]),
        [$result['jt'][0x232], 4, 0x15000], [$result['jt'][0x1ca], 4, 0x5a5a1234],
        [0x15002, 4, 0x15100], [0x15100, 4, 0x15200], [0x15018, 4, 0x15300], [ID02_PORT, 4, 0x77777777],
    ];
    recordSegmentFixture($argv, 'ID02', 'id02_glue', $base, $logs, id02GlueCases(), recordStackTop: false);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
