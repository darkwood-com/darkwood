<?php

declare(strict_types=1);

namespace Fury\Mac;

use RuntimeException;

require_once __DIR__.'/resource_fields.php';

const PICT_FIXED_BYTES = [
    0x00 => 0, 0x02 => 8, 0x03 => 2, 0x04 => 1, 0x05 => 2, 0x06 => 4, 0x07 => 4, 0x08 => 2, 0x09 => 8, 0x0A => 8,
    0x0B => 4, 0x0C => 4, 0x0D => 2, 0x0E => 4, 0x0F => 4, 0x10 => 8, 0x15 => 2, 0x16 => 2, 0x1A => 6, 0x1B => 6,
    0x1C => 0, 0x1D => 6, 0x1E => 0, 0x1F => 6, 0x20 => 8, 0x21 => 4, 0x22 => 6, 0x23 => 2,
];

const PICT_OPCODE_NAMES = [
    0x00 => 'NOP', 0x01 => 'Clip', 0x02 => 'BkPat', 0x03 => 'TxFont', 0x04 => 'TxFace', 0x05 => 'TxMode',
    0x06 => 'SpExtra', 0x07 => 'PnSize', 0x08 => 'PnMode', 0x09 => 'PnPat', 0x0A => 'FillPat', 0x0B => 'OvSize',
    0x0C => 'Origin', 0x0D => 'TxSize', 0x0E => 'FgColor', 0x0F => 'BkColor', 0x10 => 'TxRatio',
    0x11 => 'Version', 0x1E => 'DefHilite', 0x28 => 'LongText', 0x29 => 'DHText', 0x2A => 'DVText',
    0x2B => 'DHDVText', 0x2C => 'FontName', 0x2E => 'GlyphState', 0x31 => 'paintRect', 0x90 => 'BitsRect',
    0x91 => 'BitsRgn', 0x98 => 'PackBitsRect', 0x99 => 'PackBitsRgn', 0xA0 => 'ShortComment',
    0xA1 => 'LongComment', 0xFF => 'OpEndPic', 0x0C00 => 'HeaderOp',
];

function pictByte(string $bytes, int $offset): int
{
    if (!isset($bytes[$offset])) {
        throw new RuntimeException('index out of range');
    }

    return ord($bytes[$offset]);
}

/** Recover the bitmap or PixMap layout and skip its serialized rows. */
function readPictPixelLayout(string $bytes, int $offset, bool $versionTwo, int $opcode): array
{
    $flags = resourceInteger($bytes, $offset);
    $pixmap = $versionTwo && ($flags & 0x8000) !== 0;
    $rowBytes = $flags & 0x3FFF;
    $bounds = resourceRectangle($bytes, $offset + 2);
    $rows = $bounds['height'];
    if ($rows < 0) {
        throw new RuntimeException('PICT bitmap has a negative row count');
    }
    $offset += 10;
    $details = ['pixmap' => $pixmap, 'row_bytes' => $rowBytes, 'bounds' => $bounds, 'rows' => $rows];
    if ($pixmap) {
        $details['pixel_size'] = resourceInteger($bytes, $offset + 18);
        $offset += 36;
        $details['colour_table_entries'] = resourceInteger($bytes, $offset + 6) + 1;
        $details['colour_table_offset'] = $offset;
        $offset += 8 + 8 * $details['colour_table_entries'];
    }
    $details['source'] = resourceRectangle($bytes, $offset);
    $details['destination'] = resourceRectangle($bytes, $offset + 8);
    $details['transfer_mode'] = resourceInteger($bytes, $offset + 16);
    $offset += 18;
    if ($opcode === 0x91 || $opcode === 0x99) {
        $offset += resourceInteger($bytes, $offset);
    }
    $details['row_data_offset'] = $offset;
    $packed = $opcode === 0x98 || $opcode === 0x99;
    if (!$packed || $rowBytes < 8) {
        return [$offset + $rows * $rowBytes, $details];
    }
    for ($row = 0; $row < $rows; ++$row) {
        $offset += $rowBytes > 250 ? 2 + resourceInteger($bytes, $offset) : 1 + pictByte($bytes, $offset);
    }

    return [$offset, $details];
}

