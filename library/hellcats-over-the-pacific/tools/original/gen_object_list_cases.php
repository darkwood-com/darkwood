<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';

const OBJECT_LIST_COPY_VERTS = 0x1be4;
const OBJECT_LIST_DEACTIVATE = 0x52bc;
const OBJECT_LIST_COLLECT_NEAR = 0x53d8;
const OBJECT_LIST_METHODS = [
    OBJECT_LIST_COPY_VERTS => 'copy_object_vertex_buffer',
    OBJECT_LIST_DEACTIVATE => 'deactivate_object',
    OBJECT_LIST_COLLECT_NEAR => 'collect_near_objects',
];

function objectListCopyCase(string $name, int $verts, int $faces): array
{
    $setup = new OverlayHeapSetup();
    $obj = $setup->shape(0, max($verts, 1), max($faces, 1));
    $setup->write($obj + 0x3a, 2, $faces);
    $setup->write($obj + 0x36, 2, $verts - $faces);

    return [
        'name' => $name,
        'routine' => OBJECT_LIST_COPY_VERTS,
        'method' => OBJECT_LIST_METHODS[OBJECT_LIST_COPY_VERTS],
        'args' => [$obj],
        'writes' => $setup->writes(),
    ];
}

function objectListDeactivateCase(string $name, callable $build): array
{
    $setup = new OverlayHeapSetup();
    $obj = $build($setup);

    return [
        'name' => $name,
        'routine' => OBJECT_LIST_DEACTIVATE,
        'method' => OBJECT_LIST_METHODS[OBJECT_LIST_DEACTIVATE],
        'args' => [$obj],
        'writes' => $setup->writes(),
    ];
}

function objectListCollectCase(string $name, callable $build): array
{
    $setup = new OverlayHeapSetup();
    $objs = $build($setup);
    foreach ($objs as $k => $obj) {
        $setup->write(OVERLAY_OBJECT_LIST + 4 * $k, 4, $obj);
    }
    $setup->write(OVERLAY_OBJECT_COUNT, 4, count($objs));

    return [
        'name' => $name,
        'routine' => OBJECT_LIST_COLLECT_NEAR,
        'method' => OBJECT_LIST_METHODS[OBJECT_LIST_COLLECT_NEAR],
        'args' => [OVERLAY_OBJECT_LIST, OVERLAY_OBJECT_COUNT],
        'writes' => $setup->writes(),
    ];
}

function objectListNearMix(OverlayHeapSetup $setup): array
{
    return [
        $setup->shape(0, 4, 2, ['range' => 50000, 'dist' => 20000, 'size' => 3000, 'x' => 101000, 'y' => 3500, 'z' => -41000]),
        $setup->shape(1, 4, 2, ['range' => 50000, 'dist' => 30000, 'size' => 200000, 'x' => 90000, 'y' => 0, 'z' => -30000, 'shift' => 1]),
        $setup->shape(2, 4, 2, ['range' => 50000, 'dist' => 20000, 'flags' => 0x40]),
        $setup->shape(3, 4, 2, ['range' => 50000, 'dist' => 20000, 'flags' => 4, 'size' => 100]),
        $setup->shape(4, 4, 2, ['range' => 10000, 'dist' => 60000]),
        $setup->shape(5, 4, 2, ['range' => 10000, 'dist' => 10000 + 0x19c80, 'seen' => OVERLAY_FIXTURE_FRAME - 0x4b, 'b1' => 1, 'b2' => 1]),
        $setup->shape(6, 4, 2, ['range' => 10000, 'dist' => 10000 + 0x19c80, 'seen' => 0, 'b1' => 1, 'b2' => 1]),
        $setup->shape(7, 4, 2, ['range' => 50000, 'dist' => 20000, 'b7' => 2, 'seen' => OVERLAY_FIXTURE_FRAME - 200, 'b1' => 1, 'b2' => 1]),
    ];
}

function objectListCases(): array
{
    return [
        objectListCopyCase('copy vertices: 5 + 3', 8, 3),
        objectListCopyCase('copy vertices: one', 1, 1),
        objectListCopyCase('copy vertices: none (0)', 0, 0),
        objectListDeactivateCase('deactivate shape: buffers and faces freed, controller unlinked',
            static fn (OverlayHeapSetup $setup): int => $setup->shape(0, 6, 3, ['b1' => 4, 'b2' => 4])),
        objectListDeactivateCase('deactivate shape with bytes +1 != +2 (cleanup)',
            static fn (OverlayHeapSetup $setup): int => $setup->shape(0, 4, 2, ['b1' => 4, 'b2' => 5, 'flags' => 0x80000])),
        objectListDeactivateCase('deactivate shape without a controller', static function (OverlayHeapSetup $setup): int {
            $setup->write(OVERLAY_OBJECTS + 8, 4, 0);

            return $setup->shape(0, 4, 1);
        }),
        objectListDeactivateCase('deactivate group: children marked and unlinked',
            static fn (OverlayHeapSetup $setup): int => $setup->group(3, [
                $setup->shape(0, 4, 1, ['refs' => 3]), $setup->shape(1, 4, 1, ['refs' => 1]), $setup->shape(2, 4, 1),
            ])),
        objectListDeactivateCase('deactivate a kind 4 object: nothing', static function (OverlayHeapSetup $setup): int {
            $setup->write(OVERLAY_OBJECTS, 1, 4);

            return OVERLAY_OBJECTS;
        }),
        objectListCollectCase('collect near: visible, detail, far, recent, retired and hidden', objectListNearMix(...)),
        objectListCollectCase('collect near: empty list', static fn (OverlayHeapSetup $setup): array => []),
    ];
}

try {
    $output = overlayFixtureOutput($argv, 'object_list');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(objectListCases());
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
