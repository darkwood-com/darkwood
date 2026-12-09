<?php

declare(strict_types=1);

namespace Fury\Mac;

use RuntimeException;

require_once __DIR__.'/resource_fields.php';

function resourcePalette(string $bytes, int $offset, int $count, bool $embedded = false): array
{
    $colors = [];
    for ($index = 0; $index < $count; ++$index, $offset += 8) {
        $rgb16 = [resourceInteger($bytes, $offset + 2), resourceInteger($bytes, $offset + 4), resourceInteger($bytes, $offset + 6)];
        $rgb8 = array_map(static fn (int $value): int => (int) round($value * 255 / 65535), $rgb16);
        $color = [
            'entry' => $index, 'value' => resourceInteger($bytes, $offset),
            'rgb16' => $rgb16, 'rgb8' => $rgb8, 'hex_rgb8' => sprintf('#%02X%02X%02X', ...$rgb8),
        ];
        $colors[] = $embedded ? ['kind' => 'palette_entry'] + $color : $color;
    }

    return $colors;
}

function decodePaletteResource(string $bytes): array
{
    if (strlen($bytes) < 8) {
        throw new RuntimeException('clut header truncated');
    }
    $count = u16($bytes, 6) + 1;
    $end = 8 + 8 * $count;
    if (strlen($bytes) < $end) {
        throw new RuntimeException('clut color entries truncated');
    }

    return decodedResource('Macintosh ColorTable', $bytes, $end, [
        'seed' => u32($bytes, 0), 'flags' => sprintf('0x%04X', u16($bytes, 4)),
        'encoded_size_minus_one' => $count - 1, 'color_count' => $count,
    ], resourcePalette($bytes, 8, $count));
}

function decodeIconResource(string $bytes, string $type): array
{
    $format = ['icl4' => 'icI4', 'icl8' => 'icI8'][$type] ?? $type;
    [$width, $depth, $mask] = match ($format) {
        'ICON' => [32, 1, false], 'ICN#' => [32, 1, true], 'icI4' => [32, 4, false], 'icI8' => [32, 8, false],
        'ics#' => [16, 1, true], 'ics4' => [16, 4, false], 'ics8' => [16, 8, false],
    };
    $pixelBytes = intdiv($width * $width * $depth, 8);
    $maskBytes = $mask ? intdiv($width * $width, 8) : 0;
    $expected = $pixelBytes + $maskBytes;
    $size = strlen($bytes);
    if ($size !== $expected) {
        throw new RuntimeException("$format expected $expected bytes, got $size");
    }

    return decodedResource('Classic Macintosh Icon Bitmap', $bytes, $size, [
        'width' => $width, 'height' => $width, 'depth_bits' => $depth, 'has_embedded_mask' => $mask,
        'pixel_data_bytes' => $pixelBytes, 'mask_data_bytes' => $maskBytes, 'palette_reference' => null,
    ]);
}

