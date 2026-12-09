<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/segment_fixtures.php';

const DATA = 0x10000;
const DIALOG = 0x11000;
const RECORD_HANDLE = 0x11200;
const RECORD = 0x11240;
const ROM = 0x12000;
const ADDRESS_BUS = 0x12100;
const LOGS = 0x14000;

function glueLogs(array $stubs): array
{
    $logs = [];
    foreach ($stubs as $index => $stub) {
        $logs[] = [$stub[0], $stub[1], LOGS + 0x200 * $index + 4, ...array_slice($stub, 2)];
    }

    return $logs;
}

function id09Logs(): array
{
    return glueLogs([
        ['trap_a0', 0xa260, [], false, 0, ['d0' => true, 'block' => 0x1e, 'out' => [[0x34, 2, 0xffff], [0x16, 2, 0x8123]]], [0]],
        ['trap_a0', 0xa207, [], false, 0, ['d0' => true, 'block' => 0x1e, 'out' => [[0x5a, 4, 0x11112222]]], [0]],
        ['trap_a0', 0xa000, [], false, 0, ['block' => 8, 'out' => [[0x18, 2, 0x1234]]], [0]],
    ]);
}

function id08Logs(): array
{
    return glueLogs([
        ['trap', 0xa97c, [4, 4, 2], true, 4, []], ['jt', 0x48a, [4], false, 0, []], ['trap', 0xa873, [4], true, 0, []],
        ['trap', 0xa870, [4], true, 0, [0 => ['out', (60 << 16) | 90]]], ['trap', 0xa982, [4], true, 0, []],
        ['jt', 0x30a, [4, 4, 4, 2, 4, 4, 4], true, 0, [0 => ['out', [0x01004845, 0x4c4c0007, 0x00000548, 0x454c4c21]], 2 => 1]],
        ['jt', 0x4d2, [4, 4], false, 0, []], ['local', 0x6, [], false, 0, []],
    ]);
}

function machineLowMemory(array $settings): array
{
    $settings += ['rom8' => 0, 'rom9' => 0, 'rom85' => 0x3fff, 'hardware' => 0x9000, 'cpu' => 2, 'keyboard' => 0xb,
        'appleTalk' => 0, 'serial' => 1, 'boot' => 0xffff, 'fcbLength' => 0x5e];

    return [
        [0x2ae, 4, ROM], [ROM + 8, 1, $settings['rom8']], [ROM + 9, 1, $settings['rom9']],
        [0x28e, 2, $settings['rom85'] & 0xffff], [0xb22, 2, $settings['hardware'] & 0xffff], [0x12f, 1, $settings['cpu']],
        [0x21e, 1, $settings['keyboard']], [0x291, 1, $settings['appleTalk']], [0x1fb, 1, $settings['serial']],
        [0x2dc, 4, ADDRESS_BUS], [ADDRESS_BUS + 7, 1, 0x35], [0x210, 2, $settings['boot']],
        [0x3f6, 2, $settings['fcbLength'] & 0xffff], [0xa58, 2, 2],
    ];
}

function logsWithResult(array $logs, int $opcode, array $values): array
{
    foreach ($logs as &$entry) {
        if ($entry[0] === 'trap_a0' && $entry[1] === $opcode) {
            $entry[7] = $values;
            break;
        }
    }
    unset($entry);

    return $logs;
}

