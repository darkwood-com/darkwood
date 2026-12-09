<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/object_transform_fixture.php';

const RENDER_OUTPUT = 0x30100;
const RENDER_COPIES = 0x28000;
const RENDER_PARENT = 0x28f00;
const RENDER_UNLINKED = 0x28f80;

function renderObjectsCase(string $name, array $objects, int $split, int $view = 0, int $firstPass = 0, int $viewFlag = 0): array
{
    $writes = [
        ...objectTransformWrites(),
        ...clearedFixtureBuffers([RENDER_COPIES => 0x1000, 0x25d2c => 0x84, 0x25b28 => 0x44, 0x38200 => 0x400, 0x1c9dc => 0x40]),
    ];
    // Keep the last write at each address, in first-occurrence order, just as in the object template.
    $template = [];
    foreach ($writes as [$address, $size, $value]) {
        if ($address >= TRANSFORM_OBJECT && $address < TRANSFORM_OBJECT + 0x80) {
            $template[$address - TRANSFORM_OBJECT] = [$size, $value];
        }
    }
    $extra = [
        [0x20ab4, 4, RENDER_OUTPUT], [0x38200, 4, 1], [0x1d858, 2, $view], [0x1d856, 2, $viewFlag],
        [0x1bdb8, 4, $split], [0x1c1d4, 4, count($objects)], [0x1c1c0, 2, $firstPass], [0x1bda4, 4, TRANSFORM_OBJECT],
        [RENDER_PARENT + 2, 2, 0x55], [RENDER_UNLINKED, 4, 0], [RENDER_UNLINKED + 4, 4, TRANSFORM_CONTROLLER + 0x100],
    ];
    for ($index = 0; $index < 5; ++$index) {
        $address = TRANSFORM_FACES + 32 * $index;
        array_push($extra, [$address + 0x10, 1, 0xff], [$address + 0x11, 1, 0xff],
            [$address + 0x12, 1, $index < 4 ? $index + 1 : 0xff], [$address + 0x1c, 4, 0x7fff]);
    }
    foreach ($objects as $index => $object) {
        $address = RENDER_COPIES + 0x100 * $index;
        foreach ($template as $offset => [$size, $value]) {
            $extra[] = [$address + $offset, $size, $value];
        }
        array_push($extra,
            [$address + 6, 1, $object['b6'] ?? 0], [$address + 7, 1, $object['b7'] ?? 0],
            [$address + 0x2c, 4, ($object['child'] ?? false) ? RENDER_PARENT : 0],
            [$address + 0x10, 4, $object['dist'] ?? 0x5000], [$address + 0x14, 4, $object['range'] ?? 0x1000],
            [$address + 8, 4, ($object['dead'] ?? false) ? RENDER_UNLINKED : TRANSFORM_CONTROLLER],
            [0x1c9dc + 4 * $index, 4, $address]);
    }

    return ['name' => $name, 'routine' => 0xac52, 'method' => 'render_visible_objects', 'args' => [], 'writes' => [...$writes, ...$extra]];
}

try {
    $output = overlayFixtureOutput($argv, 'render_objects');
    if ($output === null) {
        exit(0);
    }
    $plain = [];
    $bsp = ['b7' => 0x20];
    $near = ['dist' => 0x800, 'range' => 0x9000];
    $fixture = overlayFixtures([
        renderObjectsCase('one pre-transformed, two plain', [$plain, $plain, $bsp], split: 1),
        renderObjectsCase('view 1: near objects, cockpit object last', [$near, $near + $bsp, $plain], split: 0, view: 1, firstPass: 5),
        renderObjectsCase("deferred child drawn with its parent's order", [$plain, ['child' => true], $bsp], split: 0),
        renderObjectsCase('parts sorted, then faces unnumbered', [['b6' => 2], $plain], split: 0),
        renderObjectsCase('unlinked controller skipped, sort request carried to the next', [['b6' => 2, 'dead' => true], $plain], split: 0),
        renderObjectsCase('view 1 with view_flag_d856: no near mode', [$near, $near], split: 0, view: 1, firstPass: 5, viewFlag: 1),
        renderObjectsCase('near threshold below the count', [$near, $near, $near], split: 0, view: 1, firstPass: 1),
    ], callLogs: [...TRANSFORM_CALL_LOGS, [RENDER_OUTPUT, 0x38204, 1]], stackGuard: [STACK_TOP - 0x1000, STACK_TOP + 0x40]);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
