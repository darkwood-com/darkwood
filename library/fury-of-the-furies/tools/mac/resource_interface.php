<?php

declare(strict_types=1);

namespace Fury\Mac;

use RuntimeException;

require_once __DIR__.'/resource_fields.php';

function decodeAlertResource(string $bytes): array
{
    if (strlen($bytes) !== 12) {
        throw new RuntimeException('ALRT must be 12 bytes');
    }
    $word = u16($bytes, 10);

    return decodedResource('Classic Macintosh AlertTemplate', $bytes, 12, [
        'bounds' => resourceRectangle($bytes),
        'ditl_id' => resourceInteger($bytes, 8, 'i16'),
        'stage_word' => sprintf('0x%04X', $word),
        'stages' => array_map(static fn (int $shift): int => ($word >> $shift) & 15, [12, 8, 4, 0]),
    ]);
}

function decodeDialogResource(string $bytes): array
{
    if (strlen($bytes) < 21) {
        throw new RuntimeException('DLOG shorter than fixed template plus title');
    }
    [$title, $end, $raw] = resourcePascalString($bytes, 20);

    return decodedResource('Classic Macintosh DialogTemplate', $bytes, $end, [
        'bounds' => resourceRectangle($bytes),
        'window_procedure_id' => u16($bytes, 8),
        'visible' => ord($bytes[10]) !== 0,
        'go_away_box' => ord($bytes[12]) !== 0,
        'refcon' => u32($bytes, 14),
        'ditl_id' => resourceInteger($bytes, 18, 'i16'),
        'title' => $title,
        'title_bytes_hex' => $raw,
    ]);
}

function decodeControlResource(string $bytes): array
{
    if (strlen($bytes) < 23) {
        throw new RuntimeException('CNTL is shorter than template');
    }
    [$title, $end, $raw] = resourcePascalString($bytes, 22);

    return decodedResource('Classic Macintosh ControlTemplate', $bytes, $end, [
        'bounds' => resourceRectangle($bytes),
        'initial_value' => resourceInteger($bytes, 8, 'i16'),
        'visible' => ord($bytes[10]) !== 0,
        'fill_byte' => ord($bytes[11]),
        'maximum' => resourceInteger($bytes, 12, 'i16'),
        'minimum' => resourceInteger($bytes, 14, 'i16'),
        'procedure_id' => resourceInteger($bytes, 16, 'i16'),
        'refcon' => u32($bytes, 18),
        'title' => $title,
        'title_bytes_hex' => $raw,
    ]);
}

function decodeDialogItem(string $bytes, int $index, int $offset, string $data): array
{
    $typeByte = ord($bytes[$offset + 12]);
    $kind = $typeByte & 0x7F;
    $type = match ($kind) {
        0 => 'user_item', 4 => 'button', 5 => 'checkbox', 6 => 'radio_button',
        8 => 'static_text', 16 => 'editable_text', 32 => 'icon', 64 => 'picture',
        default => 'unknown',
    };
    $item = [
        'index' => $index, 'offset' => $offset,
        'reserved_handle' => u32($bytes, $offset),
        'bounds' => resourceRectangle($bytes, $offset + 4),
        'type_byte' => sprintf('0x%02X', $typeByte), 'type_code' => $kind, 'item_type' => $type,
        'enabled' => ($typeByte & 0x80) === 0, 'data_length' => strlen($data), 'data_hex' => bin2hex($data),
    ];
    if (in_array($kind, [4, 5, 6, 8, 16], true)) {
        $item['text'] = macRoman($data);
        preg_match_all('/\^[0-9]/', $item['text'], $matches);
        $item['placeholders'] = $matches[0];
    } elseif (in_array($kind, [32, 64], true) && strlen($data) === 2) {
        $item['referenced_resource_id'] = resourceInteger($data, 0, 'i16');
        $item['referenced_resource_type'] = $kind === 32 ? 'ICON' : 'PICT';
    }
    $text = $item['text'] ?? '';

    return $item + [
        'descriptive_identity' => $text !== '' ? $text : match ($type) {
            'user_item' => 'custom drawing region', 'editable_text' => 'editable text field',
            'static_text' => 'dynamic or empty static text field', 'picture' => 'picture item',
            'icon' => 'icon item', default => str_replace('_', ' ', $type),
        },
        'alignment' => 'word_aligned',
        'padding_bytes' => ($offset + 14 + strlen($data)) & 1,
    ];
}

