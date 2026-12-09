<?php

declare(strict_types=1);

namespace Hellcats\ResEdit;

use InvalidArgumentException;
use RuntimeException;

use function Hellcats\MacResources\macRoman;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u16 as readU16;
use function Hellcats\MacResources\u32 as readU32;

require_once __DIR__.'/hfs.php';

final class DecodeError extends RuntimeException
{
}

function readWord(string $bytes, int $offset, bool $signed = false): int
{
    if ($offset < 0 || $offset + 2 > strlen($bytes)) {
        throw new DecodeError(sprintf('%s at 0x%x exceeds %d bytes', $signed ? 'i16' : 'u16', $offset, strlen($bytes)));
    }
    $value = readU16($bytes, $offset);

    return $signed && $value >= 0x8000 ? $value - 0x10000 : $value;
}

function readLong(string $bytes, int $offset): int
{
    if ($offset < 0 || $offset + 4 > strlen($bytes)) {
        throw new DecodeError(sprintf('u32 at 0x%x exceeds %d bytes', $offset, strlen($bytes)));
    }

    return readU32($bytes, $offset);
}

function decodeRect(string $bytes, int $offset = 0): array
{
    $top = readWord($bytes, $offset, true);
    $left = readWord($bytes, $offset + 2, true);
    $bottom = readWord($bytes, $offset + 4, true);
    $right = readWord($bytes, $offset + 6, true);

    return compact('top', 'left', 'bottom', 'right') + ['width' => $right - $left, 'height' => $bottom - $top];
}

/** @return array{string, int, string} Decoded text, next offset and original bytes as hex. */
function readPascal(string $bytes, int $offset): array
{
    if ($offset < 0 || $offset >= strlen($bytes)) {
        throw new DecodeError(sprintf('Pascal string length at 0x%x exceeds data', $offset));
    }
    $length = ord($bytes[$offset]);
    $next = $offset + 1 + $length;
    if ($next > strlen($bytes)) {
        throw new DecodeError(sprintf('Pascal string at 0x%x is truncated', $offset));
    }
    $raw = substr($bytes, $offset + 1, $length);

    return [macRoman($raw), $next, bin2hex($raw)];
}

function decodedStructure(string $format, string $bytes, int $end, array $properties, array $elements = []): array
{
    return ['format' => $format, 'consumed_bytes' => $end, 'trailing_bytes' => strlen($bytes) - $end,
        'properties' => (object) $properties, 'elements' => $elements];
}

function decodeAlert(string $bytes): array
{
    if (strlen($bytes) !== 12) {
        throw new DecodeError('ALRT must be 12 bytes');
    }
    $stages = readWord($bytes, 10);

    return decodedStructure('Classic Macintosh AlertTemplate', $bytes, 12, [
        'bounds' => decodeRect($bytes), 'ditl_id' => readWord($bytes, 8, true),
        'stage_word' => sprintf('0x%04X', $stages),
        'stages' => array_map(static fn (int $shift): int => ($stages >> $shift) & 15, [12, 8, 4, 0]),
    ]);
}

function decodeDialog(string $bytes): array
{
    if (strlen($bytes) < 21) {
        throw new DecodeError('DLOG shorter than fixed template plus title');
    }
    [$title, $end, $raw] = readPascal($bytes, 20);

    return decodedStructure('Classic Macintosh DialogTemplate', $bytes, $end, [
        'bounds' => decodeRect($bytes), 'window_procedure_id' => readWord($bytes, 8),
        'visible' => ord($bytes[10]) !== 0, 'go_away_box' => ord($bytes[12]) !== 0, 'refcon' => readLong($bytes, 14),
        'ditl_id' => readWord($bytes, 18, true), 'title' => $title, 'title_bytes_hex' => $raw,
    ]);
}

const DITL_TYPES = [0 => 'user_item', 4 => 'button', 5 => 'checkbox', 6 => 'radio_button',
    8 => 'static_text', 16 => 'editable_text', 32 => 'icon', 64 => 'picture'];
const MAP_ITEMS = [
    2 => 'live heading/range custom display region', 5 => 'live heading value field', 6 => 'live range value field',
    7 => 'live scale value field', 8 => 'mission map custom drawing region',
    15 => 'zoom-in plus-symbol label', 16 => 'zoom-out minus-symbol label',
];

