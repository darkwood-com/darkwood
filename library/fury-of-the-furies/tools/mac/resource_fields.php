<?php

declare(strict_types=1);

namespace Fury\Mac;

use RuntimeException;

require_once __DIR__.'/hfs.php';

/** Read the big-endian scalar fields used in classic Macintosh resources. */
function resourceInteger(string $bytes, int $offset, string $kind = 'u16'): int
{
    $length = $kind === 'u32' ? 4 : 2;
    if ($offset < 0 || $offset + $length > strlen($bytes)) {
        throw new RuntimeException(sprintf('%s at 0x%x exceeds %d bytes', $kind, $offset, strlen($bytes)));
    }
    $value = $length === 4 ? u32($bytes, $offset) : u16($bytes, $offset);

    return $kind === 'i16' && $value >= 0x8000 ? $value - 0x10000 : $value;
}

function resourceRectangle(string $bytes, int $offset = 0): array
{
    $top = resourceInteger($bytes, $offset, 'i16');
    $left = resourceInteger($bytes, $offset + 2, 'i16');
    $bottom = resourceInteger($bytes, $offset + 4, 'i16');
    $right = resourceInteger($bytes, $offset + 6, 'i16');

    return compact('top', 'left', 'bottom', 'right') + ['width' => $right - $left, 'height' => $bottom - $top];
}

function resourcePascalString(string $bytes, int $offset): array
{
    if ($offset >= strlen($bytes)) {
        throw new RuntimeException(sprintf('Pascal string length at 0x%x exceeds data', $offset));
    }
    $length = ord($bytes[$offset]);
    $end = $offset + 1 + $length;
    if ($end > strlen($bytes)) {
        throw new RuntimeException(sprintf('Pascal string at 0x%x is truncated', $offset));
    }
    $raw = substr($bytes, $offset + 1, $length);

    return [macRoman($raw), $end, bin2hex($raw)];
}

function decodedResource(string $format, string $bytes, int $consumed, array $properties, array $elements = []): array
{
    return [
        'format' => $format,
        'consumed_bytes' => $consumed,
        'trailing_bytes' => strlen($bytes) - $consumed,
        'properties' => $properties,
        'elements' => $elements,
    ];
}
