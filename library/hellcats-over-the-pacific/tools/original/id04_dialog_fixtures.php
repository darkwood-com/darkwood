<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/segment_fixtures.php';

const ID04_DATA = 0x10000;
const ID04_DIALOG = 0x11000;
const ID04_ROSTER = 0x11300;
const ID04_ROSTER_HANDLE = 0x11200;
const ID04_SCORE_WEIGHTS = [10, 20, 50, 5, -3, 100, 1, 2, 3, 4, 500, 7];
const ID04_ID01_ADDRESS = 0x3c000;
const ID04_LOGS = 0x14000;
const ID04_LOG_STRIDE = 0x200;
const ID04_FILTER_EVENT = ID04_DATA + 0x700;
const ID04_FILTER_HIT = ID04_DATA + 0x720;
const ID04_FILTER_RANK = 0x11c80;
const ID04_FILTER_CHANNEL = 0x11f40;
const ID04_FILTER_SOUND = 0x11f80;

function id04GetDialogItemStub(): array
{
    return ['trap', 0xa98d, [4, 4, 4, 2, 4], true, 0, [
        0 => ['out', [(30 << 16) | 40, (50 << 16) | 240]],
        1 => ['out', 0x11100, 4],
        2 => ['out', 4, 2],
    ]];
}

function id04DialogStubs(): array
{
    return [
        id04GetDialogItemStub(),
        ['trap', 0xa98e, [4, 4, 2, 2, 4], true, 0, [0 => 2]],
        ['trap', 0xa98f, [4, 4], true, 0],
        ['trap', 0xa95d, [2, 4], true, 0],
        ['trap', 0xa958, [4], true, 0],
        ['trap', 0xa957, [4], true, 0],
        ['trap', 0xa95f, [4, 4], true, 0],
        ['trap', 0xa960, [4], true, 2, [], [0, 0, 1]],
        ['trap', 0xa873, [4], true, 0],
        ['trap', 0xa8a9, [2, 2, 4], true, 0, [2 => 2]],
        ['trap', 0xa89b, [2, 2], true, 0],
        ['trap', 0xa8a1, [4], true, 0, [0 => 2]],
        ['trap', 0xa8b0, [2, 2, 4], true, 0, [2 => 2]],
        ['trap', 0xa8a5, [4, 4], true, 0, [1 => 2]],
        ['trap', 0xa913, [4, 1, 4, 2, 1, 4, 4, 4], true, 4, [6 => 2]],
        ['trap', 0xa915, [4], true, 0],
        ['trap', 0xa916, [4], true, 0],
        ['trap', 0xa98b, [4, 4, 4, 4], true, 0],
        ['trap', 0xa986, [4, 2], true, 2],
        ['trap', 0xa988, [4, 2], true, 2],
        ['jt', 0x47a, [2], false, 0],
        ['jt', 0x4aa, [], false, 0],
    ];
}

function id04CallLogs(array $stubs): array
{
    $logs = [];
    foreach ($stubs as $index => [$kind, $key, $sizes, $pascal, $result]) {
        $base = ID04_LOGS + ID04_LOG_STRIDE * $index + 4;
        $logs[] = [$kind, $key, $base, $sizes, $pascal, $result, $stubs[$index][5] ?? [],
            ...array_slice($stubs[$index], 6)];
    }

    return $logs;
}

function id04LogAddresses(array $logs): array
{
    $addresses = [];
    foreach ($logs as [$kind, $key, $base]) {
        $addresses[$kind][$key] = $base;
    }

    return $addresses;
}

function id04ClearedWrites(int $stubCount): array
{
    return clearedFixtureBuffers([
        ID04_DATA => 0x2000,
        ID04_LOGS => ID04_LOG_STRIDE * $stubCount,
        SEGMENT_A5 - 0x2300 => 0x2300,
    ]);
}

function id04MaskedWrites(array $writes): array
{
    foreach ($writes as &$write) {
        $write[2] &= (1 << (8 * $write[1])) - 1;
    }

    return $writes;
}

function id04DialogWrites(array $logs): array
{
    $a5 = SEGMENT_A5;
    $rosterHandle = ID04_ROSTER_HANDLE;
    $roster = ID04_ROSTER;
    $addresses = id04LogAddresses($logs);
    $trap = $addresses['trap'];
    $writes = [
        [$trap[0xa913] - 4, 4, 0x11800], [$trap[0xa986] - 4, 4, 1], [$trap[0xa988] - 4, 4, 2],
        [$addresses['jt'][0x47a] - 4, 4, 0xabcd0000],
        [$a5 - 0x160c, 4, 0x11900], [$a5 - 0x225e, 2, 1], [$a5 - 0x225c, 2, 37],
        [$a5 - 0x1680, 2, 0], [$a5 - 0x167e, 2, 0], [$a5 - 0x167c, 2, 768], [$a5 - 0x167a, 2, 1024],
        [$a5 - 0xe4e, 4, 0x11a00], [$a5 - 0x13a8, 4, $rosterHandle], [$rosterHandle, 4, $roster],
    ];
    foreach (ID04_SCORE_WEIGHTS as $index => $value) {
        $writes[] = [$a5 - 0xf5e + 2 * $index, 2, $value];
    }
    for ($pilot = 0; $pilot < 4; ++$pilot) {
        for ($index = 0; $index < 12; ++$index) {
            $writes[] = [$roster + 64 * $pilot + 0x28 + 2 * $index, 2, ($pilot * 13 + $index * 7) % 40 - 5];
        }
    }
    foreach ([5, 6, 7, 8] as $index => $value) {
        $writes[] = [ID04_DATA + 2 * $index, 2, $value];
    }

    return [...id04ClearedWrites(count($logs)), ...id04MaskedWrites($writes)];
}

