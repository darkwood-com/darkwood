<?php

declare(strict_types=1);

namespace Fury\Mac;

use RuntimeException;

require_once __DIR__.'/resource_fields.php';

function decodeStringsResource(string $bytes): array
{
    $count = resourceInteger($bytes, 0);
    $offset = 2;
    $strings = [];
    for ($index = 1; $index <= $count; ++$index) {
        [$text, $offset, $hex] = resourcePascalString($bytes, $offset);
        preg_match_all('/\^[0-9]|%[a-zA-Z]/', $text, $matches);
        $strings[] = ['index' => $index, 'text' => $text, 'bytes_hex' => $hex, 'placeholders' => $matches[0]];
    }

    return decodedResource('Classic Macintosh String List', $bytes, $offset, [
        'string_count' => $count, 'encoding' => 'mac_roman',
    ], $strings);
}

function decodeTextResource(string $bytes): array
{
    $text = macRoman($bytes);
    $lines = substr_count($text, "\r");

    return decodedResource('MacRoman Text Resource', $bytes, strlen($bytes), [
        'text' => $text, 'encoding' => 'mac_roman',
        'line_ending' => $lines > 0 && !str_contains($text, "\n") ? 'CR' : 'none_or_mixed',
        'line_count' => $lines + 1,
    ]);
}

function decodeTextStylesResource(string $bytes): array
{
    $count = resourceInteger($bytes, 0);
    $end = 2 + $count * 20;
    if (strlen($bytes) < $end) {
        throw new RuntimeException('styl records truncated');
    }
    $runs = [];
    $faces = [1 => 'bold', 2 => 'italic', 4 => 'underline', 8 => 'outline', 16 => 'shadow', 32 => 'condense', 64 => 'extend'];
    for ($index = 0; $index < $count; ++$index) {
        $offset = 2 + $index * 20;
        $face = ord($bytes[$offset + 10]);
        $runs[] = [
            'index' => $index + 1, 'start_character' => u32($bytes, $offset),
            'line_height' => u16($bytes, $offset + 4), 'font_ascent' => u16($bytes, $offset + 6),
            'font_id' => u16($bytes, $offset + 8), 'face_bits' => sprintf('0x%02X', $face),
            'faces' => array_values(array_filter($faces, static fn (int $bit): bool => ($face & $bit) !== 0, ARRAY_FILTER_USE_KEY)),
            'font_size' => u16($bytes, $offset + 12),
            'rgb16' => [u16($bytes, $offset + 14), u16($bytes, $offset + 16), u16($bytes, $offset + 18)],
        ];
    }

    return decodedResource('Classic Macintosh TextStyle Resource', $bytes, $end, ['style_run_count' => $count], $runs);
}

function decodeVersionResource(string $bytes): array
{
    if (strlen($bytes) < 8) {
        throw new RuntimeException('vers header truncated');
    }
    [$short, $offset, $shortRaw] = resourcePascalString($bytes, 6);
    [$long, $end, $longRaw] = resourcePascalString($bytes, $offset);
    $major = ord($bytes[0]);
    $minor = ord($bytes[1]) >> 4;
    $bugfix = ord($bytes[1]) & 15;
    $stage = ord($bytes[2]);

    return decodedResource('Classic Macintosh Version Resource', $bytes, $end, [
        'major' => $major, 'minor' => $minor, 'bugfix' => $bugfix, 'version' => "$major.$minor.$bugfix",
        'stage_code' => sprintf('0x%02X', $stage),
        'stage' => [0x20 => 'development', 0x40 => 'alpha', 0x60 => 'beta', 0x80 => 'final'][$stage] ?? 'unknown',
        'non_release_revision' => ord($bytes[3]), 'region_code' => u16($bytes, 4),
        'short_string' => $short, 'long_string' => $long, 'short_bytes_hex' => $shortRaw, 'long_bytes_hex' => $longRaw,
    ]);
}