function decodePictResource(string $bytes): array
{
    $size = strlen($bytes);
    if ($size < 10) {
        throw new RuntimeException('PICT header truncated');
    }
    $versionTwo = $size >= 14 && u16($bytes, 10) === 0x0011 && u16($bytes, 12) === 0x02FF;
    $opcodeBytes = $versionTwo ? 2 : 1;
    $offset = 10;
    $elements = [];
    $texts = [];
    $comments = [];
    while ($offset < $size) {
        if ($versionTwo) {
            $offset += $offset & 1;
        }
        $opcode = $versionTwo ? resourceInteger($bytes, $offset) : pictByte($bytes, $offset);
        $entry = [
            'index' => count($elements) + 1, 'offset' => $offset,
            'opcode' => sprintf($versionTwo ? '0x%04X' : '0x%02X', $opcode), 'name' => PICT_OPCODE_NAMES[$opcode] ?? '',
        ];
        $offset += $opcodeBytes;
        $start = $offset;
        if ($opcode === 0xFF) {
            $elements[] = $entry + ['length' => 0];

            return decodedResource('QuickDraw Picture', $bytes, $offset, [
                'declared_size_word' => u16($bytes, 0), 'actual_size_bytes' => $size, 'bounds' => resourceRectangle($bytes, 2),
                'quickdraw_version' => $versionTwo ? 'version_2' : 'version_1',
                'opcode_stream_offset' => 10, 'opcode_decode_status' => 'verified',
                'opcode_count' => count($elements), 'comment_kinds' => $comments, 'text' => $texts, 'render_exports' => [],
            ], $elements);
        }
        if ($opcode === 0x11) {
            $offset += $opcodeBytes;
        } elseif ($opcode === 0x0C00) {
            $offset += 24;
        } elseif ($opcode === 0x01 || ($opcode >= 0x70 && $opcode <= 0x74) || ($opcode >= 0x80 && $opcode <= 0x84)) {
            $offset += resourceInteger($bytes, $offset);
        } elseif ($opcode >= 0x28 && $opcode <= 0x2B) {
            $offset += [0x28 => 4, 0x29 => 1, 0x2A => 1, 0x2B => 2][$opcode];
            $length = pictByte($bytes, $offset);
            $entry['text'] = macRoman(substr($bytes, $offset + 1, $length));
            $texts[] = $entry['text'];
            $offset += 1 + $length;
        } elseif ($opcode >= 0x2C && $opcode <= 0x2E) {
            if ($opcode === 0x2C) {
                $entry['font_id'] = resourceInteger($bytes, $offset + 2);
                $length = pictByte($bytes, $offset + 4);
                $entry['font_name'] = macRoman(substr($bytes, $offset + 5, $length));
            }
            $offset += 2 + resourceInteger($bytes, $offset);
        } elseif ($opcode === 0xA0 || $opcode === 0xA1) {
            $entry['kind'] = resourceInteger($bytes, $offset);
            $comments[] = $entry['kind'];
            $offset += $opcode === 0xA0 ? 2 : 4 + resourceInteger($bytes, $offset + 2);
        } elseif (in_array($opcode, [0x90, 0x91, 0x98, 0x99], true)) {
            [$offset, $details] = readPictPixelLayout($bytes, $offset, $versionTwo, $opcode);
            $entry += $details;
        } elseif (isset(PICT_FIXED_BYTES[$opcode])) {
            $offset += PICT_FIXED_BYTES[$opcode];
        } else {
            throw new RuntimeException(sprintf('PICT opcode 0x%X at 0x%X is not decoded', $opcode, $entry['offset']));
        }
        $elements[] = $entry + ['length' => $offset - $start];
    }

    throw new RuntimeException('PICT opcode stream ends without OpEndPic');
}
