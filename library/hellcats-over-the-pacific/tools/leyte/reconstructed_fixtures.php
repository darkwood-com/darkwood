<?php

declare(strict_types=1);

namespace Hellcats\Leyte\Fixtures;

use Hellcats\Original\Unicorn68k;
use RuntimeException;

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u16;
use function Hellcats\MacResources\u32;
use function Hellcats\Original\fixtureSegmentLogs;
use function Hellcats\Original\runSegmentCase;
use function Hellcats\Original\writeOverlayFixture;

use const Hellcats\Original\SEGMENT_A5;
use const Hellcats\Original\SEGMENT_CODE;
use const Hellcats\Original\SEGMENT_STACK_GUARD;
use const Hellcats\Original\SEGMENT_STACK_TOP;

require_once dirname(__DIR__).'/original/segment_fixtures.php';
require_once dirname(__DIR__).'/mac_resources/hfs.php';

const MEMORY_SIZE = 0x80000;
const SWITCH_CODE = 0x7e000;
const LOGS = 0x40000;

/** Expand the initial A5 world from the Macintosh DATA, ZERO and DREL resources. */
function a5World(string $root): array
{
    $resources = "$root/sources/leyte-gulf-1-0/resources";
    $data = readFile("$resources/DATA/0.bin");
    $zeros = readFile("$resources/ZERO/0.bin");
    $relocations = readFile("$resources/DREL/0.bin");
    $size = 0x2322;
    $base = SEGMENT_A5 - $size;
    $world = '';
    $writes = [];
    $zeroOffset = 0;
    for ($offset = 0; strlen($world) < $size; $offset += 2) {
        $word = u16($data, $offset);
        if ($word === 0) {
            $world .= str_repeat("\0", 2 + u16($zeros, $zeroOffset));
            $zeroOffset += 2;
        } else {
            $writes[] = [$base + strlen($world), 2, $word];
            $world .= pack('n', $word);
        }
    }
    if (strlen($world) !== $size) {
        throw new RuntimeException('Unexpected size of the Leyte A5 world.');
    }
    for ($offset = 0; $offset < strlen($relocations); $offset += 2) {
        $cell = u16($relocations, $offset);
        $cell += SEGMENT_A5 - ($cell >= 0x8000 ? 0x10000 : 0);
        $writes[] = [$cell, 4, (u32($world, $cell - $base) + SEGMENT_A5) & 0xffffffff];
    }

    return $writes;
}

/** Lay out synthetic call logs and apply the case-specific return values and out parameters. */
function caseLogs(array $standIns, array $returns, array $pointers): array
{
    $logs = [];
    foreach ($standIns as $index => $stub) {
        [$kind, $address, $widths, $pascal, $resultSize] = $stub;
        $entry = [$kind, $address, LOGS + 0x400 * $index + 4, $widths, $pascal, $resultSize,
            $pointers[$kind][$address] ?? $stub[5] ?? []];
        if (isset($returns[$kind][$address])) {
            $entry[] = $returns[$kind][$address];
        }
        $logs[] = $entry;
    }

    return $logs;
}

/** Record memory changes against Leyte's original CODE, using synthetic inputs only. */
function recordCases(string $root, string $segment, array $routines, array $standIns, iterable $cases, array $portVars = []): array
{
    if (LOGS + 0x400 * count($standIns) > SWITCH_CODE) {
        throw new RuntimeException('Call logs overlap the Leyte switch helpers.');
    }
    $code = "$root/sources/leyte-gulf-1-0/CODE";
    $binary = readFile("$code/$segment.bin");
    $images = [SWITCH_CODE => readFile("$code/ID01.bin")];
    foreach ([0x2a => 0x96, 0x32 => 0xaa, 0x3a => 0xbe] as $slot => $target) {
        $images[SEGMENT_A5 + $slot] = pack('nN', 0x4ef9, SWITCH_CODE + $target);
    }
    $entries = [];
    foreach ($cases as $case) {
        [$name, $method, $args, $frame, $writes, $returns, $pointers] = $case;
        $options = $case[7] ?? [];
        $routine = $routines[$method];
        $logs = caseLogs($standIns, $returns, $pointers);
        $realRoutines = [$routine, ...($options['real'] ?? [])];
        $active = array_filter($logs, static fn (array $log): bool => $log[0] !== 'local' || !in_array($log[1], $realRoutines, true));
        $caseImages = $images;
        if (isset($options['code2Slots'])) {
            $code2Address = 0x10000;
            $caseImages[$code2Address] = readFile("$code/ID02.bin");
            foreach ($options['code2Slots'] as $slot => $target) {
                $caseImages[SEGMENT_A5 + $slot] = pack('nN', 0x4ef9, $code2Address + $target);
            }
        }
        try {
            [$changes, $d0, $a7] = runSegmentCase($binary, $routine, $frame, $writes, $active, $caseImages, MEMORY_SIZE,
                stopBefore: isset($options['stopAfterFirstCall']) ? [SEGMENT_CODE + $options['stopAfterFirstCall'], 1] : null,
                clearFlags: true, instructionLimit: $options['instructionLimit'] ?? Unicorn68k::DEFAULT_INSTRUCTION_LIMIT);
        } catch (RuntimeException $error) {
            throw new RuntimeException("$name: ".$error->getMessage(), previous: $error);
        }
        $entry = [
            'name' => $name, 'method' => $method, 'args' => $args, 'writes' => $writes,
            'changes' => $changes, 'call_logs' => fixtureSegmentLogs($logs),
        ];
        if ($options['recordStackPointer'] ?? true) {
            $entry['a7'] = $a7;
        }
        if (isset($options['d0Mask'])) {
            $entry['d0'] = $d0 & $options['d0Mask'];
            $entry['d0_mask'] = $options['d0Mask'];
        }
        $entries[] = $entry;
    }

    return ['memory_size' => MEMORY_SIZE, 'a5' => SEGMENT_A5, 'stack_top' => SEGMENT_STACK_TOP,
        'stack_guard' => SEGMENT_STACK_GUARD, 'port_vars' => (object) $portVars, 'common_writes' => [], 'cases' => $entries];
}

function outputCases(string $root, string $segment, array $fixture, bool $check): int
{
    $relative = 'godot/tests/leyte/port/fixtures/'.strtolower($segment).'_reconstructed_cases.json';
    $path = "$root/$relative";
    $count = count($fixture['cases']);
    if ($check) {
        $text = json_encode($fixture, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES)."\n";
        $ok = is_file($path) && readFile($path) === $text;
        printf("%s Leyte %s reconstructed cases: %s (%d cases)\n", $ok ? 'PASS' : 'FAIL', $segment, $relative, $count);
        return $ok ? 0 : 1;
    }

    writeOverlayFixture($fixture, $path);
    printf("wrote %s (%d cases)\n", $relative, $count);
    return 0;
}
