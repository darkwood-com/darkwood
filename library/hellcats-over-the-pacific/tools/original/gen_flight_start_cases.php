<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_heap_setup.php';

const FLIGHT_START_ROUTINES = [
    0x41f0 => 'refresh_object_colours_for_depth',
    0x72f0 => 'begin_flight_for_rank',
    0x921e => 'apply_player_mouse_controls',
];
const FLIGHT_START_WORLD = 0x27000;
const FLIGHT_START_PATTERNS = 0x27300;
const FLIGHT_START_TEMPLATE = 0x27600;
const FLIGHT_START_TABLE = 0x27680;
const FLIGHT_START_DESCS = 0x27700;
const FLIGHT_START_OBJS = 0x28000;
const FLIGHT_START_FACES = 0x28800;
const FLIGHT_START_CTLS = 0x29000;
const FLIGHT_START_DEFS = 0x29400;
const FLIGHT_START_PLAYER = 0x29800;
const FLIGHT_START_PLAYER_OBJ = 0x29900;
const FLIGHT_START_TARGET = 0x29a00;
const FLIGHT_START_TARGET_OBJ = 0x29b00;
const FLIGHT_START_STACK = [STACK_TOP - 0x1000, STACK_TOP + 0x40];

function flightStartWorld(OverlayHeapSetup $setup, int $depth, int $multi = 0): void
{
    $setup->apply(clearedFixtureBuffers([FLIGHT_START_WORLD => 0x800, FLIGHT_START_OBJS => 0x1c00, 0x1d96c => 0x100]));
    foreach ([
        [0x1b5a0, 4, FLIGHT_START_WORLD],
        [0x1b826, 2, $depth],
        [FLIGHT_START_WORLD + 0x88, 4, FLIGHT_START_PATTERNS],
        [FLIGHT_START_WORLD + 0x8c, 4, FLIGHT_START_DESCS - 0x100],
        [FLIGHT_START_WORLD + 0xb4, 2, $multi],
        [FLIGHT_START_WORLD + 0x34, 4, FLIGHT_START_PATTERNS + 0x200],
        [0x1d85a, 2, 1],
        [FLIGHT_START_WORLD + 0xaa, 2, 0],
        [FLIGHT_START_TEMPLATE + 0x28, 4, FLIGHT_START_TABLE],
        [FLIGHT_START_TABLE + 0x2e, 4, 0x100],
        [0x1b18c, 4, -0x7fffffff],
        [0x1da7c, 4, 0],
    ] as [$addr, $size, $v]) {
        $setup->write($addr, $size, $v);
    }
    for ($k = 0; $k < 16; ++$k) {
        $setup->write(0x1b190 + 4 * $k, 4, 0x2000 * $k);
    }
    for ($k = 0; $k < 0xc8; ++$k) {
        $setup->write(FLIGHT_START_PATTERNS + 2 * $k, 2, $k * 0x1111 & 0xffff);
    }
    for ($n = 1; $n < 4; ++$n) {
        $setup->write(FLIGHT_START_WORLD + 0x16 * $n + 0x1e, 4, FLIGHT_START_DESCS + 0x40 + 0x10 * $n);
    }
}

function flightStartObj(OverlayHeapSetup $setup, int $k, int $kind = 2, int $b6 = 0, ?int $ctlType = null, int $faces = 0): int
{
    [$o, $face] = [FLIGHT_START_OBJS + 0x80 * $k, FLIGHT_START_FACES + 0x40 * $k];
    $dist = 0x5000 + 0x900 * $k;
    foreach ([
        [0, 1, $kind],
        [6, 1, $b6],
        [0x10, 4, $dist],
        [0x30, 2, intdiv($dist, 0x2000) + 1],
        [0x24, 4, FLIGHT_START_TEMPLATE],
        [0x3a, 2, $faces],
        [0x48, 4, $face],
        [0x44, 4, $face + 0x20],
        [$face + 0xf - $o, 1, 3],
    ] as [$off, $size, $v]) {
        $setup->write($o + $off, $size, $v);
    }
    if ($ctlType !== null) {
        [$ctl, $d] = [FLIGHT_START_CTLS + 0x20 * $k, FLIGHT_START_DEFS + 0x20 * $k];
        $setup->write($o + 8, 4, $ctl);
        $setup->write($ctl + 4, 4, $d);
        $setup->write($d, 2, $ctlType);
    }

    return $o;
}

function flightStartRefreshCase(string $name, int $depth): array
{
    $setup = new OverlayHeapSetup();
    $setup->write(OVERLAY_HEAP_BLOCK, 4, 0x1c00);
    flightStartWorld($setup, $depth);
    $setup->write(0x1da70, 4, 0);
    $setup->write(0x1da74, 4, 0);
    $setup->write(0x1da78, 4, 0);
    if ($depth === 8) {
        $setup->write(0x1da7c, 4, 0x2a000);
        for ($a = 0x2a000; $a < 0x2a400; $a += 4) {
            $setup->write($a, 4, 0xffffffff);
        }
    }
    foreach ([[0x1bdb4, 0], [0x1bdac, 1], [0x1bdb0, 2], [0x1bda4, 3]] as [$addr, $k]) {
        $setup->write($addr, 4, flightStartObj($setup, $k, kind: $k !== 2 ? 2 : 3));
    }
    $setup->write(0x1c1e0, 4, 2);
    $setup->write(0x1d4a4, 4, flightStartObj($setup, 4));
    $setup->write(0x1d4a8, 4, flightStartObj($setup, 5, kind: 3, b6: 0x10, faces: 2));
    $setup->write(0x1b734, 4, 3);
    $setup->write(0x1b5a4, 4, flightStartObj($setup, 6, ctlType: 2));
    $setup->write(0x1b5a8, 4, flightStartObj($setup, 7, kind: 3, ctlType: 3, faces: 2));
    $setup->write(0x1b5ac, 4, flightStartObj($setup, 8));

    return ['name' => $name, 'routine' => 0x41f0, 'method' => FLIGHT_START_ROUTINES[0x41f0], 'args' => [], 'writes' => $setup->writes()];
}

