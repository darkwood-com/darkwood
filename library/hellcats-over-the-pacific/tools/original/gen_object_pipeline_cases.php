<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/object_transform_fixture.php';

const PIPELINE_OUTPUT = 0x30000;
const PIPELINE_METHODS = [
    0xa656 => 'project_prepared_object', 0xa4f2 => 'transform_face_vertices',
    0xb008 => 'clip_face_near_plane', 0xa2d2 => 'submit_object_faces',
];

function objectPipelineWrites(
    int $near = 0,
    int $force = 0,
    array $queue = [0, 1, 2, 3, 4],
    array $back = [],
    bool $transformed = false,
): array {
    $object = TRANSFORM_OBJECT;
    $vertices = TRANSFORM_VERTICES;
    $view = TRANSFORM_VIEW;
    $faces = TRANSFORM_FACES;
    $matrix = 0x27600;
    $player = 0x27700;
    $writes = [
        ...clearedFixtureBuffers([
            $object => 0x800, 0x24d66 => 0x20, 0x256b2 => 0x80, 0x24df2 => 0x100,
            0x25d30 => 0x40, 0x25b2c => 0x40, 0x38000 => 0x100,
        ]),
        [0x25b24, 4, $object], [$object + 0x44, 4, $vertices], [$object + 0x48, 4, $faces], [$object + 0x4c, 4, $view],
        [$object + 0x32, 2, 1], [$object + 0x36, 2, count(FIXTURE_MODEL_VERTICES)], [$object + 0x38, 2, 2],
        [$object + 0x3a, 2, count(FIXTURE_MODEL_FACES)], [$object + 4, 4, 0x0c],
        [0x25b20, 4, $view], [0x25f30, 4, $faces], [0x24d5a, 2, 1], [0x24d62, 4, $matrix],
        [0x24d60, 2, 50], [0x24d5e, 2, 120], [0x24d5c, 2, 60], [0x20b28, 2, 256], [0x20b26, 2, 200],
        [0x25b16, 2, $near], [0x25b14, 2, $force], [0x25b12, 2, 0],
        [0x20ab4, 4, PIPELINE_OUTPUT], [0x38000, 4, 1], [0x1b738, 4, $player], [$player, 4, $player + 0x40],
    ];
    foreach ([0x1000, 0x80, -0x40, -0x60, 0xff0, 0x100, 0x30, -0xc0, 0xfe0] as $index => $value) {
        $writes[] = [$matrix + 2 * $index, 2, $value];
    }
    foreach (FIXTURE_MODEL_VERTICES as $index => [$x, $y, $z]) {
        $address = $vertices + 12 * $index;
        array_push($writes, [$address, 4, 2 * $x], [$address + 4, 4, 2 * $y], [$address + 8, 4, 2 * $z]);
        if ($transformed) {
            $address = $view + 12 * $index;
            array_push($writes, [$address + 2, 2, $x - 50], [$address + 6, 2, $y - 120], [$address + 10, 2, $z - 60]);
        }
    }
    $cursor = TRANSFORM_INDICES;
    foreach (FIXTURE_MODEL_FACES as $index => $indices) {
        $address = $faces + 32 * $index;
        $flags = [0, 0x10, 8, 0x18, 0][$index] | ($transformed ? 0x60 : 0);
        array_push($writes, [$address + 0x14, 2, count($indices)], [$address + 0x18, 4, $cursor], [$address + 0x13, 1, $flags]);
        foreach ($indices as $vertex) {
            $writes[] = [$cursor, 2, $vertex];
            $cursor += 2;
        }
    }
    foreach ([0x25d30 => $queue, 0x25b2c => $back] as $base => $indices) {
        foreach ($indices as $index => $face) {
            $writes[] = [$base + 4 * $index, 4, $faces + 32 * $face];
        }
        $writes[] = [$base - 4, 4, $base + 4 * count($indices)];
    }

    return array_map(static fn (array $write): array => [$write[0], $write[1], $write[2] & ((1 << (8 * $write[1])) - 1)], $writes);
}

function objectPipelineCase(string $name, int $routine, array $args, array $writes): array
{
    return ['name' => $name, 'routine' => $routine, 'method' => PIPELINE_METHODS[$routine],
        'args' => $args, 'writes' => $writes, 'recordD0' => $routine === 0xb008];
}

function objectPipelineCases(): iterable
{
    $faces = TRANSFORM_FACES;
    $base = objectPipelineWrites();
    $transformed = objectPipelineWrites(transformed: true);
    yield objectPipelineCase('project prepared object (pre-transformed vertices)', 0xa656, [], $transformed);
    yield objectPipelineCase('transform face 0', 0xa4f2, [$faces], $base);
    yield objectPipelineCase('transform face 4 (some vertices behind)', 0xa4f2, [$faces + 32 * 4], $base);
    yield objectPipelineCase('transform face 2 with vertex 0 already done', 0xa4f2, [$faces + 64], [...$base, [0x24d66, 1, 1]]);
    $cursor = TRANSFORM_INDICES;
    foreach (FIXTURE_MODEL_FACES as $index => $vertices) {
        yield objectPipelineCase("near-plane clip of face $index", 0xb008, [0x25b1a, TRANSFORM_VIEW, $cursor, 0x256b2, 0x24df2],
            [...$transformed, [0x25b1a, 2, count($vertices)]]);
        $cursor += 2 * count($vertices);
    }
    foreach ([0, 1, 2] as $near) {
        foreach ([0, 1] as $force) {
            yield objectPipelineCase("submit: near $near, force clip $force", 0xa2d2, [],
                objectPipelineWrites(near: $near, force: $force, back: $near !== 0 ? [1, 2] : []));
        }
    }
    yield objectPipelineCase('submit: pre-transformed faces, near 1', 0xa2d2, [], objectPipelineWrites(near: 1, transformed: true, back: [3]));
    yield objectPipelineCase('submit: empty queue, near 1 with back faces', 0xa2d2, [], objectPipelineWrites(near: 1, queue: [], back: [0, 4]));
}

try {
    $output = overlayFixtureOutput($argv, 'object_pipeline');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(objectPipelineCases(), callLogs: [[PIPELINE_OUTPUT, 0x38004, 1]]);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases'], includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
