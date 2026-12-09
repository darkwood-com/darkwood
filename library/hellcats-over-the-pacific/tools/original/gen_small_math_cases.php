<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const ROUTINES = [
    'copy_block_return_dst' => 0x12, 'any_mission_kills_recorded' => 0x314, 'build_attitude_matrix_from_dir_roll' => 0x227e,
    'invoke_tagged_attitude_compose_neg_sins4' => 0x2782, 'invoke_tagged_attitude_compose_neg_sins6' => 0x27ac,
    'rotate_int3_vecs_by_3ang' => 0x2886, 'recolour_kind2_object' => 0x41cc, 'clear_flag_00020ae4' => 0x6eae,
    'face_is_back_facing' => 0x9ac0, 'reset_background_rows' => 0xb440, 'reset_overlay_display_state' => 0xb47e,
    'acos_scaled_dot3' => 0xe392,
];
const NO_RETURN = [
    'recolour_kind2_object', 'clear_flag_00020ae4', 'reset_background_rows', 'reset_overlay_display_state',
    'invoke_tagged_attitude_compose_neg_sins4', 'invoke_tagged_attitude_compose_neg_sins6',
];
const WORLD = 0x27000;
const BUFFER = 0x27400;
const OUTPUT = 0x27600;
const OBJECT = 0x27700;
const TEMPLATE = 0x27800;
const TABLE = 0x27900;
const DESCRIPTORS = 0x27a00;
const ROWS = 0x28000;
const MODEL = 0x28400;
const NORMALS = 0x28500;
const FACE = 0x28600;

function mathCase(string $name, string $method, array $args, array $extra = []): array
{
    $base = [...clearedFixtureBuffers([WORLD => 0xc00, ROWS => 0x700]), [0x1b5a0, 4, WORLD]];
    foreach ($extra as [$address, $size, $value]) {
        $base[] = [$address, $size, $value & ((1 << (8 * $size)) - 1)];
    }

    return ['name' => $name, 'routine' => ROUTINES[$method], 'method' => $method, 'args' => $args, 'writes' => $base, 'recordD0' => true];
}

/** Generate the twelve angle cosine/sine words at 0x1d7e6 through 0x1d7fc. */
function angleWrites(int $seed): array
{
    $words = [];
    for ($index = 0; $index < 12; ++$index) {
        $words[] = [0x1d7e6 + 2 * $index, 2, ($seed * 0x2f1 + $index * 0x9b5) % 0x2000 - 0x1000];
    }

    return $words;
}

