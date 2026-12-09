<?php

declare(strict_types=1);

namespace Hellcats\ResEdit;

use GdImage;

use function Hellcats\MacResources\bytesAt;
use function Hellcats\MacResources\macRoman;
use function Hellcats\MacResources\readFile;

require_once __DIR__.'/resedit_structures.php';

const ICON_GEOMETRY = [
    'ICON' => [32, 1, false], 'ICN#' => [32, 1, true], 'icI4' => [32, 4, false], 'icI8' => [32, 8, false],
    'ics#' => [16, 1, true], 'ics4' => [16, 4, false], 'ics8' => [16, 8, false],
];

function decodeIcon(string $bytes, string $type): array
{
    [$size, $depth, $masked] = ICON_GEOMETRY[$type];
    $pixels = intdiv($size * $size * $depth, 8);
    $mask = $masked ? intdiv($size * $size, 8) : 0;
    $expected = $pixels + $mask;
    $length = strlen($bytes);
    if ($length !== $expected) {
        throw new DecodeError("$type expected $expected bytes, got $length");
    }

    return decodedStructure('Classic Macintosh Icon Bitmap', $bytes, $length, [
        'width' => $size, 'height' => $size, 'depth_bits' => $depth, 'has_embedded_mask' => $masked,
        'pixel_data_bytes' => $pixels, 'mask_data_bytes' => $mask, 'palette_reference' => null,
    ]);
}

/** Decode the serialized CIcon, including all embedded palette entries. */
function decodeColourIcon(string $bytes): array
{
    $length = strlen($bytes);
    if ($length < 90) {
        throw new DecodeError('cicn shorter than CIcon header and color table');
    }
    $pixelRowBytes = readWord($bytes, 4) & 0x3fff;
    $bounds = decodeRect($bytes, 6);
    $depth = readWord($bytes, 32);
    $maskRowBytes = readWord($bytes, 54) & 0x3fff;
    $maskBounds = decodeRect($bytes, 56);
    $bitmapRowBytes = readWord($bytes, 68) & 0x3fff;
    $bitmapBounds = decodeRect($bytes, 70);
    $maskSize = $maskRowBytes * $maskBounds['height'];
    $bitmapSize = $bitmapRowBytes * $bitmapBounds['height'];
    $maskOffset = 82;
    $bitmapOffset = $maskOffset + $maskSize;
    $tableOffset = $bitmapOffset + $bitmapSize;
    if ($tableOffset + 8 > $length || $tableOffset < $maskOffset) {
        throw new DecodeError('cicn mask/bitmap data exceeds payload');
    }

    $count = readWord($bytes, $tableOffset + 6) + 1;
    $pixelOffset = $tableOffset + 8 + $count * 8;
    $pixelSize = $pixelRowBytes * $bounds['height'];
    $end = $pixelOffset + $pixelSize;
    if ($end > $length || $pixelSize < 0) {
        throw new DecodeError('cicn indexed pixel data is truncated');
    }
    $colors = [];
    for ($i = 0; $i < $count; $i++) {
        $colors[] = ['kind' => 'palette_entry'] + colourEntry($bytes, $tableOffset + 8 + $i * 8, $i);
    }

    return decodedStructure('Classic Macintosh Color Icon', $bytes, $end, [
        'bounds' => $bounds, 'width' => $bounds['width'], 'height' => $bounds['height'],
        'depth_bits' => $depth, 'pixel_row_bytes' => $pixelRowBytes,
        'component_count' => readWord($bytes, 34), 'component_size_bits' => readWord($bytes, 36),
        'pack_type' => readWord($bytes, 16), 'pack_size' => readLong($bytes, 18),
        'horizontal_resolution_fixed' => sprintf('0x%08X', readLong($bytes, 22)),
        'vertical_resolution_fixed' => sprintf('0x%08X', readLong($bytes, 26)),
        'mask_bounds' => $maskBounds, 'mask_row_bytes' => $maskRowBytes,
        'bitmap_bounds' => $bitmapBounds, 'bitmap_row_bytes' => $bitmapRowBytes,
        'mask_data_offset' => $maskOffset, 'mask_data_bytes' => $maskSize,
        'monochrome_bitmap_offset' => $bitmapOffset, 'monochrome_bitmap_bytes' => $bitmapSize,
        'color_table_offset' => $tableOffset, 'color_table_seed' => readLong($bytes, $tableOffset),
        'color_table_flags' => sprintf('0x%04X', readWord($bytes, $tableOffset + 4)), 'color_count' => $count,
        'indexed_pixel_data_offset' => $pixelOffset, 'indexed_pixel_data_bytes' => $pixelSize,
    ], $colors);
}

