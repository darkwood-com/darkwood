<?php

declare(strict_types=1);

namespace Fury\Mac;

use InvalidArgumentException;
use OutOfBoundsException;
use RuntimeException;

/**
 * Rebuild the globals below A5 from the confirmed CODE 1:0x48 startup sequence.
 *
 * DATA 0 supplies the words, ZERO 0 supplies the byte count after each zero word,
 * and CODE 0 gives the workspace size. DREL 0 lists the signed offsets that
 * will require relocation once the caller has chosen an A5 address.
 *
 * @return array{string, list<int>} The world beginning at A5 - strlen(world) and relocation offsets.
 */
function belowA5(string $edition, ?string $extracted = null): array
{
    if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/D', $edition)) {
        throw new InvalidArgumentException('Invalid edition name');
    }
    $base = ($extracted ?? dirname(__DIR__, 2).'/sources/extracted').'/'.$edition;
    $read = static function (string $type) use ($base): string {
        $path = "$base/$type/0.bin";
        $resource = @file_get_contents($path);
        if ($resource === false) {
            throw new RuntimeException("Cannot read $path");
        }

        return $resource;
    };
    $code = $read('CODE');
    $data = $read('DATA');
    $zero = $read('ZERO');
    $relocationBytes = $read('DREL');
    if (strlen($code) < 8 || strlen($data) % 2 !== 0 || strlen($relocationBytes) % 2 !== 0) {
        throw new RuntimeException('Truncated A5 workspace resources');
    }

    $below = unpack('N', $code, 4)[1];
    $world = '';
    $zeroOffset = 0;
    for ($index = 0, $length = strlen($data); $index < $length; $index += 2) {
        $word = substr($data, $index, 2);
        $world .= $word;
        if ($word === "\0\0") {
            if ($zeroOffset + 2 > strlen($zero)) {
                throw new RuntimeException('Truncated ZERO 0 resource');
            }
            $world .= str_repeat("\0", unpack('n', $zero, $zeroOffset)[1]);
            $zeroOffset += 2;
        }
        if (strlen($world) > $below) {
            throw new RuntimeException("DATA 0 + ZERO 0 expand beyond CODE 0's $below bytes");
        }
    }
    if (strlen($world) !== $below) {
        throw new RuntimeException('DATA 0 + ZERO 0 expand to '.strlen($world)." bytes, CODE 0 says $below");
    }
    $relocations = array_values(array_map(
        static fn (int $offset): int => $offset >= 0x8000 ? $offset - 0x10000 : $offset,
        unpack('n*', $relocationBytes),
    ));

    return [$world, $relocations];
}

function sliceA5(string $world, int $offset, int $length): string
{
    $size = strlen($world);
    $start = $size + $offset;
    if ($length < 0 || $start < 0 || $start > $size || $length > $size - $start) {
        throw new OutOfBoundsException(sprintf('A5%+d + %d is outside the %d-byte world', $offset, $length, $size));
    }

    return substr($world, $start, $length);
}