function decodeDialogItems(string $bytes, int $id): array
{
    $length = strlen($bytes);
    if ($length < 2) {
        throw new DecodeError('DITL lacks count');
    }

    $count = readWord($bytes, 0) + 1;
    $offset = 2;
    $items = [];
    $complete = true;
    for ($index = 1; $index <= $count; $index++) {
        $start = $offset;
        $dataStart = $offset + 14;
        if ($dataStart > $length) {
            $items[] = ['index' => $index, 'offset' => $start, 'status' => 'TRUNCATED',
                'available_bytes_hex' => bin2hex(substr($bytes, $start)), 'minimum_missing_bytes' => $dataStart - $length];
            $offset = $length;
            $complete = false;
            break;
        }

        $type = ord($bytes[$offset + 12]);
        $size = ord($bytes[$offset + 13]);
        $end = $dataStart + $size;
        if ($end > $length) {
            throw new DecodeError("DITL item $index data truncated");
        }

        $raw = substr($bytes, $dataStart, $size);
        $kind = $type & 0x7f;
        $itemType = DITL_TYPES[$kind] ?? 'unknown';
        $item = [
            'index' => $index, 'offset' => $start, 'reserved_handle' => readLong($bytes, $offset),
            'bounds' => decodeRect($bytes, $offset + 4), 'type_byte' => sprintf('0x%02X', $type), 'type_code' => $kind,
            'item_type' => $itemType, 'enabled' => ($type & 0x80) === 0, 'data_length' => $size, 'data_hex' => bin2hex($raw),
        ];
        if (in_array($kind, [4, 5, 6, 8, 16], true)) {
            $item['text'] = macRoman($raw);
            preg_match_all('/\^[0-9]/', $item['text'], $matches);
            $item['placeholders'] = $matches[0];
        } elseif (in_array($kind, [32, 64], true) && $size === 2) {
            $item['referenced_resource_id'] = readWord($raw, 0, true);
            $item['referenced_resource_type'] = $kind === 32 ? 'ICON' : 'PICT';
        }

        $default = ($item['text'] ?? '') !== '' ? $item['text'] : match ($itemType) {
            'user_item' => 'custom drawing region', 'editable_text' => 'editable text field',
            'static_text' => 'dynamic or empty static text field', 'picture' => 'picture item',
            'icon' => 'icon item', default => str_replace('_', ' ', $itemType),
        };
        $item['descriptive_identity'] = $id === 137 ? (MAP_ITEMS[$index] ?? $default) : $default;
        $item['alignment'] = 'word_aligned';
        $item['padding_bytes'] = $end & 1;
        $items[] = $item;
        $offset = $end + ($end & 1);
    }

    return decodedStructure('Classic Macintosh Dialog Item List', $bytes, $offset, [
        'encoded_count_minus_one' => $count - 1, 'item_count' => $count,
        'decoded_item_count' => $complete ? $count : $count - 1, 'parse_complete' => $complete,
        'structure_status' => $complete ? 'verified' : 'partial_truncated',
    ], $items);
}

function decodeControl(string $bytes): array
{
    if (strlen($bytes) < 23) {
        throw new DecodeError('CNTL is shorter than template');
    }
    [$title, $end, $raw] = readPascal($bytes, 22);

    return decodedStructure('Classic Macintosh ControlTemplate', $bytes, $end, [
        'bounds' => decodeRect($bytes), 'initial_value' => readWord($bytes, 8, true),
        'visible' => ord($bytes[10]) !== 0, 'fill_byte' => ord($bytes[11]), 'maximum' => readWord($bytes, 12, true),
        'minimum' => readWord($bytes, 14, true), 'procedure_id' => readWord($bytes, 16, true),
        'refcon' => readLong($bytes, 18), 'title' => $title, 'title_bytes_hex' => $raw,
    ]);
}

const MENU_HANDLERS = [
    '1:1' => ['show About Hellcats dialog through CODE 0 jump-table entry A5+$162', 'INFERRED'],
    '2:1' => ['call segment-8 entry A5+$1DA, then unload CODE 8 and CODE 5', 'VERIFIED'],
    '2:2' => ['write dirty HEL1:127 settings resource', 'VERIFIED'],
    '2:4' => ['start new mission selection/session helper at CODE 2 offset $35E4', 'VERIFIED'],
    '2:5' => ['show mission status/summary through CODE 0 entry A5+$DA', 'VERIFIED'],
    '2:6' => ['show mission map through CODE 0 entry A5+$10A', 'VERIFIED'],
    '2:7' => ['resume flight session at CODE 2 offset $04FC', 'VERIFIED'],
    '2:8' => ['set instant-replay flag A5-$12F0 and run flight session', 'VERIFIED'],
    '2:9' => ['confirm end mission, reset mission selector, and hide main window', 'VERIFIED'],
    '2:11' => ['show high scores through CODE 0 entry A5+$102', 'VERIFIED'],
    '2:13' => ['quit application through CODE 2 offset $2EAA', 'VERIFIED'],
    '4:1' => ['toggle bit 0 of HEL1:127 byte +3 (Sound)', 'VERIFIED'],
    '4:2' => ['toggle bit 0 of HEL1:127 byte +5 (Engine Sound)', 'VERIFIED'],
    '4:4' => ['toggle bit 0 of live option byte A5-$102F (Triple Time)', 'VERIFIED'],
    '4:5' => ['toggle bit 0 of HEL1:127 byte +7 (Cockpit Views Pan)', 'VERIFIED'],
    '4:6' => ['toggle bit 0 of HEL1:127 byte +9 (One line Instruments)', 'VERIFIED'],
    '4:8' => ['set HEL1:127 view-size word +$0E to 1 (Full Screen)', 'VERIFIED'],
    '4:9' => ['set HEL1:127 view-size word +$0E to 3 (3/4 Height)', 'VERIFIED'],
    '4:10' => ['set HEL1:127 view-size word +$0E to 2 (1/2 Height)', 'VERIFIED'],
    '5:1' => ['set HEL1:127 detail word +$10 to 1', 'VERIFIED'],
    '5:2' => ['set HEL1:127 detail word +$10 to 2', 'VERIFIED'],
    '5:3' => ['set HEL1:127 detail word +$10 to 3', 'VERIFIED'],
    '5:4' => ['set HEL1:127 detail word +$10 to 4', 'VERIFIED'],
    '5:5' => ['set HEL1:127 detail word +$10 to 5', 'VERIFIED'],
    '5:7' => ['toggle bit 0 of HEL1:127 byte +$13 (Haze)', 'VERIFIED'],
    '5:8' => ['toggle bit 0 of HEL1:127 byte +$17 (Clouds)', 'VERIFIED'],
    '5:9' => ['toggle bit 0 of HEL1:127 byte +$15 (Ground Clutter)', 'VERIFIED'],
    '5:10' => ['toggle bit 0 of HEL1:127 byte +$19 (Shadows)', 'VERIFIED'],
    '5:11' => ['toggle bit 0 of HEL1:127 byte +$1B (Real Time Shading)', 'VERIFIED'],
];