function decodeDialogItemsResource(string $bytes): array
{
    $size = strlen($bytes);
    if ($size < 2) {
        throw new RuntimeException('DITL lacks count');
    }
    $count = u16($bytes, 0) + 1;
    $offset = 2;
    $items = [];
    $complete = true;
    for ($index = 1; $index <= $count; ++$index) {
        $start = $offset + 14;
        if ($start > $size) {
            $items[] = [
                'index' => $index, 'offset' => $offset, 'status' => 'TRUNCATED',
                'available_bytes_hex' => bin2hex(substr($bytes, $offset)),
                'minimum_missing_bytes' => $start - $size,
            ];
            $offset = $size;
            $complete = false;
            break;
        }
        $length = ord($bytes[$offset + 13]);
        $end = $start + $length;
        if ($end > $size) {
            throw new RuntimeException("DITL item $index data truncated");
        }
        $items[] = decodeDialogItem($bytes, $index, $offset, substr($bytes, $start, $length));
        $offset = $end + ($end & 1);
    }

    return decodedResource('Classic Macintosh Dialog Item List', $bytes, $offset, [
        'encoded_count_minus_one' => $count - 1, 'item_count' => $count,
        'decoded_item_count' => $complete ? $count : $count - 1, 'parse_complete' => $complete,
        'structure_status' => $complete ? 'verified' : 'partial_truncated',
    ], $items);
}

function decodeMenuResource(string $bytes, int $id): array
{
    $size = strlen($bytes);
    if ($size < 15) {
        throw new RuntimeException('MENU shorter than header');
    }
    [$title, $offset, $titleRaw] = resourcePascalString($bytes, 14);
    $flags = u32($bytes, 10);
    $items = [];
    while ($offset < $size) {
        if ($bytes[$offset] === "\0") {
            ++$offset;
            break;
        }
        $index = count($items) + 1;
        [$text, $end, $raw] = resourcePascalString($bytes, $offset);
        if ($end + 4 > $size) {
            throw new RuntimeException("MENU item $index attributes truncated");
        }
        [$icon, $key, $mark, $style] = array_values(unpack('C4', $bytes, $end));
        $separator = $text === '-';
        $handler = match (true) {
            $separator => 'no action (separator)',
            $id === 3 => sprintf('SystemEdit(%d); SysBeep(5) if unhandled', $index - 1),
            default => null,
        };
        $items[] = [
            'index' => $index, 'text' => $text, 'text_bytes_hex' => $raw, 'separator' => $separator,
            'icon_number' => $icon, 'keyboard_equivalent' => $key >= 32 && $key < 127 ? chr($key) : null,
            'keyboard_byte' => $key, 'mark_or_submenu' => $mark, 'style' => $style,
            'enabled' => $index < 32 && ($flags & (1 << $index)) !== 0,
            'command_handler' => $handler, 'command_handler_status' => $handler === null ? 'UNKNOWN' : 'VERIFIED',
        ];
        $offset = $end + 4;
    }

    return decodedResource('Classic Macintosh Menu Resource', $bytes, $offset, [
        'menu_id' => resourceInteger($bytes, 0, 'i16'),
        'width' => resourceInteger($bytes, 2, 'i16'),
        'height' => resourceInteger($bytes, 4, 'i16'),
        'menu_definition_proc' => u32($bytes, 6), 'enable_flags' => sprintf('0x%08X', $flags),
        'title' => $title, 'title_bytes_hex' => $titleRaw, 'item_count' => count($items),
    ], $items);
}