function flightStartFlightCase(string $name, int $rank, int $a4, bool $depth1, int $hostValid): array
{
    $setup = new OverlayHeapSetup();
    $setup->write(OVERLAY_HEAP_BLOCK, 4, 0x1c00);
    flightStartWorld($setup, $depth1 ? 1 : 8);
    foreach ([
        [FLIGHT_START_WORLD + 0xa4, 2, $a4],
        [FLIGHT_START_WORLD + 0xe, 2, $depth1 ? 1 : 8],
        [0x1b738, 4, FLIGHT_START_PLAYER],
        [0x1b2b4, 2, 30],
        [0x1b2b6, 2, 20],
        [0x1b2b8, 2, 10],
        [0x24d34, 2, $hostValid],
        [FLIGHT_START_WORLD + 0x33e, 2, 123],
        [FLIGHT_START_WORLD + 0x340, 2, 45],
        [0x24d2c, 2, 7],
        [0x24d2e, 2, 7],
        [0x1b858, 2, 0x40],
        [0x1c1e0, 4, 0],
        [0x1b734, 4, 0],
    ] as [$addr, $size, $v]) {
        $setup->write($addr, $size, $v);
    }
    foreach ([[0x1bdb4, 0], [0x1bdac, 1], [0x1bdb0, 2], [0x1bda4, 3]] as [$addr, $k]) {
        $setup->write($addr, 4, flightStartObj($setup, $k, kind: 3));
    }

    return ['name' => $name, 'routine' => 0x72f0, 'method' => FLIGHT_START_ROUTINES[0x72f0], 'args' => [$rank], 'writes' => $setup->writes()];
}

function flightStartMouseCase(string $name, int $x, int $y, int $locked = 0, int $auto = 0, int $rudder = 0): array
{
    $setup = new OverlayHeapSetup();
    flightStartWorld($setup, 8);
    foreach ([
        [0x1b738, 4, FLIGHT_START_PLAYER],
        [FLIGHT_START_PLAYER, 4, FLIGHT_START_PLAYER_OBJ],
        [FLIGHT_START_PLAYER + 0x685, 1, $locked],
        [0x1b872, 2, $auto],
        [0x1b888, 4, $auto ? FLIGHT_START_TARGET : 0],
        [FLIGHT_START_TARGET, 4, FLIGHT_START_TARGET_OBJ],
        [FLIGHT_START_TARGET_OBJ + 0x18, 4, 5000],
        [FLIGHT_START_TARGET_OBJ + 0x1c, 4, 800],
        [FLIGHT_START_TARGET_OBJ + 0x20, 4, -3000],
        [FLIGHT_START_PLAYER_OBJ + 0x18, 4, 100],
        [FLIGHT_START_PLAYER_OBJ + 0x1c, 4, 600],
        [FLIGHT_START_PLAYER_OBJ + 0x20, 4, 200],
        [FLIGHT_START_WORLD + 0x33e, 2, $x],
        [FLIGHT_START_WORLD + 0x340, 2, $y],
        [0x20b2a, 2, 160],
        [0x20b2c, 2, 100],
        [0x1b858, 2, $rudder],
    ] as [$addr, $size, $v]) {
        $setup->write($addr, $size, $v);
    }

    return ['name' => $name, 'routine' => 0x921e, 'method' => FLIGHT_START_ROUTINES[0x921e], 'args' => [], 'writes' => $setup->writes()];
}

function flightStartBuild(): array
{
    return [
        flightStartRefreshCase('refresh at depth 8: owner table cleared, shapes recoloured', 8),
        flightStartRefreshCase('refresh at depth 4: colour state rebuilt', 4),
        flightStartRefreshCase('refresh at depth 1: patterns', 1),
        flightStartFlightCase('flight rank 0, AI handler set', 0, 0, false, 0),
        flightStartFlightCase('flight rank 2, handler kept, host words copied', 2, 1, false, 1),
        flightStartFlightCase('flight rank 1 at depth 1: objects refreshed', 1, 0, true, 0),
        flightStartMouseCase('mouse: centre', 160, 100),
        flightStartMouseCase('mouse: top left, rudder', 3, 7, rudder: 0x40),
        flightStartMouseCase('mouse: bottom right', 319, 199, rudder: -0x40),
        flightStartMouseCase('mouse: controls locked', 50, 50, locked: 1),
        flightStartMouseCase('auto mode: steer toward the designated aircraft', 200, 20, auto: 1),
    ];
}

try {
    $output = overlayFixtureOutput($argv, 'flight_start');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(flightStartBuild(), stackGuard: FLIGHT_START_STACK);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