function decodeMenu(string $bytes, int $id): array
{
    if (strlen($bytes) < 15) {
        throw new DecodeError('MENU shorter than header');
    }
    [$title, $offset, $titleRaw] = readPascal($bytes, 14);
    $flags = readLong($bytes, 10);
    $items = [];
    for ($index = 1, $length = strlen($bytes); $offset < $length; $index++) {
        if ($bytes[$offset] === "\0") {
            $offset++;
            break;
        }
        [$text, $end, $raw] = readPascal($bytes, $offset);
        if ($end + 4 > $length) {
            throw new DecodeError("MENU item $index attributes truncated");
        }

        [$icon, $key, $mark, $style] = array_values(unpack('C4', $bytes, $end));
        $separator = $text === '-';
        [$handler, $status] = match (true) {
            $separator => ['no action (separator)', 'VERIFIED'],
            $id === 3 => ['SystemEdit('.($index - 1).'); SysBeep(5) if unhandled', 'VERIFIED'],
            default => MENU_HANDLERS["$id:$index"] ?? [null, 'UNKNOWN'],
        };
        $items[] = [
            'index' => $index, 'text' => $text, 'text_bytes_hex' => $raw, 'separator' => $separator, 'icon_number' => $icon,
            'keyboard_equivalent' => $key >= 32 && $key < 127 ? chr($key) : null, 'keyboard_byte' => $key,
            'mark_or_submenu' => $mark, 'style' => $style, 'enabled' => ($flags & (1 << $index)) !== 0,
            'command_handler' => $handler, 'command_handler_status' => $status,
        ];
        $offset = $end + 4;
    }

    return decodedStructure('Classic Macintosh Menu Resource', $bytes, $offset, [
        'menu_id' => readWord($bytes, 0, true), 'width' => readWord($bytes, 2, true), 'height' => readWord($bytes, 4, true),
        'menu_definition_proc' => readLong($bytes, 6), 'enable_flags' => sprintf('0x%08X', $flags),
        'title' => $title, 'title_bytes_hex' => $titleRaw, 'item_count' => count($items),
    ], $items);
}

function decodeStringList(string $bytes): array
{
    $count = readWord($bytes, 0);
    $offset = 2;
    $strings = [];
    for ($index = 1; $index <= $count; $index++) {
        [$text, $offset, $raw] = readPascal($bytes, $offset);
        preg_match_all('/\^[0-9]|%[a-zA-Z]/', $text, $match);
        $strings[] = ['index' => $index, 'text' => $text, 'bytes_hex' => $raw, 'placeholders' => $match[0]];
    }

    return decodedStructure('Classic Macintosh String List', $bytes, $offset,
        ['string_count' => $count, 'encoding' => 'mac_roman'], $strings);
}

function decodeText(string $bytes, bool $finder = false): array
{
    $text = macRoman($bytes);
    $format = $finder ? 'MacRoman Finder Get Info String' : 'MacRoman Text Resource';

    return decodedStructure($format, $bytes, strlen($bytes), [
        'text' => $text, 'encoding' => 'mac_roman',
        'line_ending' => str_contains($text, "\r") && !str_contains($text, "\n") ? 'CR' : 'none_or_mixed',
        'line_count' => substr_count($text, "\r") + 1,
    ]);
}

