<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/string_table_fixtures.php';

const DATA = 0x10000;
const HANDLE = 0x18000;
const LOGS = 0x19000;

function resourceCases(): iterable
{
    yield ['beep and exit', 'sysbeep_and_exit_to_shell', 0x338, [], [], [], null];
    yield ['read payload from ref 3', 'alloc_and_read_resource_payload', 0x348, [[2, 3]], [3], [], 0xffff];
    yield ['read payload, NewPtr fails', 'alloc_and_read_resource_payload', 0x348, [[2, -7]], [-7 & 0xffffffff],
        [[LOGS + 0x400, 4, 0]], 0xffff];
}

function systemModeCases(): iterable
{
    yield ['swap MMU mode 32-bit', 'swapmmumode_glue', 0x3c2, [[4, DATA]], [DATA], [[DATA, 1, 1]], null];
    yield ['swap MMU mode 24-bit', 'swapmmumode_glue', 0x3c2, [[4, DATA]], [DATA], [[DATA, 1, 0], [LOGS + 4, 4, 1]], null];
    $allBytes = implode('', array_map('chr', range(1, 254)));
    foreach (['', 'a', 'Hello, world', $allBytes] as $bytes) {
        $writes = segmentByteWrites(DATA, chr(strlen($bytes)).$bytes."\xee");
        yield ['Pascal to C '.segmentByteLabel($bytes), 'length_prefixed_bytes_to_c_string_in_place', 0x432, [[4, DATA]], [DATA], $writes, 0xffffffff];
    }
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_id07_09_cases.php [OUTPUT_DIRECTORY]\n";
        exit(0);
    }
    if ($argc > 2) {
        throw new \InvalidArgumentException('Specify at most one output directory.');
    }
    $directory = $argv[1] ?? dirname(__DIR__, 2).'/godot/tests/original/port/fixtures';
    $id07 = stringTableFixture(segmentBinary('ID07'), segmentBinary('ID01'), segmentBinary('ID02'));
    writeOverlayFixture($id07, "$directory/id07_cases.json");
    printf("ID07: %d cases\n", count($id07['cases']));
    $segments = [
        'ID08' => [
            [[LOGS + 0x400, 4, 0x15000], [LOGS + 0x500, 4, 0xffdb]],
            [
                ['trap', 0xa9c8, LOGS + 4, [2], true, 0, []], ['trap', 0xa9f4, LOGS + 0x104, [], true, 0, []],
                ['jt', 0x2ca, LOGS + 0x204, [4, 2], true, 2, [0 => ['out', 0x100]]],
                ['jt', 0x2c2, LOGS + 0x304, [4, 2], true, 2, [0 => ['out', 0x1234]]],
                ['jt', 0x22a, LOGS + 0x404, [4], true, 4, []], ['jt', 0x2b2, LOGS + 0x504, [4, 4, 2], true, 2, [1 => 1]],
            ],
            resourceCases(),
        ],
        'ID09' => [
            [],
            [['trap_d0', 0xa05d, LOGS + 4, [1], true, 0, [], [1, 0x12345600]]],
            systemModeCases(),
        ],
    ];
    foreach ($segments as $segment => [$initial, $logs, $cases]) {
        $image = segmentBinary($segment);
        $base = [...clearedFixtureBuffers([DATA => 0x2000, HANDLE => 0x10, LOGS => 0x600, SEGMENT_A5 - 0x2300 => 0x2300]), ...$initial];
        $entries = [];
        foreach ($cases as [$name, $method, $routine, $frame, $args, $writes, $mask]) {
            [$changes, $d0] = runSegmentCase($image, $routine, $frame, [...$base, ...$writes], $logs);
            $entry = ['name' => $name, 'method' => $method, 'args' => $args, 'writes' => $writes, 'changes' => $changes];
            if ($mask !== null) {
                $entry['d0'] = $d0 & $mask;
                if ($mask !== 0xffffffff) {
                    $entry['d0_mask'] = $mask;
                }
            }
            $entries[] = $entry;
        }
        writeOverlayFixture([
            'memory_size' => SEGMENT_MEMORY_SIZE, 'a5' => SEGMENT_A5, 'stack_top' => SEGMENT_STACK_TOP,
            'stack_guard' => SEGMENT_STACK_GUARD, 'common_writes' => $base, 'call_logs' => fixtureSegmentLogs($logs), 'cases' => $entries,
        ], "$directory/".strtolower($segment).'_cases.json');
        printf("%s: %d cases\n", $segment, count($entries));
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
