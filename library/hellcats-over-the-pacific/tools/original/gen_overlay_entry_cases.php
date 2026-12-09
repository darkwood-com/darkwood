<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/anchor_fixture_scene.php';

const ENTRY_HOST = 0x29000;
const ENTRY_METHODS = [
    0x10f2 => 'overlay_main_entry', 0x18b6 => 'overlay_initialise', 0x2df2 => 'noop_stub_2e12',
    0x3712 => 'overlay_init_noop', 0x38d4 => 'respawn_player_at_anchor',
];

function overlayEntryCase(string $name, int $routine, array $args = [], array $writes = []): array
{
    return ['name' => $name, 'routine' => $routine, 'method' => ENTRY_METHODS[$routine], 'args' => $args, 'writes' => $writes];
}

function overlayStartupWrites(): array
{
    $emulator = initializedOverlay();
    foreach ([0x3714, 0x3246, 0x33f2, 0x3594] as $entry) {
        $emulator->call($entry, [], STACK_TOP);
    }
    $tables = [];
    foreach ([[0x20cec, 0x24cec], [0x3222, 0x3246], [0x33ce, 0x33f2], [0x3570, 0x3594]] as [$start, $end]) {
        for ($address = $start; $address < $end; $address += 4) {
            $tables[] = [$address, 4, $emulator->readLong($address)];
        }
    }

    return [
        ...$tables, ...clearedFixtureBuffers([ENTRY_HOST => 0x400]),
        [0x1b5a0, 4, ENTRY_HOST], [0x1d864, 4, 0], [0x1d860, 4, 0],
        [0x1b838, 4, 999], [0x1bd84, 4, 7], [0x1bd80, 4, 7],
    ];
}

function overlayRespawnCase(string $name, bool $search, bool $replay = false, int $objectFlags = 0): array
{
    $player = 0x2a000;
    $object = 0x2a700;
    $definition = 0x2a800;
    $replayController = 0x2a900;
    $replayObject = 0x2aa00;
    $writes = [
        ...anchorSceneWrites([0, 0, 0]),
        ...clearedFixtureBuffers([$player => 0xb00, 0x1bdbc => 0x400]),
        [0x1b738, 4, $player], [$player, 4, $object], [$player + 4, 4, $definition], [$definition + 0x42, 2, 0x1234],
        [$definition + 0x40, 2, 25], [$player + 0x67a, 1, 0x81], [$player + 0x684, 2, 0x7777], [$player + 0x62a, 4, 99],
        [$object + 4, 4, 0x0f], [$object + 7, 1, 0x0f | $objectFlags], [$object + 0x3c, 4, 55],
        [0x1d854, 2, $search ? 0 : 1], [0x1d83c, 4, 1111], [0x1d840, 4, 222], [0x1d844, 4, -3333],
        [0x1d848, 4, 0x100], [0x1d84c, 4, 0x200], [0x1d850, 4, 0x300], [0x1b838, 4, 500], [0x1d858, 2, 4],
        [0x1b87c, 4, $replay ? $replayController : 0], [$replayController, 4, $replayObject], [$replayObject + 7, 1, 2],
        [0x1b868, 2, 3], [0x1b874, 2, 3], [0x1b872, 2, 3], [0x1b86c, 2, 3],
    ];
    foreach ($writes as &$write) {
        $write[2] &= (1 << (8 * $write[1])) - 1;
    }
    unset($write);

    return overlayEntryCase($name, 0x38d4, writes: $writes);
}

try {
    $output = overlayFixtureOutput($argv, 'overlay_entry');
    if ($output === null) {
        exit(0);
    }
    $startup = overlayStartupWrites();
    $fixture = overlayFixtures([
        overlayEntryCase('overlay_initialise(ticks)', 0x18b6, [0x1234567], $startup),
        overlayEntryCase('overlay_main_entry(host, ticks)', 0x10f2, [ENTRY_HOST, 42], $startup),
        overlayEntryCase('noop stub', 0x2df2),
        overlayEntryCase('overlay init noop', 0x3712),
        overlayRespawnCase('respawn at the nearest runway', true),
        overlayRespawnCase('respawn at the stored anchor, replay object cleaned up', false, replay: true),
        overlayRespawnCase('respawn, object already flagged (byte +7 bit 6)', false, objectFlags: 0x40),
    ], stackGuard: [STACK_TOP - 0x1000, STACK_TOP + 0x40]);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
    printf("%d bytes\n", filesize($output));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