function decodeStyles(string $bytes): array
{
    $count = readWord($bytes, 0);
    $end = 2 + $count * 20;
    if (strlen($bytes) < $end) {
        throw new DecodeError('styl records truncated');
    }
    $faces = [1 => 'bold', 2 => 'italic', 4 => 'underline', 8 => 'outline', 16 => 'shadow', 32 => 'condense', 64 => 'extend'];
    $runs = [];
    for ($i = 0; $i < $count; $i++) {
        $offset = 2 + $i * 20;
        $face = ord($bytes[$offset + 10]);
        $runs[] = [
            'index' => $i + 1, 'start_character' => readLong($bytes, $offset), 'line_height' => readWord($bytes, $offset + 4),
            'font_ascent' => readWord($bytes, $offset + 6), 'font_id' => readWord($bytes, $offset + 8),
            'face_bits' => sprintf('0x%02X', $face),
            'faces' => array_values(array_filter($faces, static fn (int $bit): bool => ($face & $bit) !== 0, ARRAY_FILTER_USE_KEY)),
            'font_size' => readWord($bytes, $offset + 12),
            'rgb16' => [readWord($bytes, $offset + 14), readWord($bytes, $offset + 16), readWord($bytes, $offset + 18)],
        ];
    }

    return decodedStructure('Classic Macintosh TextStyle Resource', $bytes, $end, ['style_run_count' => $count], $runs);
}

function decodeVersion(string $bytes): array
{
    if (strlen($bytes) < 8) {
        throw new DecodeError('vers header truncated');
    }
    [$short, $offset, $shortRaw] = readPascal($bytes, 6);
    [$long, $end, $longRaw] = readPascal($bytes, $offset);
    $major = ord($bytes[0]);
    $minor = ord($bytes[1]) >> 4;
    $bugfix = ord($bytes[1]) & 15;
    $stage = ord($bytes[2]);
    $stages = [0x20 => 'development', 0x40 => 'alpha', 0x60 => 'beta', 0x80 => 'final'];

    return decodedStructure('Classic Macintosh Version Resource', $bytes, $end, [
        'major' => $major, 'minor' => $minor, 'bugfix' => $bugfix, 'version' => "$major.$minor.$bugfix",
        'stage_code' => sprintf('0x%02X', $stage), 'stage' => $stages[$stage] ?? 'unknown',
        'non_release_revision' => ord($bytes[3]), 'region_code' => readWord($bytes, 4),
        'short_string' => $short, 'long_string' => $long, 'short_bytes_hex' => $shortRaw, 'long_bytes_hex' => $longRaw,
    ]);
}

function decodeSize(string $bytes): array
{
    if (strlen($bytes) !== 10) {
        throw new DecodeError('SIZE must be 10 bytes');
    }
    $flags = readWord($bytes, 0);
    $bits = [
        0x8000 => 'save_screen', 0x4000 => 'accept_suspend_resume_events',
        0x2000 => 'disable_option', 0x1000 => 'can_background',
        0x0800 => 'multi_finder_aware', 0x0400 => 'background_only',
        0x0200 => 'dont_get_front_click', 0x0100 => 'ignore_child_died_events',
        0x0080 => 'is_32_bit_compatible', 0x0040 => 'high_level_event_aware',
        0x0020 => 'local_and_remote_high_level_events', 0x0010 => 'stationery_aware',
        0x0008 => 'use_text_edit_services', 0x0004 => 'reserved_0x0004',
        0x0002 => 'reserved_0x0002', 0x0001 => 'reserved_0x0001',
    ];
    $set = array_values(array_filter($bits, static fn (int $bit): bool => ($flags & $bit) !== 0, ARRAY_FILTER_USE_KEY));

    return decodedStructure('Classic Macintosh SIZE Resource', $bytes, 10, ['flags_word' => sprintf('0x%04X', $flags),
        'set_flags' => $set, 'preferred_memory_bytes' => readLong($bytes, 2), 'minimum_memory_bytes' => readLong($bytes, 6)]);
}

function decodeFileReference(string $bytes): array
{
    if (strlen($bytes) < 7) {
        throw new DecodeError('FREF shorter than seven bytes');
    }
    [$name, $end, $raw] = readPascal($bytes, 6);

    return decodedStructure('Classic Macintosh File Reference', $bytes, $end, [
        'file_type' => macRoman(substr($bytes, 0, 4)), 'local_icon_id' => readWord($bytes, 4, true),
        'filename' => $name, 'filename_bytes_hex' => $raw,
    ]);
}

function decodeBundle(string $bytes): array
{
    if (strlen($bytes) < 8) {
        throw new DecodeError('BNDL header truncated');
    }

    $count = readWord($bytes, 6) + 1;
    $offset = 8;
    $groups = [];
    for ($group = 1; $group <= $count; $group++) {
        if ($offset + 6 > strlen($bytes)) {
            throw new DecodeError("BNDL group $group truncated");
        }
        $type = macRoman(substr($bytes, $offset, 4));
        $size = readWord($bytes, $offset + 4) + 1;
        $offset += 6;
        $mappings = [];
        for ($i = 0; $i < $size; $i++, $offset += 4) {
            $mappings[] = ['local_id' => readWord($bytes, $offset, true), 'resource_id' => readWord($bytes, $offset + 2, true)];
        }
        $groups[] = ['resource_type' => $type, 'mapping_count' => $size, 'mappings' => $mappings];
    }

    return decodedStructure('Classic Macintosh Bundle Resource', $bytes, $offset, ['creator_code' => macRoman(substr($bytes, 0, 4)),
        'bundle_version' => readWord($bytes, 4), 'mapping_group_count' => $count], $groups);
}

