<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const COCKPIT_WORLD = 0x27000;
const COCKPIT_PLAYER = 0x27400;
const COCKPIT_PLANE = 0x27c00;
const COCKPIT_AIRCRAFT_TYPE = 0x27d00;
const COCKPIT_HOST_LINE = 0x30000;
const GAUGE_LOGS = [[COCKPIT_HOST_LINE, 0x38004, 5], [0x30100, 0x38404, 8], [0x30200, 0x38c04, 7],
    [0x30300, 0x39404, 3], [0x30400, 0x39804, 2, 0, 2]];

/** Store signed inputs with the original fixture's unsigned word representation. */
function cockpitWrites(array $writes): array
{
    return array_map(
        static fn (array $write): array => [$write[0], $write[1], $write[2] & ((1 << (8 * $write[1])) - 1)],
        $writes
    );
}

function gaugeBase(int $drawn, int $hostLine): array
{
    $world = COCKPIT_WORLD;
    $player = COCKPIT_PLAYER;
    $type = COCKPIT_AIRCRAFT_TYPE;
    $writes = [
        ...clearedFixtureBuffers([$world => 0x300, $player => 0x700, 0x38000 => 0x1c00, 0x25f4a => 0xb6]),
        ...cockpitWrites([
            [0x1b5a0, 4, $world], [0x1b738, 4, $player], [$player, 4, COCKPIT_PLANE], [$player + 4, 4, $type],
            [$world + 0x9e, 2, $hostLine], [$world + 0x272, 4, COCKPIT_HOST_LINE], [$world + 0x29e, 4, 0x30300],
            [$world + 0x28e, 4, 0x30400], [0x1da98, 4, 0x30100], [0x1da9c, 4, 0x30200], [0x25ffc, 2, $drawn],
            [$world + 0xe4, 2, -3], [$world + 6, 4, 0x12345678], [$world + 0x10, 2, 0x140], [$world + 0xdc, 4, 0x50000],
            [0x1bd7c, 4, 0x1000], [$world + 0xe0, 2, 0x7f], [$world + 0x1fc, 2, 0x11], [$world + 0x200, 2, 0x22],
            [$world + 0x202, 4, 0x00500060], [$world + 0x206, 4, 0x00a00070], [$world + 0x20a, 2, 5],
            [$world + 0x20c, 2, 9], [$type + 0x1c, 2, 0x3d],
        ]),
    ];
    $dials = [0xf0, 0x100, 0x120, 0x130, 0x140, 0x150, 0x20e, 0x214, 0x21a, 0x220, 0x226, 0x22c, 0x232];
    foreach ($dials as $index => $offset) {
        $address = $world + $offset;
        array_push($writes, [$address, 2, 40 + 30 * $index], [$address + 2, 2, 300 - 7 * $index], [$address + 4, 2, 18 + 3 * $index]);
    }

    return $writes;
}
