<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const SOUND_WORLD = 0x23000;
const SOUND_TABLE = 0x24000;
const SOUND_RECORDS = 0x24200;
const EFFECT_LOG = 0x260ee;
const SOUND_FRAME = 1000;
const SOUND_CALL_LOGS = [[0x3f400, 0x3f500, 6], [0x3f404, 0x3f700, 1], [0x3f408, 0x3f800, 1], [0x3f40c, 0x3f900, 1]];
const SOUND_METHODS = [
    0x11b76 => 'replay_logged_effects', 0x11c0c => 'mark_effect_log_end', 0x9530 => 'stop_all_sound_channels',
    0x958c => 'play_game_sound', 0x968e => 'stop_game_sound',
];

function soundEffectCaseBase(): array
{
    $world = SOUND_WORLD;
    $table = SOUND_TABLE;
    $writes = clearedFixtureBuffers([$world => 0x300, $table => 0x190, SOUND_RECORDS => 0x400, EFFECT_LOG => 16 * 0x18]);
    foreach (SOUND_CALL_LOGS as [, $logBase]) {
        array_push($writes, [$logBase - 4, 4, 0], [$logBase, 4, 0]);
    }
    array_push($writes,
        [0x1b5a0, 4, $world], [$world + 0x25e, 4, $table],
        [$world + 0x2aa, 4, 0x3f400], [$world + 0x2b6, 4, 0x3f404],
        [$world + 0x2be, 4, 0x3f408], [$world + 0x2ba, 4, 0x3f40c],
        [0x24d10, 4, 0], [0x24d14, 4, 3], [0x1b870, 2, 0], [0x1b838, 4, SOUND_FRAME], [0x260ec, 2, 0], [0x1d858, 2, 1]);
    for ($index = 0; $index < 16; ++$index) {
        $record = SOUND_RECORDS + 0x20 * $index;
        array_push($writes, [$record + 4, 4, 0x1000 + 0x100 * $index], [$record + 0x0c, 4, 0x200 + $index], [$record + 0x10, 4, 0x800 + $index]);
    }
    for ($id = 0; $id < 14; ++$id) {
        $writes[] = [$table + 4 * $id, 4, SOUND_RECORDS + 0x20 * $id];
    }
    $writes[] = [$table + 4 * 99, 4, SOUND_RECORDS + 0x20 * 14];

    return $writes;
}

function soundEffectEntry(int $index, int $kind, int $word34, int $word36, int $byte38, int $debris, array $position, int $frame): array
{
    $entry = EFFECT_LOG + 0x18 * $index;
    return [
        [$entry, 1, $kind], [$entry + 1, 1, $byte38 & 0xff], [$entry + 2, 1, $debris & 0xff],
        [$entry + 4, 2, $word34 & 0xffff], [$entry + 6, 2, $word36 & 0xffff],
        [$entry + 8, 4, $position[0] & 0xffffffff], [$entry + 0x0c, 4, $position[1] & 0xffffffff],
        [$entry + 0x10, 4, $position[2] & 0xffffffff], [$entry + 0x14, 4, $frame],
    ];
}

function soundEffectCases(): iterable
{
    $base = soundEffectCaseBase();
    $definitions = [
        ['replay: skip an old entry, respawn two of this frame, stop at a later one', 0x11b76, [], [
            ...soundEffectEntry(3, 2, 200, 5, 1, 1, [1000, 2000, 3000], SOUND_FRAME - 2),
            ...soundEffectEntry(4, 0, 0x96, 0x2d, 0xff, 0, [-5, 6, 7], SOUND_FRAME),
            ...soundEffectEntry(5, 3, 0x96, 0x2d, 1, 0, [8, 9, 10], SOUND_FRAME),
            ...soundEffectEntry(6, 1, 1, 1, 1, 1, [0, 0, 0], SOUND_FRAME + 1),
            [0x260ec, 2, 3],
        ]],
        ['replay: stops at an end mark, replay state restored', 0x11b76, [], [
            [0x1b870, 2, 2], [0x260ec, 2, 15],
            ...soundEffectEntry(15, 2, 1, 2, 3, 0, [1, 2, 3], SOUND_FRAME),
            ...soundEffectEntry(0, 0, 0, 0, 0, 0, [0, 0, 0], 0x7fffffff),
        ]],
        ['mark the log end at index 15 (wraps to 0)', 0x11c0c, [], [[0x260ec, 2, 15]]],
        ['mark the log end at index 4', 0x11c0c, [], [[0x260ec, 2, 4]]],
        ['stop all: both channels playing', 0x9530, [], [[0x3f6fc, 4, 1]]],
        ['stop all: nothing playing', 0x9530, [], []],
        ['stop all: no sound table', 0x9530, [], [[SOUND_WORLD + 0x25e, 4, 0]]],
    ];
    foreach ([0, 1, 4, 5, 6, 7, 8, 9, 10, 11, 12, 13, 99] as $id) {
        $definitions[] = ["play sound $id", 0x958c, [$id], []];
    }
    array_push($definitions,
        ['play sound 50: no record', 0x958c, [50], []],
        ['play sound 100: record at table +0x1c, offset 0x48c0', 0x958c, [100], []],
        ['play sound 100 without a record: claims the channel', 0x958c, [100], [[SOUND_TABLE + 0x1c, 4, 0]]],
        ['play sound 6 while 4 plays: refused', 0x958c, [6], [[0x24d10, 4, 4]]],
        ['play sound 3 while 4 plays: takes over', 0x958c, [3], [[0x24d10, 4, 4]]],
        ['play sound -3 (negative id)', 0x958c, [0xfffffffd], [[SOUND_TABLE - 12, 4, SOUND_RECORDS + 0x20 * 2]]],
        ['stop sound 7 while 7 plays', 0x968e, [7], [[0x24d10, 4, 7]]],
        ['stop sound 7 while 6 plays', 0x968e, [7], [[0x24d10, 4, 6]]]);
    foreach ($definitions as [$name, $routine, $args, $extra]) {
        yield ['name' => $name, 'routine' => $routine, 'method' => SOUND_METHODS[$routine], 'args' => $args, 'writes' => [...$base, ...$extra]];
    }
}

try {
    $output = overlayFixtureOutput($argv, 'sound_effect_log');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(soundEffectCases(), callLogs: SOUND_CALL_LOGS,
        namedLogs: MISSION_POOL_NAMED_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
