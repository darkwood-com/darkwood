<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';

const COLLECT_FAR = 0x553a;
const BUILD_VISIBLE = 0x58cc;
const TRANSFORM = 0x27e2;
const VISIBILITY_LOGS = [[0x13ec0, 0x3f500, 2], [0x1427c, 0x3f600, 2], [0x13e2e, 0x3f700, 2], [0x13e8e, 0x3f800, 2]];
const VISIBLE_POSITIONS = 0x1c43c;
const VISIBLE_LIST = 0x1c9dc;
const SOURCE = 0x26200;
const DESTINATION = 0x26400;

function visibilitySetup(): OverlayHeapSetup
{
    $setup = new OverlayHeapSetup();
    $writes = [];
    foreach (VISIBILITY_LOGS as [, $log]) {
        array_push($writes, [$log - 4, 4, 0], [$log, 4, 0]);
    }
    $writes[] = [0x1c1c4, 4, 0];
    foreach ([0x1000, 0, 0, 0, 0xe00, 0x7ff, 0, 0xf801, 0xe00] as $index => $value) {
        $writes[] = [0x1d744 + 2 * $index, 2, $value];
    }
    $setup->apply($writes);

    return $setup;
}

function visibilityCase(string $name, int $routine, array $args, OverlayHeapSetup $setup): array
{
    $methods = [COLLECT_FAR => 'collect_far_objects', BUILD_VISIBLE => 'build_visible_object_list', TRANSFORM => 'transform_int3_vecs_asr_by_1d744'];

    return ['name' => $name, 'routine' => $routine, 'method' => $methods[$routine], 'args' => $args, 'writes' => $setup->writes()];
}

function farVisibilityCase(string $name, array $objects): array
{
    $setup = visibilitySetup();
    $writes = [];
    foreach ($objects as $index => $fields) {
        $writes[] = [OVERLAY_OBJECT_LIST + 4 * $index, 4, $setup->shape($index, 4, 1, $fields)];
    }
    $writes[] = [OVERLAY_OBJECT_COUNT, 4, count($objects)];
    $setup->apply($writes);

    return visibilityCase($name, COLLECT_FAR, [OVERLAY_OBJECT_LIST, OVERLAY_OBJECT_COUNT], $setup);
}

function visibleListCase(string $name, int $firstPass, array $objects): array
{
    $setup = visibilitySetup();
    $offsets = ['dist' => [0x10, 4], 'size' => [0x14, 4], 'detail' => [0x32, 2], 'b7' => [7, 1], 'flags' => [4, 4]];
    $writes = [];
    foreach ($objects as $index => [$fields, $point]) {
        $object = OVERLAY_OBJECTS + 0x80 * $index;
        foreach ($fields as $field => $value) {
            [$offset, $width] = $offsets[$field];
            $writes[] = [$object + $offset, $width, $value];
        }
        $writes[] = [VISIBLE_LIST + 4 * $index, 4, $object];
        foreach ($point as $axis => $value) {
            $writes[] = [VISIBLE_POSITIONS + 12 * $index + 4 * $axis, 4, $value];
        }
    }
    array_push($writes, [0x1c1d4, 4, count($objects)], [0x1c1d0, 4, count($objects)], [0x1c1c0, 2, $firstPass]);
    $setup->apply($writes);

    return visibilityCase($name, BUILD_VISIBLE, [], $setup);
}

function visibleTransformCase(string $name, int $count, int $shift): array
{
    $setup = visibilitySetup();
    $writes = [];
    for ($index = 0; $index < 24; ++$index) {
        $writes[] = [SOURCE + 4 * $index, 4, $index * 12345 - 70000];
    }
    $setup->apply($writes);

    return visibilityCase($name, TRANSFORM, [$count, SOURCE, DESTINATION, $shift], $setup);
}

function visibilityCases(): iterable
{
    yield farVisibilityCase('far: overlap list, active / passive scans, kept and dropped', [
        ['range' => 900000, 'dist' => 100000, 'size' => 40000, 'x' => 101000, 'y' => 3500, 'z' => -41000, 'flags' => 0x8000],
        ['range' => 900000, 'dist' => 110000, 'size' => 30000, 'flags' => 0x2000],
        ['range' => 900000, 'dist' => 120000, 'size' => 30000, 'flags' => 0x100000],
        ['range' => 900000, 'dist' => 125000, 'size' => 30000, 'flags' => 0x840],
        ['range' => 900000, 'dist' => 130000, 'size' => 5000, 'b7' => 0x40],
        ['range' => 900000, 'dist' => 500000, 'size' => 1000, 'flags' => 0x2000],
        ['range' => 900000, 'dist' => 135000, 'size' => 20000, 'flags' => 0x102000],
        ['range' => 100000, 'dist' => 110000, 'size' => 1000],
        ['range' => 10000, 'dist' => 10000 + 0x19c80, 'size' => 1000, 'seen' => OVERLAY_FIXTURE_FRAME - 10, 'b1' => 1, 'b2' => 1],
        ['range' => 10000, 'dist' => 10000 + 0x19c80, 'size' => 1000, 'seen' => 0, 'b1' => 1, 'b2' => 1],
    ]);
    yield farVisibilityCase('far: empty list', []);
    $objects = [
        [['dist' => 1000, 'size' => 2000], [100, 50, -300]],
        [['dist' => 50000, 'size' => 1000, 'detail' => 2], [40, 30, 2000]],
        [['dist' => 50000, 'size' => 1000, 'detail' => 2], [40, 30, -2000]],
        [['dist' => 50000, 'size' => 100, 'detail' => 0], [5000, 30, 1000]],
        [['dist' => 50000, 'size' => 100, 'detail' => 0, 'b7' => 4], [0, 0, 0]],
        [['dist' => 50000, 'size' => 800, 'detail' => 1], [300, 1200, 900]],
    ];
    yield visibleListCase('visible: inside, in front, behind, off to the side, no point, tall', 3, $objects);
    yield visibleListCase('visible: all in the far pass', 0, $objects);
    yield visibleTransformCase('transform 8 vectors, shift 2', 8, 2);
    yield visibleTransformCase('transform none', 0, 0);
}

try {
    $output = overlayFixtureOutput($argv, 'visibility');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(visibilityCases(), callLogs: VISIBILITY_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