function packedIndex(string $bytes, int $bit, int $depth): int
{
    $offset = intdiv($bit, 8);
    if ($offset < 0 || $offset >= strlen($bytes)) {
        throw new DecodeError(sprintf('Packed pixel at bit 0x%x exceeds bitmap data', $bit));
    }

    return (ord($bytes[$offset]) >> (8 - $depth - $bit % 8)) & ((1 << $depth) - 1);
}

function readByte(string $bytes, int $offset): int
{
    if ($offset < 0 || $offset >= strlen($bytes)) {
        throw new DecodeError(sprintf('Byte at 0x%x exceeds %d bytes', $offset, strlen($bytes)));
    }

    return ord($bytes[$offset]);
}

function packedRgb(array $color): int
{
    return ($color[0] << 16) | ($color[1] << 8) | $color[2];
}

/** @return array{GdImage, bool} PNG image and whether the file has an explicit alpha channel. */
function loadResourcePng(string $path): array
{
    $data = readFile($path);
    $image = @imagecreatefromstring($data);
    if ($image === false) {
        throw new DecodeError("Invalid PNG export $path");
    }
    $alpha = in_array(ord($data[25]), [4, 6], true);
    if (!imageistruecolor($image)) {
        imagepalettetotruecolor($image);
    }

    return [$image, $alpha];
}

/** Use the system's default Macintosh color tables. Values are packed RGB. */
function defaultIconColors(int $depth): array
{
    if ($depth === 4) {
        return [
            0xffffff, 0xfcf305, 0xff6402, 0xdd0806, 0xf20884, 0x4600a5, 0x0000d4, 0x02abea,
            0x1fb714, 0x006411, 0x562c05, 0x90713a, 0xc0c0c0, 0x808080, 0x404040, 0x000000,
        ];
    }

    $colors = [];
    $cube = [0xff, 0xcc, 0x99, 0x66, 0x33, 0x00];
    foreach ($cube as $red) {
        foreach ($cube as $green) {
            foreach ($cube as $blue) {
                if (($red | $green | $blue) !== 0) {
                    $colors[] = packedRgb([$red, $green, $blue]);
                }
            }
        }
    }
    $ramp = [0xee, 0xdd, 0xbb, 0xaa, 0x88, 0x77, 0x55, 0x44, 0x22, 0x11];
    foreach ([0x10000, 0x100, 1, 0x10101] as $factor) {
        foreach ($ramp as $value) {
            $colors[] = $value * $factor;
        }
    }

    return [...$colors, 0];
}

function compareIndexedIcon(string $bytes, string $type, string $path, string $relative): array
{
    [$image] = loadResourcePng($path);
    [$size, $depth] = ICON_GEOMETRY[$type];
    $colors = defaultIconColors($depth);
    $actual = [imagesx($image), imagesy($image)];
    $expected = $size * $size;
    $count = min($actual[0] * $actual[1], $expected);
    $transparent = 0;
    $different = $expected - $count;
    $indices = [];
    for ($pixel = 0; $pixel < $count; $pixel++) {
        $value = packedIndex($bytes, $pixel * $depth, $depth);
        $color = imagecolorat($image, $pixel % $actual[0], intdiv($pixel, $actual[0]));
        if (($color >> 24) === 127) {
            $transparent++;
        } elseif (($color & 0xffffff) !== $colors[$value]) {
            $different++;
            $indices[$value] = true;
        }
    }
    $indices = array_keys($indices);
    sort($indices, SORT_NUMERIC);

    return ['status' => $different === 0 && $actual === [$size, $size] ? 'pixel_exact' : 'mismatch',
        'png_path' => $relative, 'png_dimensions' => $actual, 'palette' => "System default clut $depth",
        'compared_pixels' => $count - $transparent, 'transparent_pixels_not_compared' => $transparent,
        'differing_pixels' => $different, 'differing_indices' => $indices,
        'comparison' => 'indices through the default colour table versus PNG pixels'];
}

