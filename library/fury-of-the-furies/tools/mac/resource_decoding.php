<?php

declare(strict_types=1);

namespace Fury\Mac;

use RuntimeException;

require_once __DIR__.'/file_forks.php';
require_once __DIR__.'/pict_opcodes.php';
require_once __DIR__.'/resource_interface.php';
require_once __DIR__.'/resource_media.php';
require_once __DIR__.'/resource_metadata.php';
require_once __DIR__.'/code_jump_table.php';

function decodeOpaqueResource(string $bytes, string $type): array
{
    $size = strlen($bytes);
    $zeroBytes = substr_count($bytes, "\0");
    preg_match_all('/[\x20-\x7e]{4,}/', $bytes, $runs, PREG_OFFSET_CAPTURE);
    $printable = [];
    foreach ($runs[0] as [$text, $offset]) {
        $printable[] = ['offset' => $offset, 'text' => $text];
    }

    return [
        'format' => "Undecoded $type Binary Structure",
        'consumed_bytes' => $size,
        'trailing_bytes' => 0,
        'properties' => [
            'word_aligned' => $size % 2 === 0,
            'u16_word_count' => intdiv($size, 2),
            'zero_byte_count' => $zeroBytes,
            // Round the binary ratio directly, as the original JSON decoder did.
            'zero_byte_fraction' => $size === 0 ? 0 : (float) sprintf('%.6F', $zeroBytes / $size),
            'printable_ascii_runs' => $printable,
            'structure_status' => 'unresolved',
        ],
        'elements' => [],
    ];
}

function decodeCodeResource(string $bytes, int $id): array
{
    $size = strlen($bytes);
    $properties = [
        'segment_size_bytes' => $size,
        'first_u16_be' => resourceInteger($bytes, 0),
        'second_u16_be' => resourceInteger($bytes, 2),
        'architecture' => 'Motorola 68000',
        'decompilation_status' => 'see sibling .c and .decomp.c files',
    ];
    $elements = [];
    if ($id === 0) {
        if ($size < 16) {
            throw new RuntimeException('CODE 0 header truncated');
        }
        $tableSize = u32($bytes, 8);
        if ($tableSize % 8 !== 0 || 16 + $tableSize > $size) {
            throw new RuntimeException('CODE 0 jump-table size is inconsistent');
        }
        [$base, $entries] = readCodeJumpTable($bytes);
        foreach ($entries as $index => $entry) {
            if ($entry['move'] !== 0x3F3C || $entry['trap'] !== 0xA9F0) {
                throw new RuntimeException("CODE 0 jump-table entry $index lacks MOVE.W/LoadSeg stub");
            }
            $offset = 16 + $index * 8;
            $elements[] = [
                'kind' => 'loadseg_jump_table_entry',
                'index' => $index,
                'a5_offset' => $base + $index * 8,
                'record_file_offset' => $offset,
                'stored_tail' => $entry['offset'],
                'target_file_offset' => $entry['offset'] + 4,
                'segment_id' => $entry['segment'],
                'loader_stub_hex' => bin2hex(substr($bytes, $offset + 2, 6)),
            ];
        }
        $properties += [
            'above_a5_size' => u32($bytes, 0),
            'below_a5_size' => u32($bytes, 4),
            'jump_table_size_bytes' => $tableSize,
            'jump_table_a5_offset' => $base,
            'jump_table_entry_count' => count($entries),
        ];
    }

    return [
        'format' => 'Motorola 68000 CODE Segment',
        'consumed_bytes' => $size,
        'trailing_bytes' => 0,
        'properties' => $properties,
        'elements' => $elements,
    ];
}

function decodeMacResource(string $type, int $id, string $payload): array
{
    try {
        $decoded = match ($type) {
            'ALRT' => decodeAlertResource($payload),
            'BNDL' => decodeBundleResource($payload),
            'CNTL' => decodeControlResource($payload),
            'CODE' => decodeCodeResource($payload, $id),
            'DITL' => decodeDialogItemsResource($payload),
            'DLOG' => decodeDialogResource($payload),
            'DREL' => decodeRelocationsResource($payload),
            'FREF' => decodeFileReferenceResource($payload),
            'ICN#', 'ICON', 'icl4', 'icl8', 'ics#', 'ics4', 'ics8' => decodeIconResource($payload, $type),
            'MENU' => decodeMenuResource($payload, $id),
            'PICT' => decodePictResource($payload),
            'SIZE' => decodeSizeResource($payload),
            'STR#' => decodeStringsResource($payload),
            'TEXT' => decodeTextResource($payload),
            'ZERO' => $id === 0 ? decodeZeroRunsResource($payload) : null,
            'cicn' => decodeColourIconResource($payload),
            'clut' => decodePaletteResource($payload),
            'snd ', 'snds' => decodeSoundResource($payload),
            'styl' => decodeTextStylesResource($payload),
            'vers' => decodeVersionResource($payload),
            default => null,
        };
        if ($decoded !== null) {
            $complete = $decoded['consumed_bytes'] + $decoded['trailing_bytes'] === strlen($payload);

            return [$decoded, $complete ? 'DECODED' : 'PARTIAL'];
        }
    } catch (RuntimeException $error) {
        return [decodeOpaqueResource($payload, $type) + ['decode_error' => $error->getMessage()], 'UNKNOWN'];
    }
    $decoded = decodeOpaqueResource($payload, $type);
    if ($type === 'cfrg' && $id === 0) {
        try {
            $decoded['fragments'] = fragmentSummary($payload);

            return [$decoded, 'DECODED'];
        } catch (RuntimeException) {
            // Preserve the generic summary for a truncated fragment table.
        }
    }

    return [$decoded, 'UNKNOWN'];
}
