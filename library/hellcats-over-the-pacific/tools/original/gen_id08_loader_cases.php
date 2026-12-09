<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/segment_fixtures.php';

const DATA = 0x10000;
const RECORD_HANDLE = 0x11200;
const RECORD = 0x11240;
const IMAGE = 0x12001;
const LOGS = 0x14000;

function overlayHeader(int $code, int $data, int $extra, int $firstRelocations, int $secondRelocations): array
{
    return [0x48454c4c, $code, $data, $extra, 0, 0, 8 * $firstRelocations, 8 * $secondRelocations];
}

function loaderLogs(): array
{
    $file = [
        overlayHeader(0x20, 0x10, 0x8, 2, 1),
        [0x11111111, 0x10, 0x22222222, 4], [8, 0x33333333],
        [4, 0x40], [0xc, 0xc0], [0, 0x40], [0x55555555],
    ];
    $stubs = [
        ['jt', 0x2a2, [4, 2, 4], true, 2, [0 => ['out', 7, 2]], [0]],
        ['jt', 0x4d2, [4, 4], false, 0], ['jt', 0xfa, [4], false, 0], ['jt', 0x23a, [4], true, 0],
        ['jt', 0x2b2, [4, 4, 2], true, 2, [0 => ['outseq', $file], 1 => 1], [0]],
        ['jt', 0x4ba, [4, 2], false, 0], ['jt', 0x232, [4], true, 4],
        ['jt', 0x2ca, [4, 2], true, 2, [0 => ['out', 0x100]]], ['jt', 0x2c2, [4, 2], true, 2, [0 => ['out', 0x1234]]],
        ['jt', 0x22a, [4], true, 4], ['jt', 0x4c2, [], false, 0], ['jt', 0x2aa, [2], true, 2],
        ['jt', 0x53a, [4, 4], false, 0], ['trap', 0xa975, [], true, 4], ['jt', 0x542, [4, 2, 4], false, 0],
        ['jt', 0x582, [4, 4], false, 0, [0 => ['out', 0x1357], 1 => ['out', 0x2468]]],
        ['jt', 0x552, [4], false, 0], ['jt', 0x54a, [4, 4], false, 0, [], [1, 0]], ['jt', 0x532, [], false, 0],
        ['jt', 0x572, [4, 4], false, 0, [0 => ['out', 0x9999]]], ['jt', 0x55a, [], false, 0], ['jt', 0x57a, [4, 4], false, 0],
        ['jt', 0x2ba, [4, 4], true, 2, [0 => ['out', 0xfffe, 2]]],
        ['jt', 0x2fa, [4], false, 0], ['jt', 0x51a, [4, 4], false, 0], ['jt', 0x47a, [2], false, 0],
        ['trap', 0xa986, [4, 2], true, 2], ['trap', 0xa9f4, [], true, 0], ['jt', 0x21a, [4], true, 4, [0 => ['out', 0x5000]]],
    ];
    $logs = [];
    foreach ($stubs as $index => $stub) {
        [$kind, $key, $args, $pascal, $result] = $stub;
        $logs[] = [$kind, $key, LOGS + 0x200 * $index + 4, $args, $pascal, $result, $stub[5] ?? [], ...array_slice($stub, 6)];
    }

    return $logs;
}

