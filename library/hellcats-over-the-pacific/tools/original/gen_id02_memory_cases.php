<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_memory_layout.php';

function id02MemoryCases(array $result): iterable
{
    $a5 = SEGMENT_A5;
    $memoryError = [[$result['jt'][0x29a], 4, 0xff94]];
    yield id02Case('fatal exit with a frame buffer', 'fatal_memory_error_exit', 0x19e2, [], []);
    yield id02Case('fatal exit, no frame buffer, sound off', 'fatal_memory_error_exit', 0x19e2, [], [],
        [[$a5 - 0x1006, 4, 0], [$a5 - 0xc38, 2, 0]]);
    yield id02Case('new handle', 'new_handle_clear_or_die_a5safe', 0x19a2, [[4, 0x400]], [0x400], fields: ['d0' => 0xffffffff]);
    yield id02Case('new handle fails', 'new_handle_clear_or_die_a5safe', 0x19a2, [[4, 0x400]], [0x400], $memoryError, ['d0' => 0xffffffff]);
    yield id02Case('realloc and clear', 'realloc_and_clear_handle_a5safe', 0x1a28, [[4, MEMORY_HANDLE], [4, 0x30]], [MEMORY_HANDLE, 0x30]);
    yield id02Case('realloc fails', 'realloc_and_clear_handle_a5safe', 0x1a28, [[4, MEMORY_HANDLE], [4, 0x30]], [MEMORY_HANDLE, 0x30], $memoryError);
    yield id02Case('load game sounds', 'load_game_sounds', 0x1f8e, [], [], [[$a5 - 0xd62 + 4 * 3, 4, 0x15a14]]);
    yield id02Case('load game sounds, little memory', 'load_game_sounds', 0x1f8e, [], [],
        [[$result['jt'][0x212], 4, 0x1000], [$result['jt'][0x21a], 4, 0x1000]]);
    yield id02Case('load game sounds, middle memory', 'load_game_sounds', 0x1f8e, [], [], [[$result['jt'][0x212], 4, 0x20000]]);
    foreach ([8, 1] as $depth) {
        foreach ([[40, 120], [150, 60], [-10, -10]] as [$top, $bottom]) {
            $args = [$top, $bottom, 0x5555, 3, 4, 0x10070, 0xffff0090, 5, 6];
            yield id02Case("horizon bands $top..$bottom depth $depth", 'paint_view_horizon_bands_a5safe', 0xad0,
                array_map(static fn (int $arg): array => [4, $arg], $args), $args, [[$a5 - 0x137a, 2, $depth]]);
        }
    }
}

try {
    $stubs = id02MemoryStubs();
    $logs = id02CallLogs($stubs, MEMORY_LOGS, MEMORY_LOG_STRIDE);
    $result = id02LogResults($logs);
    $base = id02MemoryBaseWrites($logs, $result);
    recordSegmentFixture($argv, 'ID02', 'id02_memory', $base, $logs, id02MemoryCases($result), memorySize: MEMORY_FIXTURE_SIZE);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