function id04OverrideLogs(array $logs, array $overrides): array
{
    foreach ($logs as &$entry) {
        [$kind, $key] = $entry;
        [$pointers, $results] = $overrides[$kind][$key] ?? [null, null];
        if ($pointers !== null) {
            $entry[6] = $pointers;
        }
        if ($results !== null) {
            $entry[7] = $results;
        }
    }

    return $logs;
}

function recordId04Fixture(array $argv, string $suite, array $base, array $logs, iterable $cases, bool $includeId01 = false): void
{
    $masked = (static function () use ($cases): iterable {
        foreach ($cases as $case) {
            $case[5] = id04MaskedWrites($case[5]);
            yield $case;
        }
    })();
    recordSegmentFixture($argv, 'ID04', 'id04_'.$suite, $base, $logs, $masked, includeId01: $includeId01);
}

function id04Point(int $vertical, int $horizontal): int
{
    return (($vertical & 0xffff) << 16) | ($horizontal & 0xffff);
}

function id04FilterStubs(): array
{
    return [
        ['trap', 0xa871, [4], true, 0, [0 => ['out', id04Point(40, 140)]]],
        ['trap', 0xa8ad, [4, 4], true, 2, [0 => 2]],
        ['trap', 0xa972, [4], true, 0, [0 => ['out', id04Point(40, 300)]]],
        ['trap', 0xa973, [], true, 2, [], [0x100, 0x100, 0]],
        ['trap', 0xa928, [4], true, 0, [0 => 2]], ['trap', 0xa8a3, [4], true, 0, [0 => 2]],
        ['trap', 0xa88c, [4], true, 2],
        ['trap', 0xa88b, [4], true, 0, [0 => ['out', (12 << 16) | 3]]],
        ['trap', 0xa893, [2, 2], true, 0], ['trap', 0xa884, [4], true, 0],
        ['trap', 0xa9aa, [4], true, 0], ['trap', 0xa999, [2], true, 0], ['trap', 0xa878, [2, 2], true, 0],
        ['trap', 0xa8a8, [2, 2, 4], true, 0], ['trap', 0xa87b, [4], true, 0], ['trap', 0xa862, [4], true, 0],
        ['trap', 0xa892, [2, 2], true, 0], ['trap', 0xa894, [2, 2], true, 0], ['trap', 0xa883, [2], true, 0],
        ['trap', 0xa9a1, [4, 4], true, 4], ['trap', 0xa807, [4, 4, 2, 4], true, 2, [3 => ['out', ID04_FILTER_CHANNEL]]],
        ['trap', 0xa805, [1, 4, 4], true, 2], ['trap', 0xa801, [1, 4], true, 2], ['trap', 0xa9a3, [4], true, 0],
        ['jt', 0x272, [4], true, 0], ['jt', 0x27a, [4], true, 0], ['jt', 0x492, [4], false, 0],
        ['jt', 0x2fa, [4], false, 0], ['jt', 0x302, [4], false, 0], ['jt', 0x52a, [4, 4], false, 0],
        ['jt', 0x512, [4, 4], false, 0], ['jt', 0x4a2, [4, 4], false, 0],
        ['local', 0x3614, [4, 4], false, 0], ['local', 0x2de6, [2, 2, 4], false, 0],
    ];
}

function id04ExtendedLogWrites(array $previousLogs, array $logs): array
{
    $previousSize = ID04_LOG_STRIDE * count($previousLogs);

    return clearedFixtureBuffers([ID04_LOGS + $previousSize => ID04_LOG_STRIDE * count($logs) - $previousSize]);
}

function id04FilterWrites(array $dialogLogs, array $logs): array
{
    $a5 = SEGMENT_A5;
    $addresses = id04LogAddresses($logs);
    $trap = $addresses['trap'];
    $writes = [
        [$a5 + 0x2a, 2, 0x4ef9], [$a5 + 0x2c, 4, ID04_ID01_ADDRESS + 0x96],
        [$a5 + 0x32, 2, 0x4ef9], [$a5 + 0x34, 4, ID04_ID01_ADDRESS + 0xaa],
        [0x904, 4, $a5], [$a5 - 0x160c, 4, 0x11900], [$a5 - 0x225e, 2, 2],
        [$a5 - 0x13a4, 2, 2], [$a5 - 0xe5e, 4, 0x11cc0],
        [$a5 - 0xffe + 4 * 3, 4, ID04_FILTER_RANK], [ID04_ROSTER + 64 * 2 + 0x22, 2, 3], [$a5 - 0x2228, 2, -1],
        [$a5 - 0x2148, 2, 100], [$a5 - 0x2146, 2, 50], [$a5 - 0x214c, 2, 300], [$a5 - 0x214a, 2, 200],
        [$a5 - 0x2152, 4, ID04_FILTER_CHANNEL], [$a5 - 0x2156, 4, ID04_FILTER_SOUND], [$a5 - 0x1002, 2, 7],
        [$trap[0xa8ad] - 4, 4, 0x100], [$trap[0xa88c] - 4, 4, 90],
        [$addresses['jt'][0x2fa] - 4, 4, 0x11d40], [$addresses['local'][0x2de6] - 4, 4, 0x00050004],
        [$trap[0xa9a1] - 4, 4, ID04_FILTER_SOUND], [ID04_FILTER_EVENT + 0xa, 4, id04Point(120, 80)],
    ];

    return [
        ...id04DialogWrites($dialogLogs),
        ...clearedFixtureBuffers([0x12000 => 0x400]),
        ...id04ExtendedLogWrites($dialogLogs, $logs),
        ...id04MaskedWrites($writes),
    ];
}
