<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const GAME_SOUND_LOGS = [[0x3f400, 0x3f500, 6], [0x3f404, 0x3f700, 1], [0x3f408, 0x3f800, 1], [0x3f40c, 0x3f900, 1], [0x3f410, 0x3fa00, 1]];
const WORLD = 0x23000;
const SOUND_TABLE = 0x24000;
const RECORDS = 0x24200;
const PLAYER = 0x25000;
const DESIGNATED = 0x25800;
const GAME_SOUND_FLAGS = ['wheel' => 0x1b856, 'gun' => 0x1b852, 'ditch' => 0x1b850, 'grass' => 0x1b854,
    'gear_alt' => 0x1b846, 'ugh' => 0x1b844, 'hit' => 0x1b842, 'ok' => 0x1b83c, 'refused' => 0x1b83e,
    'gear_moving' => 0x1b84e, 'flaps_moving' => 0x1b84c];

function gameSoundCase(
    string $name,
    int $view = 0,
    int $sound = 1,
    int $engine = 1,
    int $playing = 0,
    int $channelOne = 0,
    int $choice = 3,
    int $near = 0,
    int $far = 0,
    array $flags = [],
    array $player = [],
    array $designated = [],
    array $missing = [],
): array {
    $writes = clearedFixtureBuffers([WORLD => 0x300, SOUND_TABLE => 0x190, RECORDS => 0x400, PLAYER => 0x700, DESIGNATED => 0x700]);
    foreach (GAME_SOUND_LOGS as [, $log]) {
        array_push($writes, [$log - 4, 4, $playing], [$log, 4, 0]);
    }
    array_push($writes,
        [0x1b5a0, 4, WORLD], [WORLD + 0x9a, 2, $sound], [WORLD + 0x9c, 2, $engine], [WORLD + 0x25e, 4, SOUND_TABLE],
        [WORLD + 0x2aa, 4, 0x3f400], [WORLD + 0x2b2, 4, 0x3f404], [WORLD + 0x2b6, 4, 0x3f408],
        [WORLD + 0x2ba, 4, 0x3f40c], [WORLD + 0x2be, 4, 0x3f410], [0x1d858, 2, $view], [0x24d10, 4, $channelOne], [0x24d14, 4, $choice],
        [0x1b84a, 2, $near], [0x1b848, 2, $far], [0x1b738, 4, PLAYER], [0x1b888, 4, DESIGNATED],
    );
    foreach (GAME_SOUND_FLAGS as $address) {
        $writes[] = [$address, 2, 0];
    }
    foreach ($flags as $flag) {
        $writes[] = [GAME_SOUND_FLAGS[$flag], 2, 1];
    }
    for ($index = 0; $index < 16; ++$index) {
        $record = RECORDS + 0x20 * $index;
        array_push($writes, [$record + 4, 4, 0x1000 + 0x100 * $index], [$record + 0xc, 4, 0x200 + $index], [$record + 0x10, 4, 0x800 + $index]);
    }
    for ($id = 0; $id < 14; ++$id) {
        if (!in_array($id, $missing, true)) {
            $writes[] = [SOUND_TABLE + 4 * $id, 4, RECORDS + 0x20 * $id];
        }
    }
    $writes[] = [SOUND_TABLE + 0x1c, 4, RECORDS + 0x20 * 7];
    foreach ([PLAYER => $player, DESIGNATED => $designated] as $base => $fields) {
        array_push($writes,
            [$base + 0x679, 1, ($fields['gear'] ?? 0) & 0xff], [$base + 0x67b, 1, ($fields['flaps'] ?? 0) & 0xff],
            [$base + 0x685, 1, $fields['b685'] ?? 0], [$base + 0x669, 1, $fields['stalled'] ?? 0],
            [$base + 0x66a, 4, ($fields['rpm'] ?? 0) & 0xffffffff],
        );
    }

    return ['name' => $name, 'routine' => 0x96d4, 'method' => 'update_game_sounds', 'args' => [], 'writes' => $writes];
}