function compareImagePixels(GdImage $image, int $width, int $height, callable $expected, bool $alpha = false): array
{
    $actualWidth = imagesx($image);
    $actualHeight = imagesy($image);
    $count = min($width * $height, $actualWidth * $actualHeight);
    $different = abs($width * $height - $actualWidth * $actualHeight);
    for ($i = 0; $i < $count; $i++) {
        $color = imagecolorat($image, $i % $actualWidth, intdiv($i, $actualWidth));
        if (!$alpha) {
            $color &= 0xffffff;
        }
        if ($color !== $expected($i)) {
            $different++;
        }
    }

    return ['status' => $different === 0 ? 'pixel_exact' : 'mismatch',
        'png_dimensions' => [$actualWidth, $actualHeight], 'compared_pixels' => $count, 'differing_pixels' => $different];
}

function compareMonochromeIcon(string $bytes, object $properties, string $path, string $relative): array
{
    [$image, $explicitAlpha] = loadResourcePng($path);
    $alpha = $explicitAlpha && $properties->has_embedded_mask;
    $maskStart = $properties->pixel_data_bytes * 8;
    $color = static function (int $pixel) use ($bytes, $alpha, $maskStart): int {
        $bit = packedIndex($bytes, $pixel, 1);
        if ($alpha) {
            return $bit && packedIndex($bytes, $maskStart + $pixel, 1) ? 0 : 0x7f000000;
        }

        return $bit ? 0 : 0xffffff;
    };

    return compareImagePixels($image, $properties->width, $properties->height, $color, $alpha)
        + ['png_path' => $relative, 'comparison' => 'decoded 1-bit icon pixels (and mask for alpha exports) versus PNG pixels'];
}

function compareColourIcon(string $bytes, array $decoded, string $path, string $relative): array
{
    [$image] = loadResourcePng($path);
    $p = $decoded['properties'];
    $depth = $p->depth_bits;
    if ($depth !== 4 && $depth !== 2) {
        return ['status' => 'not_run', 'reason' => "unsupported comparison depth $depth"];
    }
    $colors = [];
    foreach ($decoded['elements'] as $entry) {
        $colors[$entry['value']] = packedRgb($entry['rgb8']);
    }
    $pixel = static function (int $i) use ($bytes, $p, $depth, $colors): int {
        $y = intdiv($i, $p->width);
        $x = $i % $p->width;
        $bit = ($p->indexed_pixel_data_offset + $y * $p->pixel_row_bytes) * 8 + $x * $depth;

        return $colors[packedIndex($bytes, $bit, $depth)] ?? 0;
    };

    return compareImagePixels($image, $p->width, $p->height, $pixel) + ['png_path' => $relative,
        'comparison' => 'decoded indexed pixels mapped through embedded cicn ColorTable versus PNG RGB pixels'];
}

const PICT_FIXED = [
    0x00 => 0, 0x02 => 8, 0x03 => 2, 0x04 => 1, 0x05 => 2, 0x06 => 4, 0x07 => 4, 0x08 => 2, 0x09 => 8,
    0x0a => 8, 0x0b => 4, 0x0c => 4, 0x0d => 2, 0x0e => 4, 0x0f => 4, 0x10 => 8, 0x15 => 2, 0x16 => 2,
    0x1a => 6, 0x1b => 6, 0x1c => 0, 0x1d => 6, 0x1e => 0, 0x1f => 6, 0x20 => 8, 0x21 => 4, 0x22 => 6,
    0x23 => 2, 0x30 => 8, 0x31 => 8, 0x32 => 8, 0x33 => 8, 0x34 => 8, 0x38 => 0, 0x39 => 0, 0x3a => 0,
    0x3b => 0, 0x3c => 0, 0x40 => 8, 0x41 => 8, 0x42 => 8, 0x43 => 8, 0x44 => 8, 0x48 => 0, 0x49 => 0,
    0x4a => 0, 0x4b => 0, 0x4c => 0, 0x50 => 8, 0x51 => 8, 0x52 => 8, 0x53 => 8, 0x54 => 8, 0x58 => 0,
    0x59 => 0, 0x5a => 0, 0x5b => 0, 0x5c => 0, 0x60 => 12, 0x61 => 12, 0x62 => 12, 0x63 => 12, 0x64 =>
    12, 0x68 => 4, 0x69 => 4, 0x6a => 4, 0x6b => 4, 0x6c => 4, 0x78 => 0, 0x79 => 0, 0x7a => 0, 0x7b =>
    0, 0x7c => 0, 0x88 => 0, 0x89 => 0, 0x8a => 0, 0x8b => 0, 0x8c => 0, 0xa0 => 2,
];

