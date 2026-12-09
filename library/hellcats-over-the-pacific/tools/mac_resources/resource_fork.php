<?php

declare(strict_types=1);

namespace Hellcats\MacResources;

use RuntimeException;

require_once __DIR__.'/hfs.php';

/** Read entries in the resource map's order. Payloads are returned as raw bytes. */
function parseResourceFork(string $fork, bool $inspection = false): array
{
    $dataOffset = u32($fork, 0);
    $mapOffset = u32($fork, 4);
    // Inventory inspection diagnoses damaged dumps against the file, even
    // when the declared section lengths are wrong.
    $data = $inspection ? substr($fork, $dataOffset) : bytesAt($fork, $dataOffset, u32($fork, 8));
    $map = $inspection ? substr($fork, $mapOffset) : bytesAt($fork, $mapOffset, u32($fork, 12));
    $typeBase = u16($map, 24);
    $nameBase = u16($map, 26);
    $typeCount = u16($map, $typeBase);
    if ($typeCount === 0xffff) {
        return [];
    }

    $entries = [];
    for ($typeIndex = 0; $typeIndex <= $typeCount; $typeIndex++) {
        $typeOffset = $typeBase + 2 + 8 * $typeIndex;
        if ($typeOffset + 8 > strlen($map)) {
            throw new RuntimeException("type entry $typeIndex truncated");
        }
        $type = macRoman(bytesAt($map, $typeOffset, 4));
        $referenceCount = u16($map, $typeOffset + 4);
        $referenceBase = $typeBase + u16($map, $typeOffset + 6);
        for ($index = 0; $index <= $referenceCount; $index++) {
            $reference = $referenceBase + 12 * $index;
            if ($reference + 12 > strlen($map)) {
                throw new RuntimeException("ref entry $type/$index truncated");
            }
            $id = u16($map, $reference);
            if ($id >= 0x8000) {
                $id -= 0x10000;
            }
            $nameOffset = u16($map, $reference + 2);
            $attributesAndOffset = u32($map, $reference + 4);
            $offset = $attributesAndOffset & 0xFFFFFF;
            if ($offset + 4 > strlen($data)) {
                throw new RuntimeException(sprintf('resource %s/%d data pointer out of range (abs=0x%x)', $type, $id, $dataOffset + $offset));
            }
            $length = u32($data, $offset);
            if ($offset + 4 + $length > strlen($data)) {
                throw new RuntimeException("resource $type/$id size $length exceeds file");
            }
            $rawName = null;
            if ($nameOffset !== 0xffff) {
                $position = $nameBase + $nameOffset;
                if (!$inspection || ($position < strlen($map) && $position + 1 + ord($map[$position]) <= strlen($map))) {
                    $rawName = bytesAt($map, $position + 1, ord(bytesAt($map, $position, 1)));
                }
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

/** @return array{string, int} AppleDouble resource fork and its offset in the container. */
function appleDoubleResourceFork(string $path): array
{
    $bytes = readFile($path);
    if (strlen($bytes) < 26 || u32($bytes, 0) !== 0x00051607) {
        throw new RuntimeException('Expected an AppleDouble reference');
    }

    for ($index = 0, $count = u16($bytes, 24); $index < $count; $index++) {
        $entry = 26 + 12 * $index;
        if (u32($bytes, $entry) === 2) {
            $offset = u32($bytes, $entry + 4);
            return [bytesAt($bytes, $offset, u32($bytes, $entry + 8)), $offset];
        }
    }

    throw new RuntimeException('AppleDouble has no resource-fork entry');
}