function id09Cases(array $logs): iterable
{
    $environments = [
        ['Mac II, HFS', [], null],
        ['Plus, MFS', ['rom85' => -1, 'fcbLength' => -1, 'cpu' => 0, 'keyboard' => 3], null],
        ['unknown ROM', ['rom9' => 0xff, 'keyboard' => 0x55], null],
        ['ROM version 1', ['rom8' => 1, 'cpu' => 1, 'keyboard' => 2], null],
        ['ROM version 3', ['rom8' => 3, 'cpu' => 3, 'keyboard' => 0x13, 'appleTalk' => 0x80], null],
        ['SE with FPU flag', ['rom85' => 0x7fff, 'hardware' => -0x7000, 'keyboard' => 1, 'serial' => 2], null],
        ['GetFCBInfo fails', [], logsWithResult($logs, 0xa260, [0xffffffd6])],
        ['GetVolInfo fails', [], logsWithResult($logs, 0xa207, [0xffffffc9])],
        ['OpenWD fails', [], logsWithResult($logs, 0xa260, [0, 0xffffffcc])],
    ];
    $environment = [];
    for ($index = 0; $index < 5; ++$index) {
        $environment[] = [DATA + 4 * $index, 4, 0xeeeeeeee];
    }
    foreach ($environments as [$name, $settings, $override]) {
        yield ["SysEnvirons fallback: $name", 'sysenvirons_glue_fallback', 0x48, [[4, DATA], [2, 1]], [1, DATA],
            [...machineLowMemory($settings), ...$environment], $override, null];
    }
    foreach (['FSOpen' => null, 'FSOpen fails' => logsWithResult($logs, 0xa000, [0xffffffd5])] as $name => $override) {
        yield [$name, 'fsopen_glue', 0x2a6, [[4, DATA + 0x40], [2, 0xfffe], [4, DATA + 0x80]],
            [DATA + 0x80, 0xfffe, DATA + 0x40], [], $override, 0xffff];
    }
}

function id08Cases(array $logs): iterable
{
    $writes = [[SEGMENT_A5 - 0x160c, 4, 0x11300], [SEGMENT_A5 - 0x13ac, 4, RECORD_HANDLE],
        [RECORD_HANDLE, 4, RECORD], [DIALOG + 0x10, 4, (40 << 16) | 70]];
    yield ['bootstrap: file chosen', 'bootstrap_window_and_load_overlay', 0x39c, [], [], $writes, $logs, null];
    $logs[5][6] = [0 => ['out', [0, 0, 0, 0]], 2 => 1];
    yield ['bootstrap: cancelled', 'bootstrap_window_and_load_overlay', 0x39c, [], [], $writes, $logs, null];
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_id08_09_glue_cases.php [OUTPUT_DIRECTORY]\n";
        exit(0);
    }
    if ($argc > 2) {
        throw new \InvalidArgumentException('Specify at most one output directory.');
    }
    $directory = $argv[1] ?? dirname(__DIR__, 2).'/godot/tests/original/port/fixtures';
    $id09 = id09Logs();
    $id08 = id08Logs();
    foreach ([
        ['ID09', 'id09_glue_cases.json', $id09, id09Cases($id09)],
        ['ID08', 'id08_bootstrap_cases.json', $id08, id08Cases($id08)],
    ] as [$segment, $file, $logs, $cases]) {
        $image = segmentBinary($segment);
        $base = clearedFixtureBuffers([DATA => 0x3000, LOGS => 0x200 * count($logs), SEGMENT_A5 - 0x2000 => 0x2000]);
        $entries = [];
        foreach ($cases as [$name, $method, $routine, $frame, $args, $writes, $override, $mask]) {
            [$changes, $d0, $a7] = runSegmentCase($image, $routine, $frame, [...$base, ...$writes], $override ?? $logs);
            $entry = ['name' => $name, 'method' => $method, 'args' => $args, 'writes' => $writes, 'changes' => $changes, 'a7' => $a7];
            if ($override !== null) {
                $entry['call_logs'] = fixtureSegmentLogs($override);
            }
            if ($mask !== null) {
                $entry['d0'] = $d0 & $mask;
                $entry['d0_mask'] = $mask;
            }
            $entries[] = $entry;
        }
        writeOverlayFixture([
            'memory_size' => SEGMENT_MEMORY_SIZE, 'a5' => SEGMENT_A5, 'stack_top' => SEGMENT_STACK_TOP,
            'stack_guard' => SEGMENT_STACK_GUARD, 'common_writes' => $base, 'call_logs' => fixtureSegmentLogs($logs), 'cases' => $entries,
        ], "$directory/$file");
        printf("%s: %d cases\n", $file, count($entries));
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
