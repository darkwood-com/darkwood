<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id04_dialog_fixtures.php';

const SUMMARY_TEXT_HANDLE = 0x11e00;
const SUMMARY_TEXT = 0x12100;
const SUMMARY_CONTROL = 0x11e80;
const SUMMARY_SETTINGS_HANDLE = 0x12200;
const SUMMARY_SETTINGS = 0x12240;
const SUMMARY_WINDOW = 0x12280;
const SUMMARY_PARAMETER = 0x11b80;

function summaryHits(array $items): array
{
    return [0 => ['outseq', $items, 2]];
}

function summaryStubs(): array
{
    return [
        ['trap', 0xa97c, [4, 4, 2], true, 4], ['jt', 0x472, [4], false, 0],
        ['trap', 0xa8a8, [2, 2, 4], true, 0, [2 => 2]], ['trap', 0xa874, [4], true, 0, [0 => ['out', 0x11f00]]],
        ['trap', 0xa9d2, [4, 4], true, 4, [0 => 2, 1 => 2]],
        ['trap', 0xa954, [4, 2, 2, 2, 2, 1, 4, 4, 4], true, 4, [7 => 2]],
        ['trap', 0xa9d0, [4], true, 0], ['jt', 0x4ea, [4, 4, 4], false, 0],
        ['trap', 0xa975, [], true, 4], ['trap', 0xa991, [4, 4], true, 0, summaryHits([2, 4, 3])],
        ['trap', 0xa983, [4], true, 0], ['trap', 0xa9cd, [4], true, 0], ['trap', 0xa955, [4], true, 0],
        ['jt', 0x52a, [4, 4], false, 0], ['jt', 0x4a2, [4, 4], false, 0], ['jt', 0x2fa, [4], false, 0],
        ['jt', 0x512, [4, 4], false, 0], ['jt', 0x302, [4], false, 0], ['trap', 0xa8a3, [4], true, 0, [0 => 2]],
        ['trap', 0xa928, [4], true, 0, [0 => 2]], ['local', 0x1b8, [4, 2, 2], false, 0],
        ['local', 0x21d6, [4, 2, 2], false, 0],
    ];
}

function summaryWrites(array $dialogLogs, array $logs, array $addresses): array
{
    $a5 = SEGMENT_A5;
    $trap = $addresses['trap'];
    $writes = [
        [$trap[0xa97c] - 4, 4, ID04_DIALOG], [$trap[0xa9d2] - 4, 4, SUMMARY_TEXT_HANDLE],
        [SUMMARY_TEXT_HANDLE, 4, SUMMARY_TEXT], [SUMMARY_TEXT + 0x18, 2, 12],
        [$trap[0xa954] - 4, 4, SUMMARY_CONTROL], [$trap[0xa975] - 4, 4, 0x12345],
        [$addresses['local'][0x21d6] - 4, 4, 1], [$addresses['jt'][0x2fa] - 4, 4, 0x11d40],
        [$a5 - 0x13ac, 4, SUMMARY_SETTINGS_HANDLE], [SUMMARY_SETTINGS_HANDLE, 4, SUMMARY_SETTINGS],
        [SUMMARY_SETTINGS + 0x20, 2, 3], [$a5 - 0x14ca, 4, SUMMARY_WINDOW],
        [$a5 - 0xe5e, 4, 0x11cc0], [$a5 - 0x13a4, 2, 1],
    ];
    for ($index = 0; $index < 12; ++$index) {
        $writes[] = [$a5 - 0x13a2 + 2 * $index, 2, 100 + $index];
    }
    for ($index = 0; $index < 12; ++$index) {
        $writes[] = [$a5 - 0x12ce + 2 * $index, 2, $index * 3 - 4];
    }

    return [
        ...id04DialogWrites($dialogLogs),
        ...clearedFixtureBuffers([0x12000 => 0x400]),
        ...id04ExtendedLogWrites($dialogLogs, $logs),
        ...id04MaskedWrites($writes),
    ];
}

function summaryCases(int $advanceResult): iterable
{
    $a5 = SEGMENT_A5;
    yield ['pilot 2, OK', 2, 0, [], [3]];
    yield ['pilot 0, item 1', 0, 0, [], [2, 1]];
    yield ['mission, phase 3, items 2 4 3', -1, 3, [], null];
    yield ['mission over, ended', -1, 1, [[$a5 - 0x14c4, 2, 1]], [4, 1]];
    yield ['mission, early death, ended', -1, 0x101, [[$a5 - 0x12b4, 2, 0]], [1]];
    yield ['mission running, confirmed', -1, 1, [[$a5 - 0x12f8, 2, 4], [$a5 - 0x12ce + 6, 2, 1]], [4, 1]];
    yield ['mission running, nothing to report', -1, 0, [[$a5 - 0x12f8, 2, 4], [$a5 - 0x14c0, 2, 1]], [1]];
    yield ['mission, phase 3, no advance', -1, 3, [[$advanceResult, 4, 0]], [3]];
    yield ['state 2, skipped', -1, 0, [[$a5 - 0x12f8, 2, 2]], null];
    yield ['state 2, pilot 3', 3, 2, [[$a5 - 0x12f8, 2, 2]], [1]];
}

try {
    $dialogStubs = id04DialogStubs();
    $dialogLogs = id04CallLogs($dialogStubs);
    $logs = id04CallLogs([...$dialogStubs, ...summaryStubs()]);
    $addresses = id04LogAddresses($logs);
    $base = summaryWrites($dialogLogs, $logs, $addresses);
    $cases = (static function () use ($logs, $addresses): iterable {
        foreach (summaryCases($addresses['local'][0x21d6] - 4) as [$name, $pilot, $phase, $writes, $items]) {
            $args = [$pilot & 0xffff, $phase & 0xffff, SUMMARY_PARAMETER];
            $frame = [[2, $args[0]], [2, $args[1]], [4, $args[2]]];
            $fields = ['d0' => 0xffff, 'd0_mask' => 0xffff, 'a7' => true];
            if ($items !== null) {
                $fields['call_logs'] = id04OverrideLogs($logs, ['trap' => [0xa991 => [summaryHits($items), null]]]);
            }
            yield [$name, 'show_mission_summary_dialog', 0x2de6, $frame, $args, $writes, $fields];
        }
    })();
    recordId04Fixture($argv, 'summary', $base, $logs, $cases);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
