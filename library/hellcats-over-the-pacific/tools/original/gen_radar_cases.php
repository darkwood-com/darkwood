<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const SET_VIEW_DISTANCE = 0x176fa;
const CYCLE_VIEW_DISTANCE = 0x17716;
const RESET_RADAR_TRACKS = 0x1774a;
const RANGE_BUTTONS = 0x17a6c;
const RADAR_SCOPE = 0x17b48;
const RADAR_LOGS = [[0x3f400, 0x3f500, 2], [0x3f404, 0x3f600, 5], [0x3f408, 0x3f800, 2], [0x3f40c, 0x3f900, 2]];
const WORLD = 0x23000;
const PLAYER_CONTROLLER = 0x24000;
const PLAYER = 0x24100;
const CURRENT_TRACKS = 0x24200;
const DRAWN_TRACKS = 0x24300;

function radarBase(): array
{
    return [
        ...clearedFixtureBuffers([
            WORLD => 0x300, PLAYER_CONTROLLER => 0x40, PLAYER => 0x40, CURRENT_TRACKS => 0x100, DRAWN_TRACKS => 0x100,
        ]),
        [0x3f500, 4, 0], [0x3f600, 4, 0], [0x3f800, 4, 0], [0x3f900, 4, 0],
        [0x1b5a0, 4, WORLD], [0x1b738, 4, PLAYER_CONTROLLER], [PLAYER_CONTROLLER, 4, PLAYER],
        [PLAYER + 0x18, 4, 100000], [PLAYER + 0x20, 4, -50000 & 0xffffffff], [0x1d80e, 2, 0x600],
        [WORLD + 0x28e, 4, 0x3f400], [WORLD + 0x272, 4, 0x3f404], [0x1da90, 4, 0x3f408], [0x1da94, 4, 0x3f40c],
        [WORLD + 0x1da, 2, 7], [WORLD + 0x1dc, 2, 3], [WORLD + 0xe4, 2, 0xff],
        [WORLD + 0x1e0, 2, 400], [WORLD + 0x1e4, 2, 480], [WORLD + 0x1de, 2, 200], [WORLD + 0x1e2, 2, 280],
        [WORLD + 0x1e8, 2, 440], [WORLD + 0x1ea, 2, 240],
        [0x2666e, 4, 0], [0x2666a, 4, 0xce40], [0x26666, 4, 0x19c80], [0x26664, 2, 0x52],
        [0x1b51c, 4, CURRENT_TRACKS], [0x1b520, 4, DRAWN_TRACKS], [0x26672, 4, 0], [0x26676, 4, 0],
    ];
}

function radarTracks(int $table, array $tracks): array
{
    $writes = [];
    foreach ($tracks as $index => [$x, $z, $drawn]) {
        $base = $table + 0x14 * $index;
        array_push($writes, [$base, 4, $x & 0xffffffff], [$base + 4, 4, $z & 0xffffffff], [$base + 0x10, 4, $drawn]);
    }

    return $writes;
}

function radarCase(string $name, int $routine, array $args = [], array $extra = []): array
{
    $methods = [SET_VIEW_DISTANCE => 'set_view_distance', CYCLE_VIEW_DISTANCE => 'cycle_view_distance',
        RESET_RADAR_TRACKS => 'reset_radar_tracks', RANGE_BUTTONS => 'update_radar_range_buttons', RADAR_SCOPE => 'update_radar_scope'];

    return ['name' => $name, 'routine' => $routine, 'method' => $methods[$routine], 'args' => $args, 'writes' => [...radarBase(), ...$extra]];
}

function radarCases(): iterable
{
    $tracks = radarTracks(CURRENT_TRACKS, [[101500, -49200, 0], [97400, -51900, 0], [140000, -50000, 0], [100000, -46800, 0]]);
    yield radarCase('set_view_distance 0x26ac0', SET_VIEW_DISTANCE, [0x26ac0]);
    yield radarCase('set_view_distance negative (asl wraps)', SET_VIEW_DISTANCE, [0xc0000001]);
    yield radarCase('cycle: 0xce40 -> 0xc15c0', CYCLE_VIEW_DISTANCE);
    yield radarCase('cycle: 0xc15c0 -> 0x26ac0', CYCLE_VIEW_DISTANCE, extra: [[0x2666a, 4, 0xc15c0]]);
    yield radarCase('cycle: 0x26ac0 -> 0xce40', CYCLE_VIEW_DISTANCE, extra: [[0x2666a, 4, 0x26ac0]]);
    yield radarCase('cycle: other -> 0xce40', CYCLE_VIEW_DISTANCE, extra: [[0x2666a, 4, 1234]]);
    yield radarCase('reset radar tracks (flag is a long)', RESET_RADAR_TRACKS, extra: [[0x2666e, 4, 0x7f7f7f7f], [0x26672, 4, 5], [0x26676, 4, 6]]);
    yield radarCase('range buttons: unchanged, nothing', RANGE_BUTTONS);
    yield radarCase('range buttons: 0xce40 lit', RANGE_BUTTONS, extra: [[0x2666e, 4, 1]]);
    yield radarCase('range buttons: 0x26ac0 lit', RANGE_BUTTONS, extra: [[0x2666e, 4, 1], [0x2666a, 4, 0x26ac0]]);
    yield radarCase('range buttons: 0xc15c0 lit, odd scope width', RANGE_BUTTONS, extra: [[0x2666e, 4, 1], [0x2666a, 4, 0xc15c0], [WORLD + 0x1e4, 2, 477]]);
    yield radarCase('range buttons: reversed scope (negative width)', RANGE_BUTTONS, extra: [[0x2666e, 4, 1], [WORLD + 0x1e4, 2, 300]]);
    yield radarCase('scope, colour: erase 2 of 3 old blips, draw new tracks', RADAR_SCOPE, extra: [
        ...radarTracks(DRAWN_TRACKS, [[410, 210, 1], [0, 0, 0], [470, 270, 1]]), [0x26672, 4, 3], [0x26676, 4, 4], ...$tracks,
    ]);
    yield radarCase('scope, black and white: two lines per visible track', RADAR_SCOPE, extra: [[WORLD + 0x9e, 2, 1], [0x26676, 4, 4], ...$tracks]);
    yield radarCase('scope: no tracks, lists swap', RADAR_SCOPE, extra: [[0x26672, 4, 2], ...radarTracks(DRAWN_TRACKS, [[1, 2, 1], [3, 4, 1]])]);
    yield radarCase('scope: heading 0x2a00, larger scale', RADAR_SCOPE, extra: [[0x1d80e, 2, 0x2a00], [0x26664, 2, 0x200], [0x26676, 4, 4], ...$tracks]);
}

try {
    $output = overlayFixtureOutput($argv, 'radar');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(radarCases(), callLogs: RADAR_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
