<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/segment_fixtures.php';

const PROTECTION_DATA = 0x10000;
const PROTECTION_TABLE = 0x11000;
const PROTECTION_CODES = 0x11100;
const PROTECTION_OVERLAY = 0x12000;
const PROTECTION_OUTPUT = 0x13000;
const PROTECTION_LOGS = 0x14000;
const PROTECTION_KEY = [0x13, 0x85, 0x27, 0x9a, 0x61, 0x0c, 0x7e, 0x44, 0xf0, 0x39];
const PROTECTION_RESPONSES = ['ALPHA', 'BRAVO7', 'Q', 'DELTAFOX'];

function protectionBase(bool $includeLog = true): array
{
    $buffers = [PROTECTION_DATA => PROTECTION_OUTPUT + 0x100 - PROTECTION_DATA];
    if ($includeLog) {
        $buffers[PROTECTION_LOGS] = 0x100;
    }
    $buffers[SEGMENT_A5 - 0x100] = 0x100;
    $writes = [
        ...clearedFixtureBuffers($buffers),
        [SEGMENT_A5 - 0x6c, 4, 12345], [SEGMENT_A5 - 0xba, 4, PROTECTION_TABLE],
        [SEGMENT_A5 - 0xb6, 2, count(PROTECTION_RESPONSES)],
    ];
    foreach (PROTECTION_KEY as $index => $byte) {
        $writes[] = [SEGMENT_A5 - 0x2c + $index, 1, $byte];
    }
    foreach (PROTECTION_RESPONSES as $index => $response) {
        $record = PROTECTION_TABLE + 12 * $index;
        $code = PROTECTION_CODES + 0x20 * $index;
        array_push($writes, [$record, 4, $code], [$record + 4, 2, strlen($response)], [$record + 6, 2, 100 + $index],
            [$record + 8, 2, 200 + $index], [$record + 10, 2, 300 + $index]);
        foreach (str_split($response) as $position => $character) {
            $writes[] = [$code + $position, 1, (ord($character) + (PROTECTION_KEY[$position] & 0x7f)) & 0xff];
        }
    }
    for ($index = 0; $index < 0x100; ++$index) {
        $writes[] = [PROTECTION_OVERLAY + $index, 1, ($index * 7) & 0xff];
    }

    return $writes;
}

function id05Case(string $name, string $method, int $routine, array $widths, array $args, array $writes, array $fields, ?array $stackArgs = null): array
{
    $truncate = static fn (int $width, int $value): int => $value & ((1 << (8 * $width)) - 1);
    $frame = array_map(static fn (int $width, int $value): array => [$width, $truncate($width, $value)], $widths, $stackArgs ?? $args);
    $writes = array_map(static fn (array $write): array => [$write[0], $write[1], $truncate($write[1], $write[2])], $writes);

    return [$name, $method, $routine, $frame, array_map(static fn (int $value): int => $value & 0xffffffff, $args), $writes, $fields];
}
