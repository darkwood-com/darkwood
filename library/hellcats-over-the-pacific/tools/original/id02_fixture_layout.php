<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/segment_fixtures.php';

const ID02_DATA = 0x10000;
const ID02_POOL = 0x11000;
const ID02_SOUND_BUFFER = 0x12000;
const ID02_PORT = 0x13000;
const ID02_COLOUR_TABLE = 0x13100;
const ID02_EXTRA_COLOURS = 0x13200;

function id02MaskedWrites(array $writes): array
{
    return array_map(static fn (array $write): array => [$write[0], $write[1], $write[2] & ((1 << (8 * $write[1])) - 1)], $writes);
}

function id02BaseWrites(): array
{
    $a5 = SEGMENT_A5;
    $extra = [[0x4000, 0, 0xff00], [0xff00, 0x8000, 0], [0x8000, 0xc000, 0x4000]];
    $fixed = [[0, 0, 0], [0xff00, 0xff00, 0xff00], [0xc000, 0xc000, 0xc000], [0x8000, 0, 0],
        [0, 0x4000, 0], [0x4000, 0x4000, 0x4000], [0, 0, 0xc000], [0x8000, 0x8000, 0x8000]];
    $writes = [
        [0x904, 4, $a5], [0x266, 4, ID02_SOUND_BUFFER], [0x196, 4, 0x55555555],
        [$a5 - 0x35c, 4, 0x33bc4], [$a5 - 0xc38, 2, 1], [$a5 - 0x1372, 2, 640], [$a5 - 0x1370, 2, -481],
        [$a5 - 0x149e, 4, 0x1400], [$a5 - 0x137a, 2, 8], [$a5 - 0x160c, 4, ID02_PORT],
        [$a5 - 0x14b2, 4, ID02_COLOUR_TABLE], [ID02_COLOUR_TABLE + 6, 2, 0x77],
        [$a5 - 0x14a6, 4, ID02_EXTRA_COLOURS], [$a5 - 0x14a2, 2, count($extra)],
    ];
    foreach ([$a5 - 0x350 => $fixed, ID02_EXTRA_COLOURS => $extra] as $base => $colours) {
        foreach ($colours as $index => $rgb) {
            foreach ($rgb as $component => $value) {
                $writes[] = [$base + 6 * $index + 2 * $component, 2, $value];
            }
        }
    }
    // A playing node and a free list for each of the two channels.
    for ($channel = 0; $channel < 2; ++$channel) {
        $base = ID02_POOL + 0x20 * 16 * $channel;
        $record = $a5 - 0x7d0 + 0x238 * $channel;
        array_push($writes, [$record, 4, $base], [$record + 4, 4, $base + 0x20], [$base + 8, 4, $a5 - 0xc26]);
        for ($index = 0; $index < 16; ++$index) {
            $node = $base + 0x20 * $index;
            $writes[] = [$node + 0x14, 4, $node + 0x20];
        }
    }

    return id02MaskedWrites($writes);
}

function id02CallLogs(array $stubs, int $base, int $stride): array
{
    $logs = [];
    foreach ($stubs as $index => $stub) {
        [$kind, $key, $sizes, $pascal, $result] = $stub;
        $logs[] = [$kind, $key, $base + $stride * $index + 4, $sizes, $pascal, $result, $stub[5] ?? [], ...array_slice($stub, 6)];
    }

    return $logs;
}

function id02LogResults(array $logs): array
{
    $addresses = [];
    foreach ($logs as [$kind, $key, $base]) {
        $addresses[$kind][$key] = $base - 4;
    }

    return $addresses;
}

function id02Case(string $name, string $method, int $routine, array $frame, array $args, array $writes = [], array $fields = []): array
{
    return [$name, $method, $routine, $frame, array_map(static fn (int $arg): int => $arg & 0xffffffff, $args), id02MaskedWrites($writes), $fields];
}

function id02DeviceWrites(int $record, int $index, int $top, int $left, int $bottom, int $right, int $depth = 8, int $flags = 1, int $kind = 2): array
{
    $pixmap = $record + 0x90;

    return [
        [$record + 0x80, 4, $record], [$record + 4, 2, $kind], [$record + 0x14, 1, $flags], [$record + 0x16, 4, $record + 0x88],
        [$record + 0x88, 4, $pixmap], [$pixmap, 4, 0x400000 + 0x10000 * $index],
        [$pixmap + 4, 2, 0x8000 | (0x280 + 0x40 * $index)], [$pixmap + 6, 2, $top], [$pixmap + 8, 2, $left],
        [$pixmap + 10, 2, $bottom], [$pixmap + 12, 2, $right], [$pixmap + 0x20, 2, $depth],
    ];
}
