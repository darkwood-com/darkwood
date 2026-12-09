<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const FLIGHT_INPUT_ROUTINE = 0x73ea;
const FLIGHT_INPUT_STACK_GUARD = [STACK_TOP - 0x1000, STACK_TOP + 0x40];
const FLIGHT_INPUT_PLAY = 0x30000;
const FLIGHT_INPUT_IS_PLAYING = 0x30100;
const FLIGHT_INPUT_STOP1 = 0x30200;
const FLIGHT_INPUT_STOP = 0x30300;
const FLIGHT_INPUT_CALL_LOGS = [
    [FLIGHT_INPUT_PLAY, 0x38004, 6], [FLIGHT_INPUT_IS_PLAYING, 0x38404, 1], [FLIGHT_INPUT_STOP1, 0x38804, 1],
    [FLIGHT_INPUT_STOP, 0x38c04, 1],
];
const FLIGHT_INPUT_WORLD = 0x27000;
const FLIGHT_INPUT_PLAYER = 0x28000;
const FLIGHT_INPUT_OBJ = 0x28800;
const FLIGHT_INPUT_DEF = 0x28900;
const FLIGHT_INPUT_TARGET = 0x29000;
const FLIGHT_INPUT_TOBJ = 0x29800;
const FLIGHT_INPUT_TDEF = 0x29900;
const FLIGHT_INPUT_FAC = 0x29a00;
const FLIGHT_INPUT_FCTL = 0x29a80;
const FLIGHT_INPUT_FDEF = 0x29ac0;
const FLIGHT_INPUT_ROWS = 0x2a000;
const FLIGHT_INPUT_FRAME = 1000;
const FLIGHT_INPUT_SLEW = 0xf7f0;
const FLIGHT_INPUT_NORMAL = 0xe772;
const FLIGHT_INPUT_RNG_NEXT = 0x11544;
const FLIGHT_INPUT_DOWN = 3;
const FLIGHT_INPUT_UP = 4;
const FLIGHT_INPUT_SLEWING = [[FLIGHT_INPUT_PLAYER + 0x32, 4, FLIGHT_INPUT_SLEW]];
const FLIGHT_INPUT_STEER = [[0x24d34, 2, 1], [0x24d32, 2, 0x40], [0x24d30, 2, 0x28]];
const FLIGHT_INPUT_STOPPED = [[FLIGHT_INPUT_PLAYER + 0x62a, 4, 0], [FLIGHT_INPUT_PLAYER + 0x66a, 4, 0]];