function colourEntry(string $bytes, int $offset, int $index): array
{
    $rgb16 = [readWord($bytes, $offset + 2), readWord($bytes, $offset + 4), readWord($bytes, $offset + 6)];
    $rgb8 = array_map(static fn (int $value): int => (int) round($value * 255 / 65535, mode: PHP_ROUND_HALF_EVEN), $rgb16);

    return ['entry' => $index, 'value' => readWord($bytes, $offset), 'rgb16' => $rgb16, 'rgb8' => $rgb8,
        'hex_rgb8' => sprintf('#%02X%02X%02X', ...$rgb8)];
}

function decodeColorTable(string $bytes): array
{
    if (strlen($bytes) < 8) {
        throw new DecodeError('clut header truncated');
    }
    $count = readWord($bytes, 6) + 1;
    $end = 8 + $count * 8;
    if (strlen($bytes) < $end) {
        throw new DecodeError('clut color entries truncated');
    }

    $colors = [];
    for ($i = 0; $i < $count; $i++) {
        $offset = 8 + 8 * $i;
        $colors[] = colourEntry($bytes, $offset, $i);
    }

    return decodedStructure('Macintosh ColorTable', $bytes, $end, ['seed' => readLong($bytes, 0),
        'flags' => sprintf('0x%04X', readWord($bytes, 4)), 'encoded_size_minus_one' => $count - 1, 'color_count' => $count], $colors);
}

function decodeRelocations(string $bytes): array
{
    if (strlen($bytes) % 2 !== 0 || $bytes === '') {
        throw new DecodeError('DREL length is not word-aligned');
    }
    $offsets = array_values(unpack('n*', $bytes));
    $elements = [];
    foreach ($offsets as $index => $value) {
        $elements[] = ['index' => $index + 1, 'a5_world_offset' => $value];
    }

    return decodedStructure('Hellcats A5 World Relocation Offset Table', $bytes, strlen($bytes), [
        'entry_count' => count($offsets), 'entry_width_bytes' => 2, 'byte_order' => 'big_endian',
        'minimum_offset' => min($offsets), 'maximum_offset' => max($offsets),
    ], $elements);
}

function decodeHellcatsSave(string $bytes, int $id): array
{
    $length = strlen($bytes);
    if ($id === 128) {
        if ($length % 64 !== 0) {
            throw new DecodeError('HEL1 128 is not divisible into 64-byte records');
        }
        $records = [];
        for ($offset = 0; $offset < $length; $offset += 64) {
            $raw = substr($bytes, $offset, 64);
            $records[] = [
                'index' => count($records) + 1, 'offset' => $offset,
                'pilot_name' => macRoman(explode("\0", substr($raw, 0, 30), 2)[0]),
                'status_word_at_0x20' => readWord($raw, 0x20), 'tally_long_at_0x28' => readLong($raw, 0x28),
                'nonzero_byte_count' => 64 - substr_count($raw, "\0"), 'record_sha256' => hash('sha256', $raw),
            ];
        }

        return decodedStructure('Hellcats Player and Score Data Record Array', $bytes, $length, [
            'record_count' => count($records), 'record_size_bytes' => 64,
            'name_field_offset' => 0, 'name_field_size_bytes' => 30, 'status_field_offset' => 32, 'tally_field_offset' => 40,
        ], $records);
    }
    if ($id !== 127) {
        throw new DecodeError("unsupported HEL1 id $id");
    }

    $strings = [];
    for ($offset = 0; $offset < $length; $offset++) {
        $size = ord($bytes[$offset]);
        if ($size < 4 || $size > 63 || $offset + 1 + $size > $length) {
            continue;
        }
        $raw = substr($bytes, $offset + 1, $size);
        if (preg_match('/^[\x20-\x7e]+$/D', $raw)) {
            $strings[] = ['kind' => 'embedded_pascal_string', 'offset' => $offset, 'length' => $size, 'text' => macRoman($raw)];
        }
    }

    return decodedStructure('Hellcats Saved Settings Record', $bytes, $length,
        ['record_size_bytes' => $length, 'field_layout_status' => 'partially_verified_from_CODE'], $strings);
}