const PICT_NAMES = [
    0x00 => 'NOP', 0x01 => 'Clip', 0x02 => 'BkPat', 0x03 => 'TxFont', 0x04 => 'TxFace', 0x05 =>
    'TxMode', 0x06 => 'SpExtra', 0x07 => 'PnSize', 0x08 => 'PnMode', 0x09 => 'PnPat', 0x0a => 'FillPat',
    0x0b => 'OvSize', 0x0c => 'Origin', 0x0d => 'TxSize', 0x0e => 'FgColor', 0x0f => 'BkColor', 0x10 =>
    'TxRatio', 0x11 => 'Version', 0x1e => 'DefHilite', 0x28 => 'LongText', 0x29 => 'DHText', 0x2a =>
    'DVText', 0x2b => 'DHDVText', 0x2c => 'FontName', 0x2e => 'GlyphState', 0x31 => 'paintRect', 0x90 =>
    'BitsRect', 0x91 => 'BitsRgn', 0x98 => 'PackBitsRect', 0x99 => 'PackBitsRgn', 0xa0 =>
    'ShortComment', 0xa1 => 'LongComment', 0xff => 'OpEndPic', 0xc00 => 'HeaderOp',
];

/** BitMap/PixMap, color table, source/destination rectangles, and row data. */
function picturePixels(string $bytes, int $offset, bool $version2, bool $packed, bool $region): array
{
    $flags = readWord($bytes, $offset);
    $pixmap = $version2 && ($flags & 0x8000) !== 0;
    $rowBytes = $flags & 0x3fff;
    $bounds = decodeRect($bytes, $offset + 2);
    $rows = $bounds['height'];
    $offset += 10;
    $info = ['pixmap' => $pixmap, 'row_bytes' => $rowBytes, 'bounds' => $bounds, 'rows' => $rows];
    if ($pixmap) {
        $info['pixel_size'] = readWord($bytes, $offset + 18);
        $offset += 36;
        $count = readWord($bytes, $offset + 6) + 1;
        $info['colour_table_entries'] = $count;
        $info['colour_table_offset'] = $offset;
        $offset += 8 + 8 * $count;
    }

    $info['source'] = decodeRect($bytes, $offset);
    $info['destination'] = decodeRect($bytes, $offset + 8);
    $info['transfer_mode'] = readWord($bytes, $offset + 16);
    $offset += 18;
    if ($region) {
        $offset += readWord($bytes, $offset);
    }
    $info['row_data_offset'] = $offset;
    if (!$packed || $rowBytes < 8) {
        $offset += $rows * $rowBytes;
    } else {
        for ($row = 0; $row < $rows; $row++) {
            $offset += $rowBytes > 250 ? 2 + readWord($bytes, $offset) : 1 + readByte($bytes, $offset);
        }
    }

    return [$offset, $info];
}