function flightInputCase(
    string $name, int $key = 0, int $event = 0, int $view = 1, int $playing = 0, bool $target = true, bool $ground = false,
    int $facility = 0, array $extra = [],
): array
{
    $w = clearedFixtureBuffers([
        FLIGHT_INPUT_WORLD => 0x400, FLIGHT_INPUT_PLAYER => 0x2400, 0x38000 => 0x1000, 0x1bdbc => 0x400, 0x1b5a4 => 0x20,
        0x1c25c => 0x20, 0x260ec => 0x184, 0x20afc => 0x34, 0x24cf4 => 0x44,
    ]);
    array_push($w, [0x38404 - 4, 4, $playing]);
    $vals = [
        [0x1b5a0, 4, FLIGHT_INPUT_WORLD], [FLIGHT_INPUT_WORLD + 0x25e, 4, 0], [FLIGHT_INPUT_WORLD + 0x2aa, 4, FLIGHT_INPUT_PLAY],
        [FLIGHT_INPUT_WORLD + 0x2b6, 4, FLIGHT_INPUT_IS_PLAYING], [FLIGHT_INPUT_WORLD + 0x2ba, 4, FLIGHT_INPUT_STOP1],
        [FLIGHT_INPUT_WORLD + 0x2be, 4, FLIGHT_INPUT_STOP], [FLIGHT_INPUT_WORLD + 0x33e, 2, 0x40],
        [FLIGHT_INPUT_WORLD + 0x340, 2, 0x28], [0x1b738, 4, FLIGHT_INPUT_PLAYER], [0x1b888, 4, $target ? FLIGHT_INPUT_TARGET : 0],
        [0x1d858, 2, $view], [0x1b870, 2, 0], [0x1b86e, 2, 0], [0x1b86c, 2, 0], [0x1b87c, 4, 0], [0x1b884, 4, 0], [0x1b874, 2, 0],
        [0x1b872, 2, 0], [0x1b858, 2, 0], [0x1b868, 2, 0], [0x1b86a, 2, 0], [0x1b73c, 2, 0], [0x1d856, 2, 0],
        [0x1b838, 4, FLIGHT_INPUT_FRAME], [0x1c1cc, 4, 0], [0x1c1c8, 4, 0], [0x1c1e0, 4, 0], [0x1b734, 4, $facility ? 1 : 0],
        [0x1b828, 2, 8], [0x1b82a, 2, 0x40], [0x1daa0, 2, 0x55], [0x1b778, 4, FLIGHT_INPUT_ROWS],
        [0x1b77c, 4, FLIGHT_INPUT_ROWS + 0x100], [0x1b780, 4, FLIGHT_INPUT_ROWS + 0x200], [0x20ae2, 2, 0], [0x20b2a, 2, 0x40],
        [0x20b2c, 2, 0x28], [0x20b28, 2, 256], [0x20b26, 2, 200], [0x20b14, 2, 256], [0x20afc, 2, 200], [0x1d804, 4, 0],
        [0x1d800, 4, 0], [0x1d838, 4, 0], [0x1d834, 4, 0], [0x1d830, 4, 0], [0x1b880, 4, 0], [0x1b87a, 2, 0], [0x1d81c, 4, 30],
        [0x1d818, 4, -5], [0x1d814, 4, 40], [0x24d28, 4, 99500], [0x24d24, 4, 3100], [0x24d20, 4, -40100],
    ];
    array_push($vals, ...array_map(static fn (int $i) => [0x260ee + 0x18 * $i + 0x14, 4, 0x7fffffff], range(0, 16 - 1)));
    // The player: object, definition, attitude, a pose ring of 75 entries (+0x36, 0x14 each).
    array_push(
        $vals, [FLIGHT_INPUT_PLAYER, 4, FLIGHT_INPUT_OBJ], [FLIGHT_INPUT_PLAYER + 4, 4, FLIGHT_INPUT_DEF],
        [FLIGHT_INPUT_OBJ + 8, 4, FLIGHT_INPUT_PLAYER], [FLIGHT_INPUT_OBJ + 0x18, 4, 100000], [FLIGHT_INPUT_OBJ + 0x1c, 4, 3000],
        [FLIGHT_INPUT_OBJ + 0x20, 4, -40000], [FLIGHT_INPUT_OBJ + 0x14, 4, 0x200], [FLIGHT_INPUT_PLAYER + 0x20, 2, 0x0123],
        [FLIGHT_INPUT_PLAYER + 0x22, 2, 0x0456], [FLIGHT_INPUT_PLAYER + 0x24, 2, 0x0789], [FLIGHT_INPUT_DEF + 0x44, 2, 0x0100],
        [FLIGHT_INPUT_DEF + 0x1c, 2, 0x50], [FLIGHT_INPUT_PLAYER + 0x626, 2, 0x0040],
        [FLIGHT_INPUT_PLAYER + 0x32, 4, FLIGHT_INPUT_NORMAL], [FLIGHT_INPUT_PLAYER + 0x2e, 4, 0x100],
        [FLIGHT_INPUT_PLAYER + 0x612, 2, 30], [FLIGHT_INPUT_PLAYER + 0x682, 2, 50], [FLIGHT_INPUT_PLAYER + 0x668, 1, 5],
        [FLIGHT_INPUT_PLAYER + 0x62a, 4, $ground ? 0 : 0x2000], [FLIGHT_INPUT_PLAYER + 0x63e, 1, $ground ? 1 : 0],
        [FLIGHT_INPUT_PLAYER + 0x66a, 4, $ground ? 0 : 15000], [FLIGHT_INPUT_PLAYER + 0x67d, 1, 20],
        [FLIGHT_INPUT_PLAYER + 0x67e, 1, 12], [FLIGHT_INPUT_PLAYER + 0x67c, 1, 3], [FLIGHT_INPUT_PLAYER + 0x2c, 1, 0x30],
    );
    for ($i = 0; $i < 75; ++$i) {
        $e = FLIGHT_INPUT_PLAYER + 0x36 + 0x14 * $i;
        array_push(
            $vals, [$e, 4, 99000 + 10 * $i], [$e + 4, 4, 2900 + $i], [$e + 8, 4, -40500 + 7 * $i], [$e + 0xc, 2, 0x100 + $i],
            [$e + 0xe, 2, 0x2000 + 3 * $i], [$e + 0x10, 2, -5 * $i],
        );
    }
    if ($target) {
        array_push(
            $vals, [FLIGHT_INPUT_TARGET, 4, FLIGHT_INPUT_TOBJ], [FLIGHT_INPUT_TARGET + 4, 4, FLIGHT_INPUT_TDEF],
            [FLIGHT_INPUT_TOBJ + 0x18, 4, 104000], [FLIGHT_INPUT_TOBJ + 0x1c, 4, 3500], [FLIGHT_INPUT_TOBJ + 0x20, 4, -38000],
            [FLIGHT_INPUT_TARGET + 0x20, 2, 0x0200], [FLIGHT_INPUT_TARGET + 0x22, 2, 0x3000],
            [FLIGHT_INPUT_TARGET + 0x24, 2, 0x0010], [FLIGHT_INPUT_TDEF + 0x44, 2, 0x0300],
            [FLIGHT_INPUT_TARGET + 0x626, 2, 0x0123],
        );
    }
    if ($facility) {
        array_push(
            $vals, [0x1b5a4, 4, FLIGHT_INPUT_FAC], [FLIGHT_INPUT_FAC + 8, 4, FLIGHT_INPUT_FCTL],
            [FLIGHT_INPUT_FCTL + 4, 4, FLIGHT_INPUT_FDEF], [FLIGHT_INPUT_FDEF, 2, $facility], [FLIGHT_INPUT_FAC + 0xc, 4, 50000],
            [FLIGHT_INPUT_FAC + 0x18, 4, 100500], [FLIGHT_INPUT_FAC + 0x1c, 4, 3000], [FLIGHT_INPUT_FAC + 0x20, 4, -40200],
        );
    }
    $draws = 0;
    foreach ($extra as [$address, $size]) {
        if ($address === 'rng') {
            $draws += $size;
        }
    }
    $extra = array_values(array_filter($extra, static fn (array $write): bool => $write[0] !== 'rng'));
    foreach ([...$vals, ...$extra] as [$address, $size, $value]) {
        $w[] = [$address, $size, $value & ((1 << (8 * $size)) - 1)];
    }
    if ($draws > 0) {
        $emulator = initializedOverlay();
        $before = $emulator->snapshot();
        for ($index = 0; $index < $draws; ++$index) {
            $emulator->call(FLIGHT_INPUT_RNG_NEXT, [], STACK_TOP);
        }
        $w = [...fixtureLongWrites($before, $emulator->snapshot(), FLIGHT_INPUT_STACK_GUARD), ...$w];
    }

    return [
        'name' => $name, 'routine' => FLIGHT_INPUT_ROUTINE, 'method' => 'process_flight_input_and_outcome',
        'args' => [$key, $event], 'writes' => $w, 'recordD0' => true,
    ];
}