/** CODE 1 consumes one ZERO word after each zero word copied from DATA. */
function decodeZeroRuns(string $bytes): array
{
    $format = 'Hellcats A5 World Zero-Run Initialization Word Stream';
    if (strlen($bytes) % 2 !== 0) {
        throw new DecodeError("$format is not word-aligned");
    }
    $words = array_values(unpack('n*', $bytes));
    $elements = [];
    foreach ($words as $index => $value) {
        $elements[] = ['index' => $index + 1, 'offset' => $index * 2, 'u16_be' => $value];
    }

    return decodedStructure($format, $bytes, strlen($bytes), [
        'word_count' => count($words), 'word_width_bytes' => 2, 'byte_order' => 'big_endian', 'field_semantics' => 'verified',
        'zero_byte_total' => array_sum($words), 'meaning' => 'zero bytes following each zero word of DATA 0, in order',
        'consumer' => 'CODE 1 0x34 (C runtime start-up)',
    ], $elements);
}

function decodeInitializer(string $bytes, string $corpus): array
{
    if (strlen($bytes) % 2 !== 0) {
        throw new DecodeError('DATA 0 is not word-aligned');
    }
    $words = array_values(unpack('n*', $bytes));
    $zero = readFile($corpus.'/ZERO/0.bin');
    if (strlen($zero) % 2 !== 0) {
        readWord($zero, strlen($zero) - 1);
    }
    $runs = array_values(unpack('n*', $zero));
    $below = readLong(readFile($corpus.'/CODE/ID00.bin'), 4);
    $zeroWords = array_count_values($words)[0] ?? 0;
    $runCount = count($runs);
    if ($zeroWords !== $runCount) {
        throw new DecodeError("DATA 0 has $zeroWords zero words for $runCount ZERO 0 entries");
    }

    // Follow the 68000 startup's word copies and zero runs until they reach A5.
    $elements = [];
    $address = -$below;
    $start = $runIndex = 0;
    foreach ($words as $i => $word) {
        if ($word === 0) {
            $size = 2 * ($i + 1 - $start);
            $elements[] = ['index' => count($elements) + 1, 'kind' => 'words', 'data_offset' => 2 * $start,
                'a5_offset' => $address - $size + 2, 'byte_count' => $size];
            $address += 2;
            $run = $runs[$runIndex];
            $elements[] = ['index' => count($elements) + 1, 'kind' => 'zero_run', 'zero_entry' => $runIndex + 1,
                'a5_offset' => $address, 'byte_count' => $run];
            $address += $run;
            $runIndex++;
            $start = $i + 1;
        } else {
            $address += 2;
        }
    }

    $remaining = 2 * (count($words) - $start);
    if ($remaining > 0) {
        $elements[] = ['index' => count($elements) + 1, 'kind' => 'words', 'data_offset' => 2 * $start,
            'a5_offset' => $address - $remaining, 'byte_count' => $remaining];
    }
    if ($address !== 0) {
        $hex = ($address >= 0 ? '+' : '-').'0x'.dechex(abs($address));
        throw new DecodeError("DATA 0 with ZERO 0 expands to A5 $hex, not to A5");
    }

    return decodedStructure('Hellcats A5 World Compressed Initializer Data', $bytes, strlen($bytes), [
        'word_count' => count($words), 'zero_word_count' => $runCount, 'byte_order' => 'big_endian',
        'expanded_bytes' => $below, 'expands_from_a5_offset' => -$below, 'zero_runs_from' => 'ZERO 0',
        'consumer' => 'CODE 1 0x34 (C runtime start-up)', 'structure_status' => 'verified',
    ], $elements);
}

function decodeTwoLongs(string $bytes, bool $isText): array
{
    $type = $isText ? 'TEXT' : 'DATA';
    if (strlen($bytes) < 8) {
        throw new DecodeError("$type 128 lacks the two CODE-referenced longs");
    }
    $first = readLong($bytes, 0);
    $second = readLong($bytes, 4);
    $format = $isText ? 'Binary TEXT Resource with Two CODE-Referenced Longs' : 'Hellcats Persistent Two-Long Data Record with Opaque Tail';
    $tail = substr($bytes, 8);
    $properties = ['first_u32_be' => $first, 'second_u32_be' => $second, 'code_verified_field_bytes' => 8];
    $properties += $isText ? ['trailing_bytes_hex' => bin2hex($tail), 'text_semantics' => 'not established']
        : ['opaque_tail_bytes' => strlen($tail), 'opaque_tail_sha256' => hash('sha256', $tail)];

    return decodedStructure($format, $bytes, strlen($bytes), $properties, [
        ['index' => 1, 'offset' => 0, 'type' => 'u32_be', 'value' => $first],
        ['index' => 2, 'offset' => 4, 'type' => 'u32_be', 'value' => $second],
    ]);
}