function gameSoundCases(): iterable
{
    $flags = ['wheel', 'gun', 'ditch', 'grass', 'gear_alt', 'ugh', 'hit', 'ok', 'refused'];
    yield gameSoundCase('sound off: only the flags clear', sound: 0, near: 3, far: 2, flags: $flags);
    yield gameSoundCase('view 3 stops every channel', view: 3, playing: 1, near: 1);
    yield gameSoundCase('view 4 stops every channel (idle)', view: 4);
    yield gameSoundCase('view 9 also stops every channel', view: 9, playing: 1, far: 4);
    yield gameSoundCase('view 8 plays the pending explosions', view: 8, near: 5, far: 2);
    yield gameSoundCase('view 8, channel 1 busy with sound 3', view: 8, playing: 1, channelOne: 3, near: 5, far: 2);
    yield gameSoundCase('view 0 quiet, engine idle rpm', player: ['rpm' => 5000]);
    yield gameSoundCase('view 0 all flags, channel 1 free', near: 2, flags: $flags, player: ['rpm' => 20000]);
    yield gameSoundCase('view 1 gun / wheel / grass with priority', view: 1, playing: 1, channelOne: 6, flags: ['gun', 'wheel', 'grass'], player: ['rpm' => 12000]);
    yield gameSoundCase('view 2 near explosion becomes distant', view: 2, near: 4, player: ['rpm' => 40000]);
    yield gameSoundCase('view 5 gear moving', view: 5, player: ['gear' => 10]);
    yield gameSoundCase('gear at 0x2d', player: ['gear' => 0x2d]);
    yield gameSoundCase('gear negative, held by +0x685', player: ['gear' => -5, 'b685' => 0x20]);
    yield gameSoundCase('flaps moving', player: ['flaps' => -3]);
    yield gameSoundCase('flaps at 0xf', player: ['flaps' => 0xf]);
    yield gameSoundCase('flaps sound stops when channel 1 holds it', playing: 1, channelOne: 7);
    yield gameSoundCase('ditch sound stops when channel 1 holds 0xb', playing: 1, channelOne: 0xb);
    yield gameSoundCase('stalled engine, channel 0 idle', player: ['stalled' => 1, 'rpm' => 1234]);
    yield gameSoundCase('stalled engine, already chosen and playing', playing: 1, choice: 0, player: ['stalled' => 1, 'rpm' => -77]);
    yield gameSoundCase('stalled engine without record 0', playing: 1, player: ['stalled' => 1], missing: [0]);
    yield gameSoundCase('high rpm, same choice playing', playing: 1, choice: 10, player: ['rpm' => 30001]);
    yield gameSoundCase('high rpm, changed choice', playing: 1, choice: 0, player: ['rpm' => 0x40000000]);
    yield gameSoundCase('rpm exactly 10000 stops channel 0', playing: 1, player: ['rpm' => 10000]);
    yield gameSoundCase('negative rpm stops channel 0 (idle)', player: ['rpm' => -50000]);
    yield gameSoundCase('engine sound off', engine: 0, playing: 1, player: ['rpm' => 30000]);
    yield gameSoundCase('channel 1 holds voice 1: engine stops', playing: 1, channelOne: 1, player: ['rpm' => 30000]);
    yield gameSoundCase('channel 1 holds voice 4, idle', channelOne: 4, player: ['rpm' => 30000]);
    yield gameSoundCase('view 7 follows designated_entity_2', view: 7, near: 2, flags: ['gun'], player: ['gear' => 10, 'stalled' => 1], designated: ['rpm' => 25000, 'gear' => 3]);
    yield gameSoundCase('view 7 stalled designated aircraft', view: 7, playing: 1, designated: ['stalled' => 1, 'rpm' => 100]);
    yield gameSoundCase("view 7 keeps last frame's gear flag", view: 7, flags: ['gear_moving'], designated: ['rpm' => 100]);
}

try {
    $output = overlayFixtureOutput($argv, 'game_sound');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(gameSoundCases(), callLogs: GAME_SOUND_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
