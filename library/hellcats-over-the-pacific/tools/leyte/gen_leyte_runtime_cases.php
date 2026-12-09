<?php

declare(strict_types=1);

namespace Hellcats\Leyte\RuntimeFixtures;

use Throwable;

use function Hellcats\Runtime\g;
use function Hellcats\Runtime\recordRuntimeCase;
use function Hellcats\Runtime\strncmpCases;

use const Hellcats\Runtime\DIALOG;
use const Hellcats\Runtime\GET_DITEM;
use const Hellcats\Runtime\SET_CTL_VALUE;
use const Hellcats\Runtime\SET_DITEM;

require_once dirname(__DIR__).'/runtime/runtime_fixtures.php';
require_once __DIR__.'/leyte-runtime-map.php';

function storeFailureCases(): iterable
{
    foreach ([0, 1, 0x8000] as $flag) {
        yield ['name' => "report_panel_store_failure flag $flag", 'routine' => 'id04_0482', 'segment' => 'ID04', 'address' => 0x482,
            'args' => [], 'writes' => [[g(-0x151e), 2, $flag], [g(-0xf80), 4, 0x2b000]], 'check' => [[g(-0x151e), 2]],
            'void' => true, 'c_stubs' => ['0x4ba' => [[], 0], '0x4da' => [[4, 2], 0]], 'log_calls' => true];
    }
}

function gateCases(): iterable
{
    foreach ([0, 1, 0x7fff, 0xffff] as $count) {
        yield ['name' => "arm_restore_gate from $count", 'routine' => 'id05_08b2', 'segment' => 'ID05', 'address' => 0x8b2,
            'args' => [], 'writes' => [[g(-0xbc), 2, $count]], 'check' => [[g(-0xbc), 2]], 'void' => true];
    }
}

/** Release the pattern tables, edge pool, raster target and row blocks. */
function renderBuffersCases(): iterable
{
    $slots = [-0x1f60, -0x1f64, -0x1d5c, -0x1d58, -0x1d54];
    $check = array_map(static fn (int $slot): array => [g($slot), 4], $slots);
    foreach ([[1, 1, 1, 1, 1], [0, 1, 0, 1, 0], [1, 0, 1, 0, 1], [0, 0, 0, 0, 0]] as $present) {
        foreach ([[1, 1, 1], [1, 0, 1]] as $rows) {
            $writes = [];
            foreach ($slots as $index => $slot) {
                $block = 0x2d000 + 0x100 * $index;
                $writes[] = [g($slot), 4, $present[$index] ? $block : 0];
                $writes[] = [$block - 8, 4, 0x2e000 + 0x10 * $index];
            }
            foreach ([4, 0x1c, 0x20] as $index => $offset) {
                $block = 0x2d800 + 0x100 * $index;
                $writes[] = [0x2d300 + $offset, 4, $rows[$index] ? $block : 0];
                $writes[] = [$block - 8, 4, 0x2e800 + 0x10 * $index];
            }
            yield ['name' => 'release_render_buffers '.implode($present).' rows '.implode($rows),
                'routine' => 'id06_0858', 'segment' => 'ID06', 'address' => 0x858, 'args' => [], 'writes' => $writes,
                'check' => $check, 'void' => true, 'pascal' => ['0x24a' => [4, null]], 'log_calls' => true];
        }
    }
}