function decodeColourIconResource(string $bytes): array
{
    $size = strlen($bytes);
    if ($size < 90) {
        throw new RuntimeException('cicn shorter than CIcon header and color table');
    }
    $pixelRowBytes = u16($bytes, 4) & 0x3FFF;
    $bounds = resourceRectangle($bytes, 6);
    $maskRowBytes = u16($bytes, 54) & 0x3FFF;
    $maskBounds = resourceRectangle($bytes, 56);
    $bitmapRowBytes = u16($bytes, 68) & 0x3FFF;
    $bitmapBounds = resourceRectangle($bytes, 70);
    $maskSize = $maskRowBytes * $maskBounds['height'];
    $bitmapSize = $bitmapRowBytes * $bitmapBounds['height'];
    $maskOffset = 82;
    $bitmapOffset = $maskOffset + $maskSize;
    $table = $bitmapOffset + $bitmapSize;
    if ($table < 0 || $table + 8 > $size) {
        throw new RuntimeException('cicn mask/bitmap data exceeds payload');
    }
    $colors = u16($bytes, $table + 6) + 1;
    $pixelOffset = $table + 8 + $colors * 8;
    $pixelSize = $pixelRowBytes * $bounds['height'];
    $end = $pixelOffset + $pixelSize;
    if ($pixelOffset > $size || $end > $size) {
        throw new RuntimeException('cicn indexed pixel data is truncated');
    }

    return decodedResource('Classic Macintosh Color Icon', $bytes, $end, [
        'bounds' => $bounds, 'width' => $bounds['width'], 'height' => $bounds['height'],
        'depth_bits' => u16($bytes, 32), 'pixel_row_bytes' => $pixelRowBytes,
        'component_count' => u16($bytes, 34), 'component_size_bits' => u16($bytes, 36),
        'pack_type' => u16($bytes, 16), 'pack_size' => u32($bytes, 18),
        'horizontal_resolution_fixed' => sprintf('0x%08X', u32($bytes, 22)),
        'vertical_resolution_fixed' => sprintf('0x%08X', u32($bytes, 26)),
        'mask_bounds' => $maskBounds, 'mask_row_bytes' => $maskRowBytes,
        'bitmap_bounds' => $bitmapBounds, 'bitmap_row_bytes' => $bitmapRowBytes,
        'mask_data_offset' => $maskOffset, 'mask_data_bytes' => $maskSize,
        'monochrome_bitmap_offset' => $bitmapOffset, 'monochrome_bitmap_bytes' => $bitmapSize,
        'color_table_offset' => $table, 'color_table_seed' => u32($bytes, $table),
        'color_table_flags' => sprintf('0x%04X', u16($bytes, $table + 4)), 'color_count' => $colors,
        'indexed_pixel_data_offset' => $pixelOffset, 'indexed_pixel_data_bytes' => $pixelSize,
    ], resourcePalette($bytes, $table + 8, $colors, true));
}

function decodeSoundResource(string $bytes): array
{
    $size = strlen($bytes);
    if ($size < 42) {
        throw new RuntimeException('snd resource shorter than sampled-sound header');
    }
    $format = u16($bytes, 0);
    if ($format !== 1) {
        throw new RuntimeException("unsupported snd format $format");
    }
    $modifiers = u16($bytes, 2);
    $offset = 4 + $modifiers * 6;
    $count = resourceInteger($bytes, $offset);
    $offset += 2;
    $commands = [];
    $header = null;
    for ($index = 1; $index <= $count; ++$index, $offset += 8) {
        $command = resourceInteger($bytes, $offset);
        $code = $command & 0x7FFF;
        $param1 = resourceInteger($bytes, $offset + 2);
        $param2 = resourceInteger($bytes, $offset + 4, 'u32');
        $commands[] = [
            'index' => $index, 'command' => sprintf('0x%04X', $command),
            'data_offset_flag' => ($command & 0x8000) !== 0, 'command_code' => $code, 'param1' => $param1, 'param2' => $param2,
        ];
        if ($code === 80 || $code === 81) {
            $header = $param2;
        }
    }
    if ($header === null || $header + 22 > $size) {
        throw new RuntimeException('snd has no valid buffer/sound command header');
    }
    $length = u32($bytes, $header + 4);
    $rate = u32($bytes, $header + 8);
    $encoding = ord($bytes[$header + 20]);
    $sample = $header + 22;
    if ($encoding !== 0) {
        throw new RuntimeException("unsupported compressed snd encoding $encoding");
    }
    if ($sample + $length > $size) {
        throw new RuntimeException('snd sample bytes are truncated');
    }

    return decodedResource('Classic Macintosh snd Format 1 Sampled Sound', $bytes, $sample + $length, [
        'format_number' => $format, 'modifier_count' => $modifiers,
        'modifier_synth_id' => $modifiers ? u16($bytes, 4) : null,
        'modifier_init_options' => $modifiers ? sprintf('0x%08X', u32($bytes, 6)) : null,
        'command_count' => $count, 'sound_header_offset' => $header,
        'sample_pointer' => u32($bytes, $header), 'sample_length' => $length,
        'sample_rate_fixed_16_16' => sprintf('0x%08X', $rate), 'sample_rate_hz' => $rate / 65536.0,
        'loop_start' => u32($bytes, $header + 12), 'loop_end' => u32($bytes, $header + 16),
        'encoding' => $encoding, 'compression' => 'none', 'channels' => 1,
        'sample_width_bits' => 8, 'base_frequency_midi' => ord($bytes[$header + 21]),
        'sample_data_offset' => $sample, 'sample_sha256' => hash('sha256', substr($bytes, $sample, $length)),
    ], $commands);
}
