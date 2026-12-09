<?php

declare(strict_types=1);

namespace Fury\Mac;

use RuntimeException;

require_once __DIR__.'/hfs.php';

/** Read map entries in order, preserving the original payloads and names. */
function parseResourceFork(string $fork): array
{
    $dataOffset = u32($fork, 0);
    $mapOffset = u32($fork, 4);
    $data = bytesAt($fork, $dataOffset, u32($fork, 8));
    $map = bytesAt($fork, $mapOffset, u32($fork, 12));
    $typeBase = u16($map, 24);
    $nameBase = u16($map, 26);
    $typeCount = u16($map, $typeBase);
    if ($typeCount === 0xFFFF) {
        return [];
    }

    $entries = [];
    for ($typeIndex = 0; $typeIndex <= $typeCount; ++$typeIndex) {
        $typeOffset = $typeBase + 2 + 8 * $typeIndex;
        $type = macRoman(bytesAt($map, $typeOffset, 4));
        $referenceCount = u16($map, $typeOffset + 4);
        $referenceBase = $typeBase + u16($map, $typeOffset + 6);
        for ($index = 0; $index <= $referenceCount; ++$index) {
            $reference = $referenceBase + 12 * $index;
            if ($reference + 12 > strlen($map)) {
                throw new RuntimeException("Truncated resource reference: $type/$index");
            }
            $id = u16($map, $reference);
            if ($id >= 0x8000) {
                $id -= 0x10000;
            }
            $nameOffset = u16($map, $reference + 2);
            $attributesAndOffset = u32($map, $reference + 4);
            $offset = $attributesAndOffset & 0xFFFFFF;
            $length = u32($data, $offset);
            $rawName = null;
            if ($nameOffset !== 0xFFFF) {
                $position = $nameBase + $nameOffset;
                $rawName = bytesAt($map, $position + 1, ord(bytesAt($map, $position, 1)));
            }
            $entries[] = [
                'type' => $type, 'id' => $id,
                'name' => $rawName === null ? null : macRoman($rawName),
                'name_bytes_hex' => $rawName === null ? null : bin2hex($rawName),
                'attributes' => $attributesAndOffset >> 24,
                'payload_offset' => $dataOffset + $offset + 4,
                'size' => $length,
                'payload' => bytesAt($data, $offset + 4, $length),
            ];
        }
    }

    return $entries;
}

function readAppleDoubleFork(string $bytes): array
{
    if (strlen($bytes) < 26 || u32($bytes, 0) !== 0x00051607) {
        throw new RuntimeException('Not an AppleDouble file');
    }
    $count = u16($bytes, 24);
    for ($index = 0; $index < $count; ++$index) {
        $entry = 26 + 12 * $index;
        if (u32($bytes, $entry) === 2) {
            $offset = u32($bytes, $entry + 4);

            return [bytesAt($bytes, $offset, u32($bytes, $entry + 8)), $offset];
        }
    }
    throw new RuntimeException('AppleDouble has no resource-fork entry');
}