function flightInputCases(): iterable
{
    yield flightInputCase('idle frame in the cockpit');
    yield flightInputCase('unfiltered key between frames', key: 0x51);
    yield flightInputCase('key up of an unlisted key', key: 0x46, event: FLIGHT_INPUT_UP);
    yield flightInputCase('out-of-table key down', key: 0x7f, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('Tab cycles the view distance', key: 9, event: FLIGHT_INPUT_DOWN, extra: [[0x2666a, 4, 0xce40]]);
    yield flightInputCase('control-S: into slew mode', key: 0x13, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('control-S: back to normal flight', key: 0x13, event: FLIGHT_INPUT_DOWN, extra: FLIGHT_INPUT_SLEWING);
    yield flightInputCase('control-X flags the target', key: 0x18, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('control-X without a target', key: 0x18, event: FLIGHT_INPUT_DOWN, target: false);
    yield flightInputCase('ESC ends the flight', key: 0x1b, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('backquote ends the flight', key: 0x60, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('left arrow', key: 0x1c, event: FLIGHT_INPUT_DOWN, extra: [[0x24cfc, 4, 0x100]]);
    yield flightInputCase('right arrow wraps', key: 0x1d, event: FLIGHT_INPUT_DOWN, extra: [[0x24cfc, 4, 0x3c00]]);
    yield flightInputCase('up arrow', key: 0x1e, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('up arrow at its limit', key: 0x1e, event: FLIGHT_INPUT_DOWN, extra: [[0x24cf8, 4, 0x3040]]);
    yield flightInputCase('down arrow', key: 0x1f, event: FLIGHT_INPUT_DOWN, view: 2);
    yield flightInputCase('down arrow at its limit', key: 0x1f, event: FLIGHT_INPUT_DOWN, extra: [[0x24cf8, 4, 0xa80]]);
    yield flightInputCase('arrow in the chase view does nothing', key: 0x1c, event: FLIGHT_INPUT_DOWN, view: 5);
    yield flightInputCase('space on the ground: brakes on', key: 0x20, event: FLIGHT_INPUT_DOWN, ground: true);
    yield flightInputCase(
        'space released on the ground', key: 0x20, event: FLIGHT_INPUT_UP, ground: true,
        extra: [[FLIGHT_INPUT_PLAYER + 0x641, 1, 1]],
    );
    yield flightInputCase('space in the air with keyboard steering: fire', key: 0x20, event: FLIGHT_INPUT_DOWN, extra: FLIGHT_INPUT_STEER);
    yield flightInputCase('space in the air without keyboard steering', key: 0x20, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('space while bailed out', key: 0x20, event: FLIGHT_INPUT_DOWN, ground: true, extra: [[0x1b874, 2, 1]]);
    yield flightInputCase('plus: throttle ramp up', key: 0x2b, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('plus released', key: 0x3d, event: FLIGHT_INPUT_UP, extra: [[0x24cf6, 2, 2]]);
    yield flightInputCase('minus: throttle ramp down', key: 0x2d, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('underscore between frames', key: 0x5f, event: 0, extra: [[0x24cf6, 2, -2]]);
    yield flightInputCase(
        'plus in view 6 zooms in', key: 0x2b, event: FLIGHT_INPUT_DOWN, view: 6, extra: [[0x20af4, 2, 2], [0x1d838, 4, 99000]],
    );
    yield flightInputCase('plus in view 6 at the last zoom', key: 0x2b, event: FLIGHT_INPUT_DOWN, view: 6, extra: [[0x20af4, 2, 8]]);
    yield flightInputCase(
        'minus in view 6 zooms out', key: 0x2d, event: FLIGHT_INPUT_DOWN, view: 6,
        extra: [[0x20af4, 2, 3], [0x20b16, 2, 300], [0x20afe, 2, 250]],
    );
    yield flightInputCase('minus in view 6 at the first zoom', key: 0x2d, event: FLIGHT_INPUT_DOWN, view: 6);
    yield flightInputCase('Z down: rudder left', key: 0x5a, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('> down: rudder left', key: 0x3e, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('z down clears the rudder', key: 0x7a, event: FLIGHT_INPUT_DOWN, extra: [[0x1b858, 2, 0x40]]);
    yield flightInputCase('X down: rudder right', key: 0x58, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('? down: rudder right', key: 0x3f, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('X released clears the rudder', key: 0x58, event: FLIGHT_INPUT_UP, extra: [[0x1b858, 2, -0x40]]);
    yield flightInputCase('/ between frames clears the rudder', key: 0x2f, event: 0, extra: [[0x1b858, 2, -0x40]]);
    yield flightInputCase('digit 0 in normal flight does nothing', key: 0x30, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase(
        'digit 7 in slew mode sets the throttle', key: 0x37, event: FLIGHT_INPUT_DOWN,
        extra: [...FLIGHT_INPUT_SLEWING, [FLIGHT_INPUT_PLAYER + 0x684, 2, 0x4000]],
    );
    yield flightInputCase('digit 2: elevator down', key: 0x32, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('digit 2 released', key: 0x32, event: FLIGHT_INPUT_UP);
    yield flightInputCase('digit 8: elevator up', key: 0x38, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('digit 8 released', key: 0x38, event: FLIGHT_INPUT_UP);
    yield flightInputCase('digit 4: aileron left', key: 0x34, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('digit 4 released', key: 0x34, event: FLIGHT_INPUT_UP);
    yield flightInputCase('digit 6: aileron right', key: 0x36, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('digit 6 released', key: 0x36, event: FLIGHT_INPUT_UP);
    yield flightInputCase('digit 5 recentres the mouse', key: 0x35, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('digit 4 in slew mode', key: 0x34, event: FLIGHT_INPUT_DOWN, extra: FLIGHT_INPUT_SLEWING);
    yield flightInputCase('digit 5 in slew mode', key: 0x35, event: FLIGHT_INPUT_DOWN, extra: FLIGHT_INPUT_SLEWING);
    yield flightInputCase('A: target lock', key: 0x41, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('a released: lock off', key: 0x61, event: FLIGHT_INPUT_UP, extra: [[0x1b872, 2, 1]]);
    yield flightInputCase('A without a target', key: 0x41, event: FLIGHT_INPUT_DOWN, target: false);
    yield flightInputCase('B: bomb run high enough', key: 0x42, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('b too low', key: 0x62, event: FLIGHT_INPUT_DOWN, extra: [[FLIGHT_INPUT_PLAYER + 0x2e, 4, 3000 - 0x43]]);
    yield flightInputCase(
        'C: chase view', key: 0x43, event: FLIGHT_INPUT_DOWN,
        extra: [[FLIGHT_INPUT_OBJ + 7, 1, 0x40], [FLIGHT_INPUT_OBJ + 4, 4, 0x40]],
    );
    yield flightInputCase('C in the chase view returns to the cockpit', key: 0x63, event: FLIGHT_INPUT_DOWN, view: 5);
    yield flightInputCase('E: target view', key: 0x45, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('E without a target falls into V', key: 0x65, event: FLIGHT_INPUT_DOWN, target: false, view: 5);
    yield flightInputCase('E on the ground falls into V', key: 0x45, event: FLIGHT_INPUT_DOWN, ground: true, view: 2);
    yield flightInputCase(
        'V: cockpit, look reset', key: 0x56, event: FLIGHT_INPUT_DOWN, view: 5, extra: [[0x24cf8, 4, 0x500], [0x1d800, 4, 0x700]],
    );
    yield flightInputCase('F: flaps out', key: 0x46, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('f: flaps toggled back', key: 0x66, event: FLIGHT_INPUT_DOWN, extra: [[FLIGHT_INPUT_PLAYER + 0x67b, 1, 7]]);
    yield flightInputCase('F while bailed out', key: 0x46, event: FLIGHT_INPUT_DOWN, extra: [[0x1b874, 2, 1]]);
    yield flightInputCase('G: gear down, no approach', key: 0x47, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('g: gear up', key: 0x67, event: FLIGHT_INPUT_DOWN, extra: [[FLIGHT_INPUT_PLAYER + 0x679, 1, 0x2d]]);
    yield flightInputCase(
        'G down with approaches on: refused (no runway)', key: 0x47, event: FLIGHT_INPUT_DOWN,
        extra: [[FLIGHT_INPUT_WORLD + 0xa4, 2, 1], [0x1b734, 4, 1], [0x1b5a4, 4, FLIGHT_INPUT_FAC], [FLIGHT_INPUT_FAC, 1, 4]],
    );
    yield flightInputCase('G on the ground does nothing', key: 0x47, event: FLIGHT_INPUT_DOWN, ground: true);
    yield flightInputCase('J: bail out', key: 0x4a, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('j already bailing', key: 0x6a, event: FLIGHT_INPUT_DOWN, extra: [[FLIGHT_INPUT_PLAYER + 0x677, 1, 1]]);
    yield flightInputCase('M: engine off', key: 0x4d, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('P pauses (result 4)', key: 0x50, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('R: look back in the cockpit', key: 0x52, event: FLIGHT_INPUT_DOWN);
    yield flightInputCase('r in the chase view: cockpit looking back', key: 0x72, event: FLIGHT_INPUT_DOWN, view: 5);
    yield flightInputCase(
        'T: external camera near the camera', key: 0x54, event: FLIGHT_INPUT_DOWN,
        extra: [[0x1d824, 4, 1000], [0x1d828, 4, 50], [0x1d82c, 4, -900]],
    );
    yield flightInputCase('T in view 6 returns to the cockpit', key: 0x74, event: FLIGHT_INPUT_DOWN, view: 6);
    yield flightInputCase('throttle ramp +1 (engine on)', extra: [[0x24cf6, 2, 1]]);
    yield flightInputCase('throttle ramp -1 clamps at 0', extra: [[0x24cf6, 2, -1], [FLIGHT_INPUT_PLAYER + 0x668, 1, 0]]);
    yield flightInputCase('throttle ramp +1 clamps at 9', extra: [[0x24cf6, 2, 1], [FLIGHT_INPUT_PLAYER + 0x668, 1, 9]]);
    yield flightInputCase('throttle ramp with the engine off restarts it', extra: [[0x24cf6, 2, 1], [FLIGHT_INPUT_PLAYER + 0x684, 2, 0x4000]]);
    yield flightInputCase('throttle ramp 2 steps down', extra: [[0x24cf6, 2, 2]]);
    yield flightInputCase('throttle ramp -2 steps up', extra: [[0x24cf6, 2, -2]]);
    yield flightInputCase(
        'keyboard steering recentres (small offsets)',
        extra: [
            ...FLIGHT_INPUT_STEER, [FLIGHT_INPUT_WORLD + 0x33e, 2, 0x40 - 10], [0x24d32, 2, 0x40 - 10],
            [FLIGHT_INPUT_WORLD + 0x340, 2, 0x28 + 7], [0x24d30, 2, 0x28 + 7],
        ],
    );
    yield flightInputCase(
        'keyboard steering recentres (large offsets)',
        extra: [
            ...FLIGHT_INPUT_STEER, [FLIGHT_INPUT_WORLD + 0x33e, 2, 0x40 + 100], [0x24d32, 2, 0x40 + 100],
            [FLIGHT_INPUT_WORLD + 0x340, 2, 0x28 - 90], [0x24d30, 2, 0x28 - 90],
        ],
    );
    yield flightInputCase(
        'keyboard steering clamps far offsets',
        extra: [
            ...FLIGHT_INPUT_STEER, [FLIGHT_INPUT_WORLD + 0x33e, 2, 0x40 - 300], [0x24d32, 2, 0x40 - 300],
            [FLIGHT_INPUT_WORLD + 0x340, 2, 0x28 + 250], [0x24d30, 2, 0x28 + 250],
        ],
    );
    yield flightInputCase(
        'keyboard steering clamps the other way',
        extra: [
            ...FLIGHT_INPUT_STEER, [FLIGHT_INPUT_WORLD + 0x33e, 2, 0x40 + 300], [0x24d32, 2, 0x40 + 300],
            [FLIGHT_INPUT_WORLD + 0x340, 2, 0x28 - 250], [0x24d30, 2, 0x28 - 250],
        ],
    );
    yield flightInputCase('keyboard steering with keys held', extra: [...FLIGHT_INPUT_STEER, [0x24d2e, 2, 1], [0x24d2c, 2, -1]]);
    yield flightInputCase('keyboard steering with the other keys held', extra: [...FLIGHT_INPUT_STEER, [0x24d2e, 2, -1], [0x24d2c, 2, 1]]);
    yield flightInputCase(
        'a real mouse move ends keyboard steering',
        extra: [...FLIGHT_INPUT_STEER, [FLIGHT_INPUT_WORLD + 0x33e, 2, 0x50], [FLIGHT_INPUT_WORLD + 0x342, 2, 1]],
    );
    yield flightInputCase('mouse button fires the gun', extra: [[FLIGHT_INPUT_WORLD + 0x342, 2, 1]]);
    yield flightInputCase('gun already cycling', extra: [[FLIGHT_INPUT_WORLD + 0x342, 2, 1], [FLIGHT_INPUT_PLAYER + 0x676, 1, 2]]);
    yield flightInputCase('gun out of ammo', extra: [[FLIGHT_INPUT_WORLD + 0x342, 2, 1], [FLIGHT_INPUT_PLAYER + 0x682, 2, 1]]);
    yield flightInputCase('gun jammed (+0x685 bit 4)', extra: [[FLIGHT_INPUT_WORLD + 0x342, 2, 1], [FLIGHT_INPUT_PLAYER + 0x685, 1, 0x10]]);
    yield flightInputCase('replay running: state 1 -> 2', extra: [[0x1b870, 2, 1], [0x1b86e, 2, 5]]);
    yield flightInputCase('replay over: view 8 ends into view 1', view: 8, extra: [[0x1b870, 2, 3]]);
    yield flightInputCase('view 8 ends into view 9 with a parachute', view: 8, extra: [[0x1b87c, 4, 0x29f00]]);
    yield flightInputCase(
        'view 8 ends, player already hidden', view: 8, extra: [[FLIGHT_INPUT_OBJ + 7, 1, 0x40], [FLIGHT_INPUT_OBJ + 4, 4, 0x40]],
    );
    yield flightInputCase(
        'crash end: replay from behind (channel idle)',
        extra: [[FLIGHT_INPUT_WORLD + 0x98, 2, 2], [FLIGHT_INPUT_WORLD + 0x25e, 4, 0x2a800]],
    );
    yield flightInputCase(
        'crash end: channel 0 silenced', playing: 1,
        extra: [[FLIGHT_INPUT_WORLD + 0x98, 2, 2], [FLIGHT_INPUT_WORLD + 0x25e, 4, 0x2a800]],
    );
    yield flightInputCase('instant replay requested in the air', extra: [[FLIGHT_INPUT_WORLD + 0x98, 2, 1]]);
    yield flightInputCase('instant replay requested on the ground', ground: true, extra: [[FLIGHT_INPUT_WORLD + 0x98, 2, 1]]);
    yield flightInputCase('view 7 without a target returns to the cockpit', view: 7, target: false);
    yield flightInputCase('view 7 on the ground returns to the cockpit', view: 7, ground: true);
    yield flightInputCase('view 7 follows the target', view: 7);
    yield flightInputCase(
        'view 8 replay, ESC ends it', key: 0x1b, event: FLIGHT_INPUT_DOWN, view: 8, extra: [[0x1b870, 2, 3], [0x1b86e, 2, 5]],
    );
    yield flightInputCase('view 9, quote key ends it', key: 0x22, event: FLIGHT_INPUT_DOWN, view: 9);
    yield flightInputCase('view 9 ignores other keys', key: 0x41, event: FLIGHT_INPUT_DOWN, view: 9, extra: [[0x1b87c, 4, 0]]);
    yield flightInputCase('cockpit with a look target switches to view 2', extra: [[0x24cfc, 4, 0x800]]);
    yield flightInputCase(
        'look view eases with host +0xa0', view: 2,
        extra: [[FLIGHT_INPUT_WORLD + 0xa0, 2, 1], [0x24cf8, 4, 0x540], [0x24cfc, 4, 0x3800], [0x1d804, 4, 0x100], [0x1d800, 4, 0x3f00]],
    );
    yield flightInputCase('look view jumps without host +0xa0', view: 2, extra: [[0x24cf8, 4, 0x540], [0x24cfc, 4, 0x2000]]);
    yield flightInputCase('look view settles back to the cockpit', view: 2, extra: [[0x1d804, 4, 0x10], [0x1d800, 4, 0x3ff0]]);
    yield flightInputCase(
        'look view easing home stays in view 2', view: 2,
        extra: [[FLIGHT_INPUT_WORLD + 0xa0, 2, 1], [0x1d804, 4, 0x200], [0x1d800, 4, 0x3fe8]],
    );
    yield flightInputCase('chase view: pose ring 7 frames back', view: 5);
    yield flightInputCase('chase view wraps the pose ring', view: 5, extra: [[FLIGHT_INPUT_PLAYER + 0x612, 2, 3]]);
    yield flightInputCase(
        'external camera eases toward the player', view: 6,
        extra: [[0x1d838, 4, 99000], [0x1d834, 4, 2800], [0x1d830, 4, -41000], [0x24d00, 4, 0x3f00], [0x24d04, 4, 0x2100]],
    );
    yield flightInputCase(
        'external camera snaps on a large change', view: 6,
        extra: [[0x1d838, 4, 99000], [0x1d834, 4, 2800], [0x1d830, 4, -41000], [0x24d00, 4, 0x2000], [0x24d04, 4, 0x0100]],
    );
    yield flightInputCase('external camera far away (shifted)', view: 6, extra: [[0x1d838, 4, 20000], [0x1d834, 4, 9000], [0x1d830, 4, 30000]]);
    yield flightInputCase(
        'external camera, reach 0x10000 (bit 15 clear)', view: 6,
        extra: [[FLIGHT_INPUT_OBJ + 0x14, 4, 0x10000], [0x1d838, 4, 0], [0x1d834, 4, 0], [0x1d830, 4, 0]],
    );
    yield flightInputCase('pitch past the vertical is mirrored', view: 5, extra: [[FLIGHT_INPUT_PLAYER + 0x36 + 0x14 * 23 + 0xc, 2, -0x1800]]);
    yield flightInputCase('pitch mirrored the other side', view: 5, extra: [[FLIGHT_INPUT_PLAYER + 0x36 + 0x14 * 23 + 0xc, 2, -0x2800]]);
    yield flightInputCase(
        'stopped: host status 1 already set', ground: true, extra: [...FLIGHT_INPUT_STOPPED, [FLIGHT_INPUT_WORLD + 0xd4, 2, 1]],
    );
    yield flightInputCase(
        'stopped and ditched, intact with fuel', ground: true,
        extra: [...FLIGHT_INPUT_STOPPED, [FLIGHT_INPUT_PLAYER + 0x684, 2, 0x1000]],
    );
    yield flightInputCase(
        'stopped and ditched, damaged', ground: true, extra: [...FLIGHT_INPUT_STOPPED, [FLIGHT_INPUT_PLAYER + 0x684, 2, 0x1002]],
    );
    yield flightInputCase(
        'ditched near a friendly facility', ground: true, facility: 0x12,
        extra: [
            ...FLIGHT_INPUT_STOPPED, [FLIGHT_INPUT_PLAYER + 0x684, 2, 0x1000], [FLIGHT_INPUT_PLAYER + 0x67d, 1, 0],
            [FLIGHT_INPUT_PLAYER + 0x67e, 1, 0],
        ],
    );
    yield flightInputCase(
        'ditched near an enemy facility', ground: true, facility: 0x13,
        extra: [...FLIGHT_INPUT_STOPPED, [FLIGHT_INPUT_PLAYER + 0x684, 2, 0x1004]],
    );
    yield flightInputCase('stopped with the engine running', ground: true, extra: [[FLIGHT_INPUT_PLAYER + 0x62a, 4, 0]]);
    yield flightInputCase(
        'touchdown stop: friendly landing scored', ground: true, facility: 0x13,
        extra: [...FLIGHT_INPUT_STOPPED, [0x1b868, 2, 2], [FLIGHT_INPUT_WORLD + 0xce, 2, 1]],
    );
    yield flightInputCase(
        'touchdown stop: already scored', ground: true, facility: 0x13,
        extra: [...FLIGHT_INPUT_STOPPED, [0x1b868, 2, 2], [FLIGHT_INPUT_WORLD + 0xce, 2, 1], [0x1b86a, 2, 1]],
    );
    yield flightInputCase('touchdown stop on an enemy runway', ground: true, facility: 0x12, extra: [...FLIGHT_INPUT_STOPPED, [0x1b868, 2, 2]]);
    yield flightInputCase('touchdown stop on a runway elsewhere', ground: true, extra: [...FLIGHT_INPUT_STOPPED, [0x1b868, 2, 2]]);
    yield flightInputCase(
        'touchdown stop off the runway, damaged', ground: true,
        extra: [...FLIGHT_INPUT_STOPPED, [0x1b868, 2, 2], [FLIGHT_INPUT_PLAYER + 0x2c, 1, 0x10], [FLIGHT_INPUT_PLAYER + 0x684, 2, 0x0020]],
    );
    yield flightInputCase(
        'touchdown stop off the runway near the enemy, empty', ground: true, facility: 0x12,
        extra: [
            ...FLIGHT_INPUT_STOPPED, [0x1b868, 2, 2], [FLIGHT_INPUT_PLAYER + 0x2c, 1, 0x10], [FLIGHT_INPUT_PLAYER + 0x67d, 1, 0],
            [FLIGHT_INPUT_PLAYER + 0x67e, 1, 0],
        ],
    );
    yield flightInputCase(
        'touchdown stop off the runway near the enemy, intact', ground: true, facility: 0x12,
        extra: [...FLIGHT_INPUT_STOPPED, [0x1b868, 2, 2], [FLIGHT_INPUT_PLAYER + 0x2c, 1, 0x10]],
    );
    yield flightInputCase(
        'touchdown stop off the runway, no kills', ground: true,
        extra: [...FLIGHT_INPUT_STOPPED, [0x1b868, 2, 2], [FLIGHT_INPUT_PLAYER + 0x2c, 1, 0x10]],
    );
    yield flightInputCase(
        'touchdown stop off the runway, kills recorded', ground: true,
        extra: [...FLIGHT_INPUT_STOPPED, [0x1b868, 2, 2], [FLIGHT_INPUT_PLAYER + 0x2c, 1, 0x10], [FLIGHT_INPUT_WORLD + 0xc0, 2, 2]],
    );
    yield flightInputCase(
        'on the deck with the engine off: fuel recorded', ground: true,
        extra: [...FLIGHT_INPUT_STOPPED, [FLIGHT_INPUT_PLAYER + 0x2c, 1, 0x60], [FLIGHT_INPUT_PLAYER + 0x684, 2, 0x4000]],
    );
    yield flightInputCase(
        'fuel already recorded', ground: true,
        extra: [...FLIGHT_INPUT_STOPPED, [FLIGHT_INPUT_PLAYER + 0x684, 2, 0x4000], [0x1b73c, 2, 1]],
    );
    yield flightInputCase('stopped on the runway, engine on: nothing', ground: true, extra: FLIGHT_INPUT_STOPPED);
    foreach ([7, 11, 23, 42] as $seedFrame) {
        yield flightInputCase(
            "ditched, damaged, rng after {$seedFrame} draws", ground: true,
            extra: [...FLIGHT_INPUT_STOPPED, [FLIGHT_INPUT_PLAYER + 0x684, 2, 0x1002], ['rng', $seedFrame, 0]],
        );
    }
}

try {
    $output = overlayFixtureOutput($argv, 'flight_input');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(flightInputCases(), callLogs: FLIGHT_INPUT_CALL_LOGS, stackGuard: FLIGHT_INPUT_STACK_GUARD);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases'], includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
