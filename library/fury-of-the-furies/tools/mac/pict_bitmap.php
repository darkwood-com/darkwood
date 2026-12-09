<?php

declare(strict_types=1);

namespace Fury\Mac;

use RuntimeException;

require_once __DIR__.'/hfs.php';

/** Decode one PackBits row, ignoring its no-op markers. */
function unpackPictRow(string $bytes, int $offset, int $length): string
{
    $row = '';
    while (strlen($row) < $length) {
        $count = ord(bytesAt($bytes, $offset++, 1));
        if ($count < 128) {
            $row .= bytesAt($bytes, $offset, $count + 1);
            $offset += $count + 1;
        } elseif ($count > 128) {
            $row .= str_repeat(bytesAt($bytes, $offset++, 1), 257 - $count);
        }
    }

    return substr($row, 0, $length);
}

function pictColours(string $bytes, array $element): ?array
{
    if (!$element['pixmap']) {
        return null;
    }
    $table = $element['colour_table_offset'];
    $device = (u16($bytes, $table + 4) & 0x8000) !== 0;
    $colours = [];
    for ($index = 0; $index < $element['colour_table_entries']; ++$index) {
        $offset = $table + 8 + 8 * $index;
        $key = $device ? $index : u16($bytes, $offset);
        $colours[$key] = chr(u16($bytes, $offset + 2) >> 8)
            .chr(u16($bytes, $offset + 4) >> 8).chr(u16($bytes, $offset + 6) >> 8);
    }

    return $colours;
}

/** Render the supported bitmap-only srcCopy subset without inventing vector rendering. */
function renderPictBitmap(string $bytes, array $decoded): ?array
{
    if (!empty($decoded['properties']['text'])) {
        return null;
    }
    foreach ($decoded['elements'] as $element) {
        $opcode = hexdec($element['opcode']);
        if ($opcode >= 0x20 && $opcode <= 0x8F && !in_array($opcode, [0x2C, 0x2D, 0x2E], true)) {
            return null;
        }
    }
    $frame = $decoded['properties']['bounds'];
    $width = $frame['width'];
    $height = $frame['height'];
    if ($width <= 0 || $height <= 0) {
        return null;
    }
    $canvas = str_repeat("\xFF", $width * $height * 3);
    $drew = false;
    foreach ($decoded['elements'] as $element) {
        if (!isset($element['row_data_offset'])) {
            continue;
        }
        $destination = $element['destination'];
        $depth = $element['pixel_size'] ?? 1;
        if (!in_array($element['transfer_mode'], [0, 0x40], true) || !in_array($depth, [1, 2, 4, 8], true)
            || $element['source']['width'] !== $destination['width'] || $element['source']['height'] !== $destination['height']) {
            return null;
        }
        $colours = pictColours($bytes, $element);
        $offset = $element['row_data_offset'];
        $rowBytes = $element['row_bytes'];
        $packed = in_array($element['name'], ['PackBitsRect', 'PackBitsRgn'], true) && $rowBytes >= 8;
        $bounds = $element['bounds'];
        for ($y = 0; $y < $element['rows']; ++$y) {
            if ($packed) {
                $count = $rowBytes > 250 ? u16($bytes, $offset) : ord(bytesAt($bytes, $offset, 1));
                $offset += $rowBytes > 250 ? 2 : 1;
                $row = unpackPictRow($bytes, $offset, $rowBytes);
                $offset += $count;
            } else {
                $row = bytesAt($bytes, $offset, $rowBytes);
                $offset += $rowBytes;
            }
            $screenY = $bounds['top'] + $y;
            if ($screenY < $destination['top'] || $screenY >= $destination['bottom'] || $screenY < $frame['top'] || $screenY >= $frame['bottom']) {
                continue;
            }
            for ($x = $destination['left'] - $bounds['left']; $x < $destination['right'] - $bounds['left']; ++$x) {
                $frameX = $bounds['left'] + $x - $frame['left'];
                if ($frameX < 0 || $frameX >= $width) {
                    continue;
                }
                $bit = $x * $depth;
                $byte = $row[(int) floor($bit / 8)] ?? null;
                if ($byte === null) {
                    throw new RuntimeException('PICT pixel is outside its row');
                }
                $value = (ord($byte) >> (8 - $depth - ($bit & 7))) & ((1 << $depth) - 1);
                $colour = $colours !== null ? ($colours[$value] ?? "\0\0\0") : ($value === 0 ? "\xFF\xFF\xFF" : "\0\0\0");
                $pixel = (($screenY - $frame['top']) * $width + $frameX) * 3;
                $canvas[$pixel] = $colour[0];
                $canvas[$pixel + 1] = $colour[1];
                $canvas[$pixel + 2] = $colour[2];
                $drew = true;
            }
        }
    }

    return $drew ? [$width, $height, $canvas] : null;
}

function encodePictPng(int $width, int $height, string $canvas): string
{
    $rows = '';
    for ($row = 0, $stride = $width * 3; $row < $height; ++$row) {
        $rows .= "\0".substr($canvas, $row * $stride, $stride);
    }
    $chunk = static fn (string $type, string $payload): string => pack('N', strlen($payload)).$type.$payload.pack('N', crc32($type.$payload));

    return "\x89PNG\r\n\x1A\n".$chunk('IHDR', pack('NNCCCCC', $width, $height, 8, 2, 0, 0, 0))
        .$chunk('IDAT', gzcompress($rows, 9)).$chunk('IEND', '');
}