/** The legacy dialog builds its text from synthetic inputs and Toolbox responses. */
function protectionCodeCases(): iterable
{
    $code = 0x2c400;
    $codeText = 0x2c410;
    $other = 0x2c440;
    $otherText = 0x2c450;
    $pairHandle = 0x2c500;
    $pair = 0x2c600;
    foreach ([
        ['codes differ', 0x1234567, 0x0765432, 1], ['equal elsewhere', 5, 5, 1], ['equal on the floppy', 5, 5, 0],
    ] as [$name, $first, $second, $floppy]) {
        $writes = [[$pairHandle, 4, $pair], [$pair, 4, $first], [$pair + 4, 4, $second], [$code, 4, 0], [$other, 4, 0],
            [g(-0x6c), 4, 0x13579bdf], [g(-0xda4), 4, 0x2c700],
            [g(-0x16fe), 2, 0], [g(-0x16fc), 2, 0], [g(-0x16fa), 2, 480], [g(-0x16f8), 2, 640]];
        for ($index = 0; $index < 0x42; ++$index) {
            $writes[] = [g(-0x2c8) + 4 * $index, 4, 0x4c455900 + $index];
        }
        $check = [[$code, 4], [$other, 4], [$pair, 4], [$pair + 4, 4], [g(-0x6c), 4]];
        foreach ([-0x68, -0x54, -0x40] as $buffer) {
            for ($index = 0; $index < 3; ++$index) {
                $writes[] = [g($buffer) + 4 * $index, 4, 0];
            }
            $check[] = [g($buffer), 4];
            $check[] = [g($buffer) + 4, 4];
        }
        yield ['name' => "build_protection_code_strings $name", 'routine' => 'id05_03ba', 'segment' => 'ID05',
            'address' => 0x3ba, 'args' => [$code, $codeText, $other, $otherText], 'void' => true, 'log_calls' => true,
            'zero_stack' => true, 'writes' => $writes, 'trap_specs' => [
                '0xa9a0' => ['sizes' => [2, 4], 'log' => [0, 1], 'result' => [4, [$pairHandle]]],
                '0xa9a3' => ['sizes' => [4], 'log' => [0]],
                '0xa9aa' => ['sizes' => [4], 'log' => [0]],
                '0xa9b0' => ['sizes' => [4], 'log' => [0]],
            ], 'check' => $check,
            'pascal_stubs' => ['0x202' => [6, 2, 0], '0x2da' => [8, 2, 0], '0x2a2' => [4, 0, 0], '0x29a' => [4, 0, 0]],
            'c_stubs' => ['0x33a' => [[], 0x2cb00], '0x562' => [[4, 4], $floppy], '0x572' => [[4, 4], 0]]];
    }
}

function dutyRosterCases(): iterable
{
    $rosterHandle = 0x2c200;
    $records = 0x2d000;
    $settingsHandle = 0x2c500;
    $settings = 0x2c600;
    $ranks = 0x2c300;
    foreach ([
        ['cancel', [3], 0, [2, 7], 3, 15], ['OK unchanged', [1], 0, [0, 5, 11], 4, 16],
        ['OK renamed, ten shown', [1], 1, [], 9, 18], ['OK after other items', [2, 39, 1], 0, [1], 0, 15],
    ] as [$name, $hits, $differ, $retired, $current, $edit]) {
        $writes = [[g(-0x1426), 4, $rosterHandle], [$rosterHandle, 4, $records], [g(-0x142a), 4, $settingsHandle],
            [$settingsHandle, 4, $settings], [$settings + 0x20, 2, $current], [g(-0x1422), 2, 0], [DIALOG + 0xa4, 2, $edit]];
        for ($index = 0; $index < 8; ++$index) {
            $writes[] = [g(-0x103c) + 4 * $index, 4, $ranks + 0x10 * $index];
        }
        for ($index = 0; $index < 12; ++$index) {
            $writes[] = [g(-0xf9c) + 2 * $index, 2, 5 * $index + 3];
        }
        $check = [[g(-0x1422), 2]];
        for ($pilot = 0; $pilot < 20; ++$pilot) {
            $record = $records + 64 * $pilot;
            $writes[] = [$record, 4, 0x50000000 | ((0x41 + $pilot) << 16)];
            $writes[] = [$record + 0x20, 2, (int) in_array($pilot, $retired, true)];
            $writes[] = [$record + 0x22, 2, $pilot % 6];
            for ($index = 0; $index < 14; ++$index) {
                $writes[] = [$record + 0x24 + 2 * $index, 2, ($pilot * 37 + $index * 11) % 23];
            }
            foreach ([0, 0x20, 0x24] as $offset) {
                $check[] = [$record + $offset, 4];
            }
        }
        $items = array_map(static fn (int $index): int => 0x3000 + 4 * $index, range(0, 79));
        $traps = [
            '0xa97c' => ['sizes' => [4, 4, 2], 'log' => [2], 'result' => [4, [DIALOG]]],
            '0xa915' => ['sizes' => [4], 'log' => [0]],
            '0xa991' => ['sizes' => [4, 4], 'log' => [1], 'outs' => [0 => [2, $hits]]],
            '0xa983' => ['sizes' => [4], 'log' => [0]],
            '0xa98d' => GET_DITEM + ['outs' => [2 => [2, [0x10]], 1 => [4, $items], 0 => [8, [[0x00100010, 0x00200020]]]]],
            '0xa98e' => SET_DITEM,
            '0xa98f' => ['sizes' => [4, 4], 'log' => [1]], '0xa990' => ['sizes' => [4, 4], 'log' => [1]],
            '0xa97e' => ['sizes' => [2, 2, 2, 4], 'log' => [0, 1, 2, 3]],
            '0xa9aa' => ['sizes' => [4], 'log' => [0]], '0xa9b0' => ['sizes' => [4], 'log' => [0]],
        ];
        yield ['name' => "run_duty_roster_dialog $name", 'routine' => 'id04_0694', 'segment' => 'ID04',
            'address' => 0x694, 'args' => [], 'log_calls' => true, 'writes' => $writes, 'id01' => true, 'check' => $check,
            'c_stubs' => ['0x4aa' => [[4], 0], '0x512' => [[4], 0x2ca00], '0x33a' => [[], 0], '0x342' => [[], 0],
                '0x54a' => [[], $differ], '0x552' => [[], 0]],
            'pascal' => ['0x28a' => [4, null], '0x292' => [4, null], '0x32a' => [8, null]], 'trap_specs' => $traps];
    }
}

