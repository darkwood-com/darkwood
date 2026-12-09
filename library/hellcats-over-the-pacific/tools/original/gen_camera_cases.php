<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const CAMERA_CONTROLLER = 0x24000;
const CAMERA_OBJECT = 0x24800;
const CAMERA_RECORD = 0x24900;
const COPY_POSE = 0x737a;
const BEHIND = 0x8880;
const TURN = 0x8a9e;

function cameraCase(string $name, int $routine, array $arguments, array $extra = []): array
{
    $writes = [];
    foreach ([CAMERA_CONTROLLER => 0x700, CAMERA_OBJECT => 0x80, CAMERA_RECORD => 0x80] as $base => $count) {
        for ($offset = 0; $offset < $count; $offset += 4) {
            $writes[] = [$base + $offset, 4, 0];
        }
    }
    $method = match ($routine) {
        COPY_POSE => 'copy_player_pose_to_camera',
        BEHIND => 'place_camera_behind_object',
        TURN => 'turn_camera_toward_point',
    };

    return [
        'name' => $name, 'routine' => $routine, 'method' => $method, 'args' => $arguments,
        'writes' => [...$writes, [0x1b738, 4, CAMERA_CONTROLLER], [CAMERA_CONTROLLER, 4, CAMERA_OBJECT],
            [CAMERA_CONTROLLER + 4, 4, CAMERA_RECORD], [0x1d838, 4, 100000], [0x1d834, 4, 5000],
            [0x1d830, 4, -40000 & 0xffffffff], [0x24d1a, 2, 0x0200], [0x24d18, 2, 0x3f00],
            [0x1d80c, 2, 0x1234], [0x1d808, 4, 0x5678], ...$extra],
    ];
}

function cameraPosition(int $x, int $y, int $z): array
{
    return [[CAMERA_OBJECT + 0x18, 4, $x], [CAMERA_OBJECT + 0x1c, 4, $y], [CAMERA_OBJECT + 0x20, 4, $z & 0xffffffff]];
}

function cameraCases(): iterable
{
    yield cameraCase('copy pose: angles negated, angle4 from the type record', COPY_POSE, [], [
        ...cameraPosition(1234, 5678, 0xfffff000),
        [CAMERA_CONTROLLER + 0x20, 2, 0x0100], [CAMERA_CONTROLLER + 0x22, 2, 0x3000],
        [CAMERA_CONTROLLER + 0x24, 2, 0], [CAMERA_RECORD + 0x44, 2, 0x0050], [CAMERA_CONTROLLER + 0x626, 2, 0x0120],
    ]);
    yield cameraCase('behind: away from the point', BEHIND, [CAMERA_OBJECT, 0, 0, 0, 3], cameraPosition(20000, 3000, -15000));
    yield cameraCase('behind: on the point (zero length)', BEHIND, [CAMERA_OBJECT, 700, 800, 900, 0], cameraPosition(700, 800, 900));
    yield cameraCase('behind: clamped to height 0xfa', BEHIND, [CAMERA_OBJECT, 0, 9000, 0, 2], cameraPosition(100, 50, 100));
    yield cameraCase('turn: small change, a quarter of the way', TURN, [100500, 5100, -38000 & 0xffffffff], [[0x24d1a, 2, 0x3f80], [0x24d18, 2, 0x0050]]);
    yield cameraCase('turn: large heading change snaps', TURN, [60000, 5000, -60000 & 0xffffffff]);
    yield cameraCase('turn: large pitch change snaps', TURN, [100100, 90000, -39900 & 0xffffffff]);
    yield cameraCase('turn: wrap across 0', TURN, [99000, 4900, -35000 & 0xffffffff], [[0x24d18, 2, 0x3ff0], [0x24d1a, 2, 0x0001]]);
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_camera_cases.php [OUTPUT.json]\n";
        exit(0);
    }
    if ($argc > 2) {
        throw new \InvalidArgumentException('Specify at most one output file.');
    }
    $fixture = overlayFixtures(cameraCases());
    $output = $argv[1] ?? dirname(__DIR__, 2).'/godot/tests/original/port/fixtures/camera_cases.json';
    writeOverlayFixture($fixture, $output);
    foreach ($fixture['cases'] as $case) {
        printf("%s: %d bytes changed\n", $case['name'], count($case['changes']));
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
