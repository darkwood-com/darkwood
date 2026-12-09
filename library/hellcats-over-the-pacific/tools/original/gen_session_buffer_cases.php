<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const ROUTINES = [
    'ensure_handle_allocated' => 0xd90, 'lock_handle_nopurge' => 0xdea, 'unlock_handle_purgeable' => 0xe12,
    'lock_overlay_buffers' => 0xe3a, 'allocate_session_buffers' => 0xe80, 'lock_session_buffers' => 0xf72, 'unlock_session_buffers' => 0x1074,
];
const WORLD = 0x27000;
const HANDLES = 0x27800;
const HOOKS = [
    0x2c6 => [0x30000, 1], 0x2ce => [0x30100, 2], 0x2d2 => [0x30200, 1], 0x2d6 => [0x30300, 1],
    0x2da => [0x30400, 1], 0x2de => [0x30500, 1], 0x2e2 => [0x30600, 0],
];

function bufferCallLogs(): array
{
    $logs = [];
    foreach (array_values(HOOKS) as $index => [$address, $count]) {
        $logs[] = [$address, 0x38004 + 0x200 * $index, $count];
    }

    return $logs;
}

function bufferCase(
    string $name,
    string $method,
    array $args = [],
    int $active = 1,
    bool $monochrome = false,
    int $multiScreen = 0,
    int $mask24 = 0,
    int $freeMemory = 0x100000,
    bool $present = true,
    array $purged = [],
): array {
    $writes = [
        ...clearedFixtureBuffers([WORLD => 0x300, HANDLES => 0x200, 0x38000 => 0x1000, 0x1b744 => 0x5c, 0x2b000 => 0x3800]),
        [0x1b5a0, 4, WORLD], [WORLD, 1, $active], [WORLD + 0xe, 2, $monochrome ? 1 : 8], [WORLD + 0xb4, 2, $multiScreen],
        [WORLD + 0x76, 2, $mask24], [WORLD + 0xc, 2, 0x140], [0x38c00, 4, $freeMemory], [0x38000, 4, 0x27f00],
        [0x20c4c, 4, 0x77], [0x1b828, 2, 200], [0x1d858, 2, 2], [WORLD + 0xa2, 2, 1],
        [WORLD + 0x192, 4, 0x2a000], [WORLD + 0x1ac, 4, 0x2a010], [WORLD + 0x1b4, 4, 0x2a020], [WORLD + 0xd8, 4, 0x2a030],
    ];
    foreach (HOOKS as $offset => [$address]) {
        $writes[] = [WORLD + $offset, 4, $address];
    }
    if ($present) {
        $slots = [0x1b744, 0x1b750, 0x1b754, 0x1b758, 0x1b760, 0x1b764, 0x1b768];
        foreach ($slots as $index => $slot) {
            $handle = HANDLES + 0x10 * $index;
            $value = in_array($index, $purged, true) ? 0 : ($mask24 ? 0xff000000 : 0) + 0x2b000 + 0x800 * $index;
            array_push($writes, [$slot, 4, $handle], [$handle, 4, $value]);
        }
    }

    return ['name' => $name, 'routine' => ROUTINES[$method], 'method' => $method, 'args' => $args, 'writes' => $writes, 'recordD0' => true];
}

function bufferCases(): iterable
{
    yield bufferCase('ensure: missing handle created', 'ensure_handle_allocated', [0x1b744, 0x1000], present: false);
    yield bufferCase('ensure: purged handle reallocated', 'ensure_handle_allocated', [0x1b744, 0x2000], purged: [0]);
    yield bufferCase('ensure: present handle kept', 'ensure_handle_allocated', [0x1b744, 0x3000]);
    yield bufferCase('lock one handle', 'lock_handle_nopurge', [HANDLES]);
    yield bufferCase('unlock one handle', 'unlock_handle_purgeable', [HANDLES]);
    yield bufferCase('lock overlay buffers', 'lock_overlay_buffers');
    yield bufferCase('allocate: plenty of memory, multi-screen, nothing yet', 'allocate_session_buffers', multiScreen: 1, present: false);
    yield bufferCase('allocate: little memory, single screen, one purged', 'allocate_session_buffers', freeMemory: 0x7d000, purged: [1]);
    yield bufferCase('allocate: all present', 'allocate_session_buffers', multiScreen: 1);
    yield bufferCase('allocate: depth 1, no entry handle', 'allocate_session_buffers', active: 0, monochrome: true, present: false);
    yield bufferCase('lock session: multi-screen', 'lock_session_buffers', multiScreen: 1);
    yield bufferCase('lock session: single screen, 24-bit', 'lock_session_buffers', mask24: 1);
    yield bufferCase('lock session: depth 1', 'lock_session_buffers', monochrome: true);
    yield bufferCase('unlock session: all', 'unlock_session_buffers', multiScreen: 1);
    yield bufferCase('unlock session: no handles', 'unlock_session_buffers', present: false);
}

try {
    $output = overlayFixtureOutput($argv, 'session_buffer');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(bufferCases(), callLogs: bufferCallLogs());
    $results = $fixture['cases'];
    foreach ($fixture['cases'] as &$case) {
        if ($case['method'] !== 'ensure_handle_allocated') {
            unset($case['d0']);
        }
    }
    unset($case);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($results, includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