function scenarioDialogCases(): iterable
{
    $settingsHandle = 0x2c500;
    $settings = 0x2c600;
    foreach ([
        ['cancel', [3], [0], 3, 60, 1, [0, 0], 1, [2]],
        ['OK unset', [1], [0, 0, 1, 1, 0, 0], 0, 0, 1, [0, 0], 1, [2]],
        ['change all, box ticked', [11, 7, 0x18, 0x19, 1], [0, 1, 0, 0, 1, 1, 0, 0, 0, 0, 1], 4, 75, 2, [0, 0], 1, [2]],
        ['no radio on, set flags', [9, 0x19, 1], array_fill(0, 14, 0), 2, 40, 1, [1, 1], 0, [2]],
        ['running mission: alert 1 then 2', [1, 1], [1, 0, 0, 1, 0, 1, 0, 0, 0, 0], 5, 50, 3, [0, 1], 3, [1, 2]],
    ] as [$name, $hits, $enabled, $scenario, $fuel, $pilot, $flags, $state, $alerts]) {
        $writes = [[g(-0x142a), 4, $settingsHandle], [$settingsHandle, 4, $settings], [$settings + 0x1e, 2, $scenario],
            [$settings + 0x20, 2, 1], [$settings + 0x22, 2, 60], [$settings + 0x24, 2, 2], [$settings + 0x26, 2, 0],
            [$settings + 0x28, 2, 0], [g(-0x1350), 2, $fuel], [g(-0x1422), 2, $pilot], [g(-0x1408), 2, 0],
            [g(-0x1376), 2, $state], [g(-0x1542), 2, 0], [g(-0x2310), 2, 0], [g(-0x134a), 2, $flags[0]],
            [g(-0x134c), 2, $flags[1]], [g(-0x153e), 2, 1], [g(-0x1334), 2, 0]];
        for ($index = 0; $index < 10; ++$index) {
            $writes[] = [g(-0x1348) + 2 * $index, 2, (int) ($state === 3 && $index === 4)];
        }
        foreach ([[-0x230a, 8, 9], [-0x22fa, 3, 6], [-0x22f4, 2, 0x17]] as [$offset, $count, $first]) {
            for ($index = 0; $index < $count; ++$index) {
                $writes[] = [g($offset) + 2 * $index, 2, $first + $index];
            }
        }
        $traps = [
            '0xa97c' => ['sizes' => [4, 4, 2], 'log' => [2], 'result' => [4, [DIALOG]]],
            '0xa915' => ['sizes' => [4], 'log' => [0]],
            '0xa991' => ['sizes' => [4, 4], 'log' => [1], 'outs' => [0 => [2, $hits]]],
            '0xa983' => ['sizes' => [4], 'log' => [0]],
            '0xa98d' => GET_DITEM + ['outs' => [2 => [2, [4]], 1 => [4, [0x1000, 0x2000, 0x3000]], 0 => [8, [[0x00100010, 0x00200020]]]]],
            '0xa98e' => SET_DITEM, '0xa963' => SET_CTL_VALUE,
            '0xa960' => ['sizes' => [4], 'log' => [0], 'result' => [2, $enabled]],
            '0xa988' => ['sizes' => [4, 2], 'log' => [1], 'result' => [2, $alerts]],
        ];
        $check = [[$settings + 0x1e, 2], [$settings + 0x20, 2], [$settings + 0x22, 2],
            [$settings + 0x24, 2], [$settings + 0x26, 2], [$settings + 0x28, 2],
            [g(-0x1408), 2], [g(-0x1376), 2], [g(-0x1350), 2], [g(-0x2310), 2], [g(-0x1542), 2]];
        yield ['name' => "run_scenario_selection_dialog $name", 'routine' => 'id04_0c52', 'segment' => 'ID04',
            'address' => 0xc52, 'args' => [], 'd0_size' => 2, 'log_calls' => true, 'writes' => $writes, 'check' => $check,
            'c_stubs' => ['0x4aa' => [[4], 0], '0x4fa' => [[], 0], '0x51a' => [[], 0], '0x4c2' => [[2], 0]], 'trap_specs' => $traps];
    }
}

