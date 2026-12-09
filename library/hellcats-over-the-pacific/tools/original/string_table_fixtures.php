<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/segment_fixtures.php';

const STRING_DATA = 0x10000;
const STRING_HANDLE = 0x18000;
const STRING_LOGS = 0x19000;

function stringTableCases(): iterable
{
    foreach (range(0, 2) as $variant) {
        $strings = pack('n', 120);
        for ($index = 0; $index < 120; ++$index) {
            $text = match (($index + $variant) % 6) {
                0 => "Plain string $index", 1 => 'Line\\rbreak\\tand tab '.$index, 2 => '\\pPascal\\r '.$index,
                3 => '', 4 => $index % 2 ? 'back\\slash\\q\\' : '\\', 5 => '\\p',
            };
            $strings .= chr(strlen($text)).$text;
        }
        $writes = [[STRING_HANDLE, 4, STRING_DATA], ...segmentByteWrites(STRING_DATA, $strings)];
        foreach (['load_str129_string_table' => 0x6, 'init_string_pointer_groups' => 0x190] as $method => $address) {
            yield ["$method, layout $variant", $method, $address, [], [], $writes, null];
        }
    }
}

/** Replay STR# 129 decoding with the original switch and memmove helpers. */
function stringTableFixture(
    string $code7,
    string $code1,
    string $code2,
    int $memmoveSlot = 0x4fa,
    int $lockSlot = 0x272,
    int $worldSize = 0x2300,
): array {
    $id01 = 0x34000;
    $id02 = 0x35000;
    $base = [
        ...clearedFixtureBuffers([STRING_DATA => 0x2000, STRING_HANDLE => 0x10, STRING_LOGS => 0x600, SEGMENT_A5 - $worldSize => $worldSize]),
        [STRING_LOGS, 4, STRING_HANDLE],
        [SEGMENT_A5 + 0x3a, 2, 0x4ef9], [SEGMENT_A5 + 0x3c, 4, $id01 + 0xbe],
        [SEGMENT_A5 + $memmoveSlot, 2, 0x4ef9], [SEGMENT_A5 + $memmoveSlot + 2, 4, $id02 + 0x24a],
    ];
    $logs = [['trap', 0xa9a0, STRING_LOGS + 4, [2, 4], true, 4, []], ['jt', $lockSlot, STRING_LOGS + 0x104, [4], true, 0, []]];
    $helpers = [$id01 => substr($code1, 0, 0x22e), $id02 => $code2];
    $entries = [];
    foreach (stringTableCases() as [$name, $method, $routine, $frame, $args, $writes]) {
        [$changes] = runSegmentCase($code7, $routine, $frame, [...$base, ...$writes], $logs, $helpers);
        $entries[] = ['name' => $name, 'method' => $method, 'args' => $args, 'writes' => $writes, 'changes' => $changes];
    }

    return [
        'memory_size' => SEGMENT_MEMORY_SIZE, 'a5' => SEGMENT_A5, 'stack_top' => SEGMENT_STACK_TOP,
        'stack_guard' => SEGMENT_STACK_GUARD, 'common_writes' => $base, 'call_logs' => fixtureSegmentLogs($logs), 'cases' => $entries,
    ];
}