function loaderBase(array $logs, array $logAddresses): array
{
    $writes = [
        ...clearedFixtureBuffers([DATA => 0x3000, LOGS => 0x200 * count($logs), SEGMENT_A5 - 0x2000 => 0x2000]),
        [SEGMENT_A5 - 0x13ac, 4, RECORD_HANDLE], [RECORD_HANDLE, 4, RECORD], [RECORD + 0x28, 2, 3],
        [RECORD + 0x2a, 4, 0x04484f4c], [RECORD + 0x2e, 4, 0x45000000], [$logAddresses[0x232] - 4, 4, IMAGE],
        [$logAddresses[0x22a] - 4, 4, 0x12800], [$logAddresses[0xa975] - 4, 4, 0x4321],
        [$logAddresses[0x552] - 4, 4, 0x77], [$logAddresses[0x2fa] - 4, 4, 0x11300], [$logAddresses[0x51a] - 4, 4, 1],
        [SEGMENT_A5 - 0xdf6, 4, 0x11400], [SEGMENT_A5 - 0xdf2, 4, 0x11410],
        [SEGMENT_A5 - 0xdee, 4, 0x11420], [SEGMENT_A5 - 0xdea, 4, 0x11430],
    ];
    for ($index = 0; $index < 0x40; ++$index) {
        $writes[] = [SEGMENT_A5 - 0x1a24 + 4 * $index, 4, 0x01010101 * ($index + 1)];
    }

    return $writes;
}

function loaderCases(array $logAddresses): iterable
{
    yield ['loads and relocates', []];
    yield ['replaces a previous image', [[SEGMENT_A5 - 0x1006, 4, 0x12f00]]];
    yield ['opens on the default volume', [], 0x2a2, null, [0xffd5, 0]];
    yield ['cannot open', [], 0x2a2, null, [0xffd5]];
    yield ['header read fails', [], 0x2b2, null, [0xffd9]];
    yield ['no memory', [[$logAddresses[0x232] - 4, 4, 0]]];
    yield ['no data part', [], 0x2b2, [overlayHeader(0x10, 0, 0, 1, 0), [0, 0, 0x40, 0], [8, 0x40], [7]]];
    yield ['relocation flagged as an error', [], 0x2b2, [overlayHeader(0x10, 8, 0, 2, 0), [1, 2, 3, 4], [5, 6], [0, 0x40], [4, 0x10]]];
    yield ['relocation of another kind', [], 0x2b2, [overlayHeader(0x10, 8, 0, 1, 0), [1, 2, 3, 4], [5, 6], [0, 0x20]]];
    yield ['checks pass', [], 0x54a, null, [0]];
    yield ['checks fail twice', [], 0x54a, null, [1]];
    yield ['on the locked volume', [[$logAddresses[0x51a] - 4, 4, 0]]];
}

try {
    $output = overlayFixtureOutput($argv, 'id08_loader');
    if ($output === null) {
        exit(0);
    }
    $image = segmentBinary('ID08');
    $logs = loaderLogs();
    $addresses = array_column($logs, 2, 1);
    $base = loaderBase($logs, $addresses);
    $entries = [];
    foreach (loaderCases($addresses) as $case) {
        [$name, $writes] = $case;
        $override = $case[2] ?? null;
        $caseLogs = $logs;
        if ($override !== null) {
            foreach ($caseLogs as &$log) {
                if ($log[0] === 'jt' && $log[1] === $override) {
                    if (($case[3] ?? null) !== null) {
                        $log[6] = [0 => ['outseq', $case[3]], 1 => 1];
                    }
                    if (isset($case[4])) {
                        $log[7] = $case[4];
                    }
                    break;
                }
            }
            unset($log);
        }
        [$changes, $d0, $a7] = runSegmentCase($image, 0x6, [], [...$base, ...$writes], $caseLogs);
        $entry = ['name' => $name, 'method' => 'load_overlay_from_resource', 'args' => [], 'writes' => $writes, 'changes' => $changes, 'd0' => $d0, 'a7' => $a7];
        if ($override !== null) {
            $entry['call_logs'] = fixtureSegmentLogs($caseLogs);
        }
        $entries[] = $entry;
    }
    writeOverlayFixture([
        'memory_size' => SEGMENT_MEMORY_SIZE, 'a5' => SEGMENT_A5, 'stack_top' => SEGMENT_STACK_TOP,
        'stack_guard' => SEGMENT_STACK_GUARD, 'common_writes' => $base, 'call_logs' => fixtureSegmentLogs($logs), 'cases' => $entries,
    ], $output);
    printf("%d cases\n", count($entries));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