function sessionLockCases(): iterable
{
    $handles = [-0x1270, -0x1256, -0x124e, -0x132a];
    $kept = [-0x126c, -0x1252, -0x124a, -0x1326];
    $pascal = ['0x28a' => [4, null], '0x292' => [4, null]];
    foreach ([0, 1, 2] as $depth) {
        foreach ([0, 1] as $flag) {
            $writes = [[g(-0x1572), 2, $depth], [g(-0x13c6), 2, $flag]];
            $check = [[g(-0x1572), 2]];
            foreach ($handles as $index => $handle) {
                $master = 0x30000 + 0x10 * $index;
                $writes[] = [g($handle), 4, $master];
                $writes[] = [$master, 4, 0xff000000 | (0x123450 + 0x100 * $index)];
                $writes[] = [g($kept[$index]), 4, 0xdeadbeef];
                $check[] = [g($kept[$index]), 4];
            }
            yield ['name' => "lock_session_handles depth $depth flag $flag", 'routine' => 'id02_09e8', 'segment' => 'ID02',
                'address' => 0x9e8, 'args' => [], 'writes' => $writes, 'check' => $check, 'void' => true,
                'pascal' => $pascal, 'log_calls' => true];
            if ($depth > 0 && $flag === 0) {
                yield ['name' => "unlock_session_handles depth $depth", 'routine' => 'id02_0a88', 'segment' => 'ID02',
                    'address' => 0xa88, 'args' => [], 'writes' => $writes, 'check' => [[g(-0x1572), 2]], 'void' => true,
                    'pascal' => $pascal, 'log_calls' => true];
            }
        }
    }
}

function cases(): iterable
{
    yield from strncmpCases();
    yield from storeFailureCases();
    yield from gateCases();
    yield from renderBuffersCases();
    yield from protectionCodeCases();
    yield from dutyRosterCases();
    yield from scenarioDialogCases();
    yield from sessionLockCases();
}

function build(string $root): array
{
    $recorded = [];
    foreach (cases() as $case) {
        $recorded[] = recordRuntimeCase("$root/sources/leyte-gulf-1-0/CODE", $case);
    }

    // Keep the historical generator path in the reference fixture.
    return ['source' => 'tools/leyte/gen_leyte_runtime_cases.py', 'cases' => $recorded];
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        $root = dirname(__DIR__, 2);
        exit(\writeLeyteResult($root, 'godot/tests/leyte/fixtures/runtime_cases.json', build($root),
            'Leyte runtime routine cases', in_array('--check', $argv, true)));
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
