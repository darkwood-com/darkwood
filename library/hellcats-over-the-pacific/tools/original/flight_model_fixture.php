<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const FLIGHT_MODEL_WORLD = 0x23000;
const FLIGHT_MODEL_CTL = 0x24000;
const FLIGHT_MODEL_OBJ = 0x24800;
const FLIGHT_MODEL_REC_KEY1 = 0x1a790;

function flightModelBaseWrites(bool $player): array
{
    $w = clearedFixtureBuffers([FLIGHT_MODEL_WORLD => 0x400, FLIGHT_MODEL_CTL => 0x700, FLIGHT_MODEL_OBJ => 0x80]);
    foreach ([
        [0x1b5a0, 4, FLIGHT_MODEL_WORLD], [0x1b738, 4, $player ? FLIGHT_MODEL_CTL : 0], [0x1b888, 4, 0], [0x1b870, 2, 0],
        [0x1d858, 2, 1], [0x1b850, 2, 0], [0x1b854, 2, 0], [0x1b856, 2, 0], [0x1b858, 2, 0], [0x1b868, 2, 0], [0x1bc80, 4, 0],
        [0x1bc84, 2, 0], [FLIGHT_MODEL_CTL, 4, FLIGHT_MODEL_OBJ], [FLIGHT_MODEL_CTL + 4, 4, FLIGHT_MODEL_REC_KEY1],
        [FLIGHT_MODEL_OBJ + 8, 4, FLIGHT_MODEL_CTL], [FLIGHT_MODEL_CTL + 0x67d, 1, 23], [FLIGHT_MODEL_CTL + 0x67e, 1, 23],
        [FLIGHT_MODEL_CTL + 0x634, 2, 342], [FLIGHT_MODEL_CTL + 0x682, 2, 0x2a3],
    ] as [$addr, $size, $value]) {
        $w[] = [$addr, $size, $value];
    }
    return $w;
}