function decodePicture(string $bytes): array
{
    $length = strlen($bytes);
    if ($length < 10) {
        throw new DecodeError('PICT header truncated');
    }
    $version2 = $length >= 14 && readWord($bytes, 10) === 0x0011 && readWord($bytes, 12) === 0x02ff;
    $offset = 10;
    $elements = $texts = $comments = [];
    while (true) {
        if ($offset >= $length) {
            throw new DecodeError('PICT opcode stream ends without OpEndPic');
        }
        if ($version2) {
            $offset += $offset & 1;
            $opcode = readWord($bytes, $offset);
            $start = $offset + 2;
        } else {
            $opcode = readByte($bytes, $offset);
            $start = $offset + 1;
        }
        $entry = ['index' => count($elements) + 1, 'offset' => $offset,
            'opcode' => sprintf($version2 ? '0x%04X' : '0x%02X', $opcode), 'name' => PICT_NAMES[$opcode] ?? ''];
        $offset = $start;
        if ($opcode === 0xff) {
            $elements[] = $entry + ['length' => 0];
            break;
        }

        if ($opcode === 0x11) {
            $offset += $version2 ? 2 : 1;
        } elseif ($opcode === 0x0c00) {
            $offset += 24;
        } elseif ($opcode === 0x01 || ($opcode >= 0x70 && $opcode <= 0x74) || ($opcode >= 0x80 && $opcode <= 0x84)) {
            $offset += readWord($bytes, $offset);
        } elseif ($opcode >= 0x28 && $opcode <= 0x2b) {
            $offset += [0x28 => 4, 0x29 => 1, 0x2a => 1, 0x2b => 2][$opcode];
            [$text, $offset] = readPascal($bytes, $offset);
            $entry['text'] = $text;
            $texts[] = $text;
        } elseif ($opcode >= 0x2c && $opcode <= 0x2e) {
            if ($opcode === 0x2c) {
                $entry['font_id'] = readWord($bytes, $offset + 2);
                [$entry['font_name']] = readPascal($bytes, $offset + 4);
            }
            $offset += 2 + readWord($bytes, $offset);
        } elseif ($opcode === 0xa0 || $opcode === 0xa1) {
            $entry['kind'] = readWord($bytes, $offset);
            $comments[] = $entry['kind'];
            $offset += $opcode === 0xa0 ? 2 : 4 + readWord($bytes, $offset + 2);
        } elseif (in_array($opcode, [0x90, 0x91, 0x98, 0x99], true)) {
            [$offset, $info] = picturePixels($bytes, $offset, $version2, $opcode >= 0x98, ($opcode & 1) !== 0);
            $entry += $info;
        } elseif (isset(PICT_FIXED[$opcode])) {
            $offset += PICT_FIXED[$opcode];
        } else {
            throw new DecodeError(sprintf('PICT opcode 0x%X at 0x%X is not decoded', $opcode, $entry['offset']));
        }
        if ($offset < $start) {
            throw new DecodeError('PICT opcode has a negative data length');
        }
        $elements[] = $entry + ['length' => $offset - $start];
    }

    return decodedStructure('QuickDraw Picture', $bytes, $offset, [
        'declared_size_word' => readWord($bytes, 0), 'actual_size_bytes' => $length,
        'bounds' => decodeRect($bytes, 2), 'quickdraw_version' => $version2 ? 'version_2' : 'version_1',
        'opcode_stream_offset' => 10, 'opcode_decode_status' => 'verified',
        'opcode_count' => count($elements), 'comment_kinds' => $comments, 'text' => $texts, 'render_exports' => [],
    ], $elements);
}

/** One QuickDraw row encoded as PackBits literal runs, repeats, and no-ops. */
function unpackPictureRow(string $bytes, int $offset, int $rowBytes): string
{
    $output = '';
    while (strlen($output) < $rowBytes) {
        $flag = readByte($bytes, $offset++);
        if ($flag < 128) {
            $count = $flag + 1;
            $output .= bytesAt($bytes, $offset, $count);
            $offset += $count;
        } elseif ($flag > 128) {
            $output .= str_repeat(chr(readByte($bytes, $offset++)), 257 - $flag);
        }
    }

    return substr($output, 0, $rowBytes);
}

function pictureColourTable(string $bytes, array $element): array
{
    $offset = $element['colour_table_offset'];
    $device = (readWord($bytes, $offset + 4) & 0x8000) !== 0;
    $colors = [];
    for ($i = 0; $i < $element['colour_table_entries']; $i++) {
        $at = $offset + 8 + $i * 8;
        $index = $device ? $i : readWord($bytes, $at);
        $colors[$index] = packedRgb([
            readWord($bytes, $at + 2) >> 8, readWord($bytes, $at + 4) >> 8, readWord($bytes, $at + 6) >> 8,
        ]);
    }

    return $colors;
}