function decodeSound(string $bytes): array
{
    if (strlen($bytes) < 42) {
        throw new DecodeError('snd resource shorter than sampled-sound header');
    }
    $format = readWord($bytes, 0);
    if ($format !== 1) {
        throw new DecodeError("unsupported snd format $format");
    }

    $modifiers = readWord($bytes, 2);
    $commandCountOffset = 4 + $modifiers * 6;
    $commandCount = readWord($bytes, $commandCountOffset);
    $commands = [];
    $header = null;
    $offset = $commandCountOffset + 2;
    for ($index = 1; $index <= $commandCount; $index++, $offset += 8) {
        $command = readWord($bytes, $offset);
        $param1 = readWord($bytes, $offset + 2);
        $param2 = readLong($bytes, $offset + 4);
        $code = $command & 0x7fff;
        $commands[] = ['index' => $index, 'command' => sprintf('0x%04X', $command),
            'data_offset_flag' => ($command & 0x8000) !== 0, 'command_code' => $code, 'param1' => $param1, 'param2' => $param2];
        if ($code === 80 || $code === 81) {
            $header = $param2;
        }
    }

    if ($header === null || $header + 22 > strlen($bytes)) {
        throw new DecodeError('snd has no valid buffer/sound command header');
    }
    $samples = readLong($bytes, $header + 4);
    $sampleRate = readLong($bytes, $header + 8);
    $encoding = ord($bytes[$header + 20]);
    $sampleOffset = $header + 22;
    if ($encoding !== 0) {
        throw new DecodeError("unsupported compressed snd encoding $encoding");
    }
    if ($sampleOffset + $samples > strlen($bytes)) {
        throw new DecodeError('snd sample bytes are truncated');
    }

    return decodedStructure('Classic Macintosh snd Format 1 Sampled Sound', $bytes, $sampleOffset + $samples, [
        'format_number' => $format, 'modifier_count' => $modifiers, 'modifier_synth_id' => $modifiers ? readWord($bytes, 4) : null,
        'modifier_init_options' => $modifiers ? sprintf('0x%08X', readLong($bytes, 6)) : null, 'command_count' => $commandCount,
        'sound_header_offset' => $header, 'sample_pointer' => readLong($bytes, $header), 'sample_length' => $samples,
        'sample_rate_fixed_16_16' => sprintf('0x%08X', $sampleRate), 'sample_rate_hz' => $sampleRate / 65536.0,
        'loop_start' => readLong($bytes, $header + 12), 'loop_end' => readLong($bytes, $header + 16), 'encoding' => $encoding,
        'compression' => 'none', 'channels' => 1, 'sample_width_bits' => 8, 'base_frequency_midi' => ord($bytes[$header + 21]),
        'sample_data_offset' => $sampleOffset, 'sample_sha256' => hash('sha256', substr($bytes, $sampleOffset, $samples)),
    ], $commands);
}

function decodeCodeSegment(string $bytes, int $id): array
{
    $length = strlen($bytes);
    $properties = ['segment_size_bytes' => $length, 'first_u16_be' => readWord($bytes, 0),
        'second_u16_be' => readWord($bytes, 2), 'architecture' => 'Motorola 68000',
        'decompilation_status' => 'see sibling .c and .decomp.c files'];
    $entries = [];
    if ($id === 0) {
        if ($length < 16) {
            throw new DecodeError('CODE 0 header truncated');
        }
        $jumpSize = readLong($bytes, 8);
        if ($jumpSize % 8 !== 0 || 16 + $jumpSize > $length) {
            throw new DecodeError('CODE 0 jump-table size is inconsistent');
        }

        $jumpOffset = readLong($bytes, 12);
        $count = intdiv($jumpSize, 8);
        for ($i = 0; $i < $count; $i++) {
            $offset = 16 + $i * 8;
            if (readWord($bytes, $offset + 2) !== 0x3f3c || readWord($bytes, $offset + 6) !== 0xa9f0) {
                throw new DecodeError("CODE 0 jump-table entry $i lacks MOVE.W/LoadSeg stub");
            }
            $tail = readWord($bytes, $offset);
            $entries[] = [
                'kind' => 'loadseg_jump_table_entry', 'index' => $i, 'a5_offset' => $jumpOffset + $i * 8,
                'record_file_offset' => $offset, 'stored_tail' => $tail, 'target_file_offset' => $tail + 4,
                'segment_id' => readWord($bytes, $offset + 4), 'loader_stub_hex' => bin2hex(substr($bytes, $offset + 2, 6)),
            ];
        }

        $properties += ['above_a5_size' => readLong($bytes, 0), 'below_a5_size' => readLong($bytes, 4),
            'jump_table_size_bytes' => $jumpSize, 'jump_table_a5_offset' => $jumpOffset, 'jump_table_entry_count' => $count];
    }

    return decodedStructure('Motorola 68000 CODE Segment', $bytes, $length, $properties, $entries);
}

function decodeUnknown(string $bytes, string $type): array
{
    $length = strlen($bytes);
    $zeroes = substr_count($bytes, "\0");
    preg_match_all('/[\x20-\x7e]{4,}/', $bytes, $matches, PREG_OFFSET_CAPTURE);
    $printable = array_map(static fn (array $match): array => ['offset' => $match[1], 'text' => $match[0]], $matches[0]);

    return decodedStructure("Undecoded $type Binary Structure", $bytes, $length, [
        'word_aligned' => $length % 2 === 0, 'u16_word_count' => intdiv($length, 2), 'zero_byte_count' => $zeroes,
        'zero_byte_fraction' => $length ? round($zeroes / $length, 6, PHP_ROUND_HALF_EVEN) : 0,
        'printable_ascii_runs' => $printable, 'structure_status' => 'unresolved',
    ]);
}