function decodeSizeResource(string $bytes): array
{
    if (strlen($bytes) !== 10) {
        throw new RuntimeException('SIZE must be 10 bytes');
    }
    $flags = u16($bytes, 0);
    $names = [
        0x8000 => 'save_screen', 0x4000 => 'accept_suspend_resume_events', 0x2000 => 'disable_option',
        0x1000 => 'can_background', 0x0800 => 'multi_finder_aware', 0x0400 => 'background_only',
        0x0200 => 'dont_get_front_click', 0x0100 => 'ignore_child_died_events', 0x0080 => 'is_32_bit_compatible',
        0x0040 => 'high_level_event_aware', 0x0020 => 'local_and_remote_high_level_events', 0x0010 => 'stationery_aware',
        0x0008 => 'use_text_edit_services', 0x0004 => 'reserved_0x0004', 0x0002 => 'reserved_0x0002', 0x0001 => 'reserved_0x0001',
    ];

    return decodedResource('Classic Macintosh SIZE Resource', $bytes, 10, [
        'flags_word' => sprintf('0x%04X', $flags),
        'set_flags' => array_values(array_filter($names, static fn (int $bit): bool => ($flags & $bit) !== 0, ARRAY_FILTER_USE_KEY)),
        'preferred_memory_bytes' => u32($bytes, 2), 'minimum_memory_bytes' => u32($bytes, 6),
    ]);
}

function decodeFileReferenceResource(string $bytes): array
{
    if (strlen($bytes) < 7) {
        throw new RuntimeException('FREF shorter than seven bytes');
    }
    [$name, $end, $raw] = resourcePascalString($bytes, 6);

    return decodedResource('Classic Macintosh File Reference', $bytes, $end, [
        'file_type' => macRoman(substr($bytes, 0, 4)), 'local_icon_id' => resourceInteger($bytes, 4, 'i16'),
        'filename' => $name, 'filename_bytes_hex' => $raw,
    ]);
}

function decodeBundleResource(string $bytes): array
{
    $size = strlen($bytes);
    if ($size < 8) {
        throw new RuntimeException('BNDL header truncated');
    }
    $count = u16($bytes, 6) + 1;
    $offset = 8;
    $groups = [];
    for ($index = 1; $index <= $count; ++$index) {
        if ($offset + 6 > $size) {
            throw new RuntimeException("BNDL group $index truncated");
        }
        $type = macRoman(substr($bytes, $offset, 4));
        $mappingCount = u16($bytes, $offset + 4) + 1;
        $offset += 6;
        $mappings = [];
        for ($entry = 0; $entry < $mappingCount; ++$entry) {
            $mappings[] = [
                'local_id' => resourceInteger($bytes, $offset, 'i16'),
                'resource_id' => resourceInteger($bytes, $offset + 2, 'i16'),
            ];
            $offset += 4;
        }
        $groups[] = ['resource_type' => $type, 'mapping_count' => $mappingCount, 'mappings' => $mappings];
    }

    return decodedResource('Classic Macintosh Bundle Resource', $bytes, $offset, [
        'creator_code' => macRoman(substr($bytes, 0, 4)), 'bundle_version' => u16($bytes, 4),
        'mapping_group_count' => $count,
    ], $groups);
}

function decodeRelocationsResource(string $bytes): array
{
    $size = strlen($bytes);
    if ($size % 2 !== 0) {
        throw new RuntimeException('DREL length is not word-aligned');
    }
    if ($size === 0) {
        throw new RuntimeException('DREL is empty');
    }
    $words = array_values(unpack('n*', $bytes));
    $entries = [];
    foreach ($words as $index => $word) {
        $entries[] = ['index' => $index + 1, 'a5_world_offset' => $word];
    }

    return decodedResource('Hellcats A5 World Relocation Offset Table', $bytes, $size, [
        'entry_count' => count($words), 'entry_width_bytes' => 2, 'byte_order' => 'big_endian',
        'minimum_offset' => min($words), 'maximum_offset' => max($words),
    ], $entries);
}

function decodeZeroRunsResource(string $bytes): array
{
    $format = 'Hellcats A5 World Zero-Run Initialization Word Stream';
    $size = strlen($bytes);
    if ($size % 2 !== 0) {
        throw new RuntimeException("$format is not word-aligned");
    }
    $words = array_values(unpack('n*', $bytes));
    $entries = [];
    foreach ($words as $index => $word) {
        $entries[] = ['index' => $index + 1, 'offset' => $index * 2, 'u16_be' => $word];
    }

    return decodedResource($format, $bytes, $size, [
        'word_count' => count($words), 'word_width_bytes' => 2, 'byte_order' => 'big_endian',
        'field_semantics' => 'verified', 'zero_byte_total' => array_sum($words),
        'meaning' => 'zero bytes following each zero word of DATA 0, in order',
        'consumer' => 'CODE 1 0x34 (C runtime start-up)',
    ], $entries);
}
