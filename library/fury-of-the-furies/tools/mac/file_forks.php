<?php

declare(strict_types=1);

namespace Fury\Mac;

use RuntimeException;

use function Fury\Tools\runProcess;

require_once dirname(__DIR__).'/cli.php';
require_once __DIR__.'/resource_fork.php';
require_once __DIR__.'/resource_report.php';

function macAttribute(string $path, string $attribute): ?string
{
    if (PHP_OS_FAMILY !== 'Darwin') {
        return null;
    }
    [$exit, $log] = runProcess(['xattr', '-px', $attribute, $path]);
    if ($exit !== 0) {
        return null;
    }
    $hex = preg_replace('/\s+/', '', $log);
    if (!ctype_xdigit($hex) || strlen($hex) % 2 !== 0) {
        return null;
    }

    return hex2bin($hex);
}

function nativeResourceFork(string $path): string
{
    $data = @file_get_contents($path.'/..namedfork/rsrc');

    // PHP's file wrapper can reject the named-fork pseudo-path on macOS.
    return $data === false ? (macAttribute($path, 'com.apple.ResourceFork') ?? '') : $data;
}

function macBinaryForks(string $data): ?array
{
    if (strlen($data) < 128 || $data[0] !== "\0" || $data[74] !== "\0" || ord($data[1]) < 1 || ord($data[1]) > 63) {
        return null;
    }
    $dataLength = u32($data, 83);
    $resourceLength = u32($data, 87);
    $resourceStart = 128 + intdiv($dataLength + 127, 128) * 128;
    if ($resourceStart + $resourceLength > strlen($data) + 127) {
        return null;
    }

    return [
        'container' => 'macbinary', 'data' => substr($data, 128, $dataLength), 'rsrc' => substr($data, $resourceStart, $resourceLength),
        'name' => macRoman(substr($data, 2, ord($data[1]))),
        'type' => macRoman(substr($data, 65, 4)), 'creator' => macRoman(substr($data, 69, 4)),
    ];
}

function loadMacForks(string $path): array
{
    if (!file_exists($path) && is_file($path.'.data')) {
        return ['container' => 'hfs-fork-pair', 'data' => readResourceFile($path.'.data'),
            'rsrc' => is_file($path.'.rsrc') ? readResourceFile($path.'.rsrc') : ''];
    }
    $raw = readResourceFile($path);
    $native = nativeResourceFork($path);
    if ($native !== '') {
        return ['container' => 'macos-named-fork', 'data' => $raw, 'rsrc' => $native];
    }
    if (strlen($raw) >= 26 && u32($raw, 0) === 0x00051607) {
        [$fork, $offset] = readAppleDoubleFork($raw);

        return ['container' => 'appledouble', 'data' => '', 'rsrc' => $fork, 'rsrc_offset' => $offset];
    }
    $macBinary = macBinaryForks($raw);
    if ($macBinary !== null) {
        return $macBinary;
    }
    if (strlen($raw) >= 16) {
        try {
            parseResourceFork($raw);

            return ['container' => 'bare-resource-fork', 'data' => '', 'rsrc' => $raw];
        } catch (RuntimeException) {
            // Ordinary data uses the same path without a resource map.
        }
    }

    return ['container' => 'data-only', 'data' => $raw, 'rsrc' => ''];
}

function asciiReplacement(string $bytes): string
{
    return preg_replace('/[\x80-\xFF]/', "\u{FFFD}", $bytes);
}

function pefSummary(string $data): ?array
{
    if (strlen($data) < 40 || !str_starts_with($data, 'Joy!peff')) {
        return null;
    }

    return ['format' => 'PEF', 'architecture' => asciiReplacement(substr($data, 8, 4)), 'format_version' => u32($data, 12),
        'section_count' => u16($data, 32), 'instantiated_section_count' => u16($data, 34)];
}

function fragmentSummary(string $bytes): array
{
    $fragments = [];
    $count = u32($bytes, 28);
    $offset = 32;
    for ($index = 0; $index < $count; ++$index) {
        $size = u16($bytes, $offset + 40);
        $nameLength = ord(bytesAt($bytes, $offset + 42, 1));
        $fragments[] = [
            'architecture' => asciiReplacement(bytesAt($bytes, $offset, 4)),
            'usage' => ord(bytesAt($bytes, $offset + 23, 1)),
            'where' => ord(bytesAt($bytes, $offset + 24, 1)),
            'offset' => u32($bytes, $offset + 28), 'length' => u32($bytes, $offset + 32),
            'name' => macRoman(bytesAt($bytes, $offset + 43, $nameLength)),
        ];
        $offset += $size;
    }

    return $fragments;
}