/** Parse the text layout whose style runs and line starts correspond to PICT 131. */
function decodeTextLayout(string $bytes): array
{
    $length = strlen($bytes);
    if ($length !== 0x252 || readLong($bytes, 4) !== $length) {
        throw new DecodeError('MDPL size word does not match its length');
    }
    $blocks = [];
    foreach ([0x5c, 0x80, 0x8c, 0xbc, 0xc8, 0xd4] as $i => $offset) {
        $blocks[] = ['index' => $i + 1, 'directory_offset' => $offset, 'flag' => readLong($bytes, $offset),
            'offset' => readLong($bytes, $offset + 4), 'length' => readLong($bytes, $offset + 8)];
    }
    for ($i = 1; $i < 5; $i++) {
        $previous = $blocks[$i - 1];
        if ($previous['offset'] + $previous['length'] !== $blocks[$i]['offset']) {
            throw new DecodeError('MDPL directory blocks do not tile');
        }
    }
    if ($blocks[4]['offset'] + $blocks[4]['length'] !== $length || $blocks[5]['offset'] !== $length) {
        throw new DecodeError("MDPL directory does not end at the resource's end");
    }

    $styles = [];
    for ($index = 1, $offset = 0x100; $index <= 3; $index++, $offset += 0x12) {
        $styles[] = ['index' => $index, 'offset' => $offset, 'line_height' => readWord($bytes, $offset + 2),
            'ascent' => readWord($bytes, $offset + 4), 'font_id' => readWord($bytes, $offset + 6),
            'face' => ord($bytes[$offset + 8]), 'size' => readWord($bytes, $offset + 10)];
    }

    $textLength = readWord($bytes, 0x182);
    $lines = readWord($bytes, 0x184);
    $starts = [];
    $offset = 0x188;
    for ($i = 0; $i <= $lines; $i++, $offset += 2) {
        $starts[] = readWord($bytes, $offset);
    }
    $runs = [];
    while (($style = readWord($bytes, $offset + 2)) !== 0xffff) {
        $runs[] = ['start' => readWord($bytes, $offset), 'style' => $style];
        $offset += 4;
    }
    $runsEnd = readWord($bytes, $offset);
    $offset += 4;
    $metrics = [];
    while ($offset + 4 <= $length) {
        $metrics[] = ['line_height' => readWord($bytes, $offset), 'ascent' => readWord($bytes, $offset + 2)];
        $offset += 4;
    }
    if ($textLength !== $blocks[5]['length'] || $starts[$lines] !== $textLength || count($metrics) !== $lines + 1 || $offset !== $length) {
        throw new DecodeError('MDPL line tables are inconsistent');
    }

    return decodedStructure("Drawing-Program Text Object Layout (PICT 131's first text block)", $bytes, $length, [
        'size' => $length, 'text_length' => $textLength, 'line_count' => $lines, 'line_starts' => $starts,
        'style_runs' => $runs, 'style_runs_end' => $runsEnd, 'styles' => $styles, 'line_metrics' => $metrics,
        'matching_picture' => "PICT 131 (application comments 'MDPL' objects 7 and 8)",
        'game_code_references' => 0, 'uninterpreted_ranges' => ['0x0000-0x005b', '0x0136-0x0181'],
        'structure_status' => 'partially_resolved',
    ], $blocks);
}

/** Native structures used by the inventory builder, without the PNG comparisons. */
function decodeStructure(string $type, int $id, string $bytes, string $corpus): array
{
    return match ($type) {
        'ALRT' => decodeAlert($bytes), 'DLOG' => decodeDialog($bytes), 'DITL' => decodeDialogItems($bytes, $id),
        'CNTL' => decodeControl($bytes), 'MENU' => decodeMenu($bytes, $id),
        'STR#' => decodeStringList($bytes), 'TEXT' => $id === 128 ? decodeTwoLongs($bytes, true) : decodeText($bytes),
        'HELL' => decodeText($bytes, true), 'styl' => decodeStyles($bytes), 'vers' => decodeVersion($bytes), 'SIZE' => decodeSize($bytes),
        'FREF' => decodeFileReference($bytes), 'BNDL' => decodeBundle($bytes), 'clut' => decodeColorTable($bytes),
        'DREL' => decodeRelocations($bytes), 'HEL1' => decodeHellcatsSave($bytes, $id), 'ZERO' => decodeZeroRuns($bytes),
        'DATA' => match ($id) {
            0 => decodeInitializer($bytes, $corpus), 128 => decodeTwoLongs($bytes, false), default => decodeUnknown($bytes, $type),
        },
        'MDPL' => decodeTextLayout($bytes), 'snds' => decodeSound($bytes), 'CODE' => decodeCodeSegment($bytes, $id),
        default => throw new InvalidArgumentException("Unsupported native resource type: $type"),
    };
}