function mathCases(): iterable
{
    $forward = $backward = [];
    for ($index = 0; $index < 16; ++$index) {
        $forward[] = [BUFFER + 4 * $index, 4, 0x01020304 * ($index + 1)];
        $backward[] = [BUFFER + 4 * $index, 4, 0xa0b0c0d0 + $index];
    }
    yield mathCase('copy block: 0x30 bytes forward', 'copy_block_return_dst', [BUFFER + 0x100, BUFFER, 0x30], $forward);
    yield mathCase('copy block: overlapping, backwards', 'copy_block_return_dst', [BUFFER + 6, BUFFER, 0x1a], $backward);
    yield mathCase('copy block: nothing', 'copy_block_return_dst', [BUFFER, BUFFER + 0x40, 0]);
    yield mathCase('kills: none', 'any_mission_kills_recorded', []);
    yield mathCase('kills: the last word', 'any_mission_kills_recorded', [], [[WORLD + 0xd0, 2, 3]]);
    yield mathCase('kills: the first word', 'any_mission_kills_recorded', [], [[WORLD + 0xba, 2, 1]]);
    yield mathCase('kills: past the twelve words', 'any_mission_kills_recorded', [], [[WORLD + 0xd2, 2, 1]]);
    yield mathCase('clear panels_drawn', 'clear_flag_00020ae4', [], [[0x20ae4, 2, 0x1234]]);
    $directions = [
        [1000, 200, 3000, 0x400, 0], [-5000, -800, 1200, 0x3f00, 0], [20000, 15000, -25000, 0x1234, 0],
        [0, 500, 0, 0x800, 1], [7, -3, -9, 0, 0], [2000, 0, 0, 0x2000, 1],
    ];
    foreach ($directions as [$x, $y, $z, $roll, $flag]) {
        yield mathCase(sprintf('attitude from direction (%d, %d, %d) roll 0x%x flag %d', $x, $y, $z, $roll, $flag),
            'build_attitude_matrix_from_dir_roll', [$x, $y, $z, $roll, OUTPUT, $flag], angleWrites(1));
    }
    foreach ([0x2408 => '3ang', 0x2468 => 'x', 0x26e0 => '6ang'] as $tag => $composer) {
        foreach (['invoke_tagged_attitude_compose_neg_sins4', 'invoke_tagged_attitude_compose_neg_sins6'] as $method) {
            yield mathCase(substr($method, -5)." through the $composer composer", $method, [OUTPUT], [...angleWrites($tag), [0x20ce4, 4, $tag]]);
        }
    }
    $vectors = [];
    foreach ([[1000, -200, 3000], [-4000, 500, 70], [12345, -6789, -2222]] as $index => $vector) {
        foreach ($vector as $axis => $value) {
            $vectors[] = [BUFFER + 12 * $index + 4 * $axis, 4, $value];
        }
    }
    foreach ([[0x400, 0x100, 0x3000], [0, 0, 0], [0x2000, 0x1fff, 0x800]] as $angles) {
        yield mathCase('rotate 3 vectors by ('.implode(', ', $angles).')', 'rotate_int3_vecs_by_3ang', [...$angles, 3, BUFFER, OUTPUT], $vectors);
    }
    yield mathCase('rotate in place', 'rotate_int3_vecs_by_3ang', [0x123, 0x456, 0x789, 3, BUFFER, BUFFER], $vectors);

    $shape = [
        [OBJECT, 1, 2], [OBJECT + 0x10, 4, 0x5000], [OBJECT + 0x30, 2, 1], [OBJECT + 0x24, 4, TEMPLATE],
        [OBJECT + 0x3a, 2, 0], [OBJECT + 0x44, 4, BUFFER], [TEMPLATE + 0x28, 4, TABLE], [TABLE + 0x2e, 4, 0x100],
        [WORLD + 0x8c, 4, DESCRIPTORS - 0x100], [0x1b18c, 4, -0x7fffffff],
    ];
    for ($index = 0; $index < 16; ++$index) {
        $shape[] = [0x1b190 + 4 * $index, 4, 0x2000 * $index];
    }
    yield mathCase('recolour a shape: band moves', 'recolour_kind2_object', [OBJECT], $shape);
    yield mathCase('recolour a non-shape: nothing', 'recolour_kind2_object', [OBJECT], [...$shape, [OBJECT, 1, 3]]);

    foreach ([[0, [100, 50, -300], 0], [2, [-2000, 40, 900], 2], [1, [5, 5, 5], 1], [3, [0, 0, 0], 0]] as [$normal, $eye, $shift]) {
        $writes = [
            [0x24d4a, 4, NORMALS], [0x24d4e, 4, 10], [0x24d52, 4, -20], [0x24d56, 4, 30], [0x24d5a, 2, $shift],
            [0x24d60, 2, $eye[0]], [0x24d5e, 2, $eye[1]], [0x24d5c, 2, $eye[2]],
            [0x25b24, 4, OBJECT], [OBJECT + 0x44, 4, MODEL], [FACE + 0x18, 4, FACE + 0x40], [FACE + 0x40, 2, 2],
        ];
        for ($index = 0; $index < 12; ++$index) {
            $writes[] = [NORMALS + 4 * $index, 4, ($index * 0x3b1) % 0x700 - 0x380];
        }
        for ($index = 0; $index < 9; ++$index) {
            $writes[] = [MODEL + 4 * $index, 4, ($index * 0x1f37) % 0x4000 - 0x2000];
        }
        yield mathCase("back-facing: normal $normal, eye (".implode(', ', $eye)."), shift $shift", 'face_is_back_facing', [$normal, FACE], $writes);
    }
    $rows = [[0x20ad4, 4, ROWS], [WORLD + 0x18c, 2, 200], [0x1b82a, 2, 0x1c0], [0x1daa0, 2, 0x55]];
    yield mathCase('background rows: 200', 'reset_background_rows', [], $rows);
    yield mathCase('background rows: no buffer', 'reset_background_rows', [], [...array_slice($rows, 1), [0x20ad4, 4, 0]]);
    yield mathCase('background rows: negative count', 'reset_background_rows', [], [...$rows, [WORLD + 0x18c, 2, -3]]);
    yield mathCase('overlay display state reset', 'reset_overlay_display_state', [], [...$rows, [0x25ffe, 2, 0x99], [0x25ffc, 2, 1]]);

    $dotProducts = [
        [[1000, 0, 0, 1000], [0, 1000, 0, 1000]], [[3000, 4000, 0, 5000], [3000, 4000, 0, 5000]],
        [[-700, 300, 200, 800], [650, -100, -300, 730]], [[10, 10, 10, 17], [10, 10, 10, 17]],
        [[200000, -100000, 50000, 230000], [-150000, 90000, 20000, 176000]],
    ];
    foreach ($dotProducts as [$first, $second]) {
        yield mathCase('acos of ('.implode(', ', $first).') . ('.implode(', ', $second).')', 'acos_scaled_dot3', [...$first, ...$second]);
    }
}

try {
    $output = overlayFixtureOutput($argv, 'small_math');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(mathCases());
    $results = $fixture['cases'];
    foreach ($fixture['cases'] as &$case) {
        if (in_array($case['method'], NO_RETURN, true)) {
            unset($case['d0']);
        }
    }
    unset($case);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($results, includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
