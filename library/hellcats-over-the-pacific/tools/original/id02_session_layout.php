<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id02_memory_layout.php';

const SESSION_WINDOW = 0x15a00;
const SESSION_HOOKS = [-0x1082 => 0x3a000, -0x107e => 0x3a100, -0x107a => 0x3a200, -0x1076 => 0x3a300, -0x109e => 0x3a400];

function id02UpdateEvent(int $message): array
{
    return [(6 << 16) | ($message >> 16), ($message & 0xffff) << 16, 0, 0];
}

function id02SessionStubs(): array
{
    return [
        ['trap', 0xa9f1, [4], true, 0], ['trap', 0xa922, [4], true, 0], ['trap', 0xa923, [4], true, 0],
        ['trap', 0xa852, [], true, 0], ['trap', 0xa853, [], true, 0],
        ['trap', 0xa970, [4, 2], true, 2,
            [0 => ['outseq', [id02UpdateEvent(SESSION_WINDOW), id02UpdateEvent(SESSION_WINDOW), id02UpdateEvent(0x1234)]]],
            [0x100, 0x100, 0x100, 0]],
        ['addr', SESSION_HOOKS[-0x1082], [], false, 0], ['addr', SESSION_HOOKS[-0x107e], [], false, 0],
        ['addr', SESSION_HOOKS[-0x107a], [4, 4], false, 0], ['addr', SESSION_HOOKS[-0x1076], [], false, 0],
        ['addr', SESSION_HOOKS[-0x109e], [], false, 0], ['trap', 0xa807, [4, 4, 2, 4], true, 2],
        ['local', 0x95a, [], false, 0], ['local', 0x4d96, [], false, 0], ['local', 0xa26, [], false, 0],
    ];
}

function id02ExpandedLogWrites(int $previousCount, int $count): array
{
    return clearedFixtureBuffers([MEMORY_LOGS + MEMORY_LOG_STRIDE * $previousCount => MEMORY_LOG_STRIDE * ($count - $previousCount)]);
}

function id02SessionWrites(array $memoryLogs, array $logs): array
{
    $a5 = SEGMENT_A5;
    $hooks = [];
    foreach (SESSION_HOOKS as $offset => $address) {
        $hooks[] = [$a5 + $offset, 4, $address];
    }

    return [
        ...id02MemoryBaseWrites($memoryLogs, id02LogResults($memoryLogs)),
        ...id02ExpandedLogWrites(count($memoryLogs), count($logs)),
        ...$hooks,
        [$a5 - 0x14ca, 4, SESSION_WINDOW], [$a5 - 0x14c6, 2, 1], [$a5 - 0x12f8, 2, 3], [$a5 - 0x12ee, 2, 1], [$a5 - 0x137a, 2, 1],
        [$a5 - 0x12d4, 2, 1], [$a5 - 0x1032, 2, 1], [$a5 - 0x103c, 2, 0x7777],
    ];
}

function id02WithLogResults(array $logs, array $results): array
{
    foreach ($logs as &$entry) {
        [$kind, $key] = $entry;
        if (isset($results[$kind][$key])) {
            $entry[7] = $results[$kind][$key];
        }
    }
    unset($entry);

    return $logs;
}
