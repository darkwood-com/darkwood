<?php

declare(strict_types=1);

namespace Fury\Mac;

use RuntimeException;

/** Parse the CODE 0 header and its eight-byte jump-table entries. */
function readCodeJumpTable(string $code): array
{
    if (strlen($code) < 16) {
        throw new RuntimeException('Truncated CODE 0 header');
    }
    $header = unpack('Nsize/Nbase', $code, 8);
    $count = intdiv($header['size'], 8);
    if (strlen($code) < 16 + 8 * $count) {
        throw new RuntimeException('Truncated CODE 0 jump table');
    }
    $entries = [];
    for ($index = 0; $index < $count; ++$index) {
        $entries[] = unpack('noffset/nmove/nsegment/ntrap', $code, 16 + 8 * $index);
    }

    return [$header['base'], $entries];
}