/** Render the independently verifiable same-size srcCopy pixel opcodes. */
function drawPictureBitmap(string $bytes, array $element, array $frame, GdImage $canvas): void
{
    $colors = $element['pixmap'] ? pictureColourTable($bytes, $element) : [0xffffff, 0];
    $depth = $element['pixel_size'] ?? 1;
    $offset = $element['row_data_offset'];
    $rowBytes = $element['row_bytes'];
    $packed = $rowBytes >= 8 && in_array($element['name'], ['PackBitsRect', 'PackBitsRgn'], true);
    $bounds = $element['bounds'];
    $dst = $element['destination'];

    for ($y = 0; $y < $element['rows']; $y++) {
        if ($packed) {
            $countWidth = $rowBytes > 250 ? 2 : 1;
            $count = $countWidth === 2 ? readWord($bytes, $offset) : readByte($bytes, $offset);
            $row = unpackPictureRow($bytes, $offset + $countWidth, $rowBytes);
            $offset += $countWidth + $count;
        } else {
            $row = bytesAt($bytes, $offset, $rowBytes);
            $offset += $rowBytes;
        }

        $sy = $bounds['top'] + $y;
        if ($sy < $dst['top'] || $sy >= $dst['bottom']) {
            continue;
        }
        for ($x = $dst['left'] - $bounds['left']; $x < $dst['right'] - $bounds['left']; $x++) {
            $index = packedIndex($row, $x * $depth, $depth);
            imagesetpixel($canvas, $bounds['left'] + $x - $frame['left'], $sy - $frame['top'], $colors[$index] ?? 0);
        }
    }
}

function comparePicture(string $bytes, array $decoded, string $path, string $relative): array
{
    $properties = $decoded['properties'];
    if ($properties->text !== []) {
        return ['status' => 'not_run', 'png_path' => $relative, 'reason' => "The picture draws text, which needs the System's fonts to render."];
    }
    $frame = $properties->bounds;
    [$width, $height] = [$frame['width'], $frame['height']];
    if ($width <= 0 || $height <= 0) {
        throw new DecodeError('PICT frame has no pixels');
    }
    $canvas = imagecreatetruecolor($width, $height);
    imagefill($canvas, 0, 0, 0xffffff);
    foreach ($decoded['elements'] as $element) {
        if (!isset($element['row_data_offset'])) {
            continue;
        }
        if ($element['transfer_mode'] !== 0 || $element['source']['width'] !== $element['destination']['width']
            || $element['source']['height'] !== $element['destination']['height']) {
            return ['status' => 'not_run', 'reason' => "element {$element['index']} is not a same-size srcCopy"];
        }
        drawPictureBitmap($bytes, $element, $frame, $canvas);
    }
    [$image] = loadResourcePng($path);
    $expected = static fn (int $i): int => imagecolorat($canvas, $i % $width, intdiv($i, $width));
    $result = compareImagePixels($image, $width, $height, $expected);
    $result['status'] = $result['status'] === 'pixel_exact' && $result['png_dimensions'] === [$width, $height] ? 'pixel_exact' : 'mismatch';

    return $result + ['png_path' => $relative, 'comparison' => 'independently rendered bitmap opcodes versus PNG pixels'];
}

function compareResourcePng(string $type, string $bytes, array $decoded, string $root, string $relative): array
{
    $path = "$root/$relative";
    if (!is_file($path)) {
        return ['status' => 'not_run', 'reason' => 'PNG export is missing'];
    }
    if (!extension_loaded('gd')) {
        return ['status' => 'not_run', 'reason' => 'PHP GD is unavailable'];
    }

    return match ($type) {
        'PICT' => comparePicture($bytes, $decoded, $path, $relative),
        'cicn' => compareColourIcon($bytes, $decoded, $path, $relative),
        'ICON', 'ICN#', 'ics#' => compareMonochromeIcon($bytes, $decoded['properties'], $path, $relative),
        default => compareIndexedIcon($bytes, $type, $path, $relative),
    };
}
