#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace Hellcats\Decomp;

use InvalidArgumentException;
use Throwable;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u16;
use function Hellcats\MacResources\u32;

require_once dirname(__DIR__).'/mac_resources/hfs.php';

const OVERLAY_DELTA = 0x20;

function signed(int $value, int $bits): int
{
    $sign = 1 << ($bits - 1);

    return ($value & $sign) === 0 ? $value : $value - (1 << $bits);
}

function hexadecimal(int $value): string
{
    return $value < 0 ? '-'.dechex(-$value) : dechex($value);
}

/** Look for PC-relative calls and effective addresses in the original bytes. */
function branches(string $bytes, int $target): array
{
    $references = [];
    $limit = strlen($bytes) - 5;
    for ($offset = 0; $offset < $limit; $offset += 2) {
        $word = u16($bytes, $offset);
        if (($word >> 8) === 0x61) {
            $low = $word & 0xFF;
            [$displacement, $kind] = match ($low) {
                0 => [signed(u16($bytes, $offset + 2), 16), 'BSR.W'],
                0xff => [signed(u32($bytes, $offset + 2), 32), 'BSR.L'],
                default => [signed($low, 8), 'BSR.S'],
            };
        } elseif ($word === 0x4EBA || $word === 0x487A || ($word & 0xF1FF) === 0x41FA) {
            $displacement = signed(u16($bytes, $offset + 2), 16);
            $kind = match ($word) {
                0x4EBA => 'JSR d16(PC)',
                0x487A => 'PEA d16(PC)',
                default => sprintf('LEA d16(PC),A%d', ($word >> 9) & 7),
            };
        } else {
            continue;
        }
        if ($offset + 2 + $displacement === $target) {
            $references[] = sprintf('%s at 0x%x', $kind, $offset);
        }
    }

    return $references;
}

function a5Uses(string $bytes, int $slot): array
{
    $references = [];
    $limit = strlen($bytes) - 3;
    for ($offset = 0; $offset < $limit; $offset += 2) {
        $word = u16($bytes, $offset);
        if (($word === 0x4EAD || $word === 0x486D || ($word & 0xF1FF) === 0x41ED)
            && signed(u16($bytes, $offset + 2), 16) === $slot) {
            $kind = match ($word) {
                0x4EAD => 'JSR',
                0x486D => 'PEA',
                default => sprintf('LEA ...,A%d', ($word >> 9) & 7),
            };
            $references[] = sprintf('%s $%s(A5) at 0x%x', $kind, hexadecimal($slot), $offset);
        }
    }

    return $references;
}

function segmentXrefs(string $root, string $segment, int $target): array
{
    if (!preg_match('/^ID0[1-9]$/D', $segment)) {
        throw new InvalidArgumentException("Invalid CODE segment $segment");
    }
    $code = $root.'/sources/resedit-1-0-3/CODE';
    $references = array_map(static fn (string $item): string => "$segment: $item", branches(readFile("$code/$segment.bin"), $target));
    $table = json_decode(readFile($root.'/godot/original/mac/data/jump_table.json'), true, flags: JSON_THROW_ON_ERROR);
    $segments = null;
    foreach ($table['entries'] as $entry) {
        if ((int) $entry['segment'] !== (int) substr($segment, 2) || (int) $entry['target'] !== $target) {
            continue;
        }
        $slot = (int) $entry['a5_offset'];
        $references[] = 'jump-table slot $'.hexadecimal($slot);
        if ($segments === null) {
            $segments = [];
            foreach (glob($code.'/ID0*.bin') as $path) {
                $segments[pathinfo($path, PATHINFO_FILENAME)] = readFile($path);
            }
        }
        foreach ($segments as $name => $bytes) {
            foreach (a5Uses($bytes, $slot) as $reference) {
                $references[] = "$name: $reference";
            }
        }
    }

    return $references;
}

/** Runtime offsets of longs relocated by the original overlay loader. */
function relocatedCells(string $bytes): array
{
    $code = u32($bytes, 4);
    $data = u32($bytes, 8);
    $first = intdiv(u32($bytes, 24), 8);
    $total = $first + intdiv(u32($bytes, 28), 8);
    $offset = OVERLAY_DELTA + $code + $data;
    $cells = [];
    for ($index = 0; $index < $total; $index++, $offset += 8) {
        $target = u32($bytes, $offset);
        $flags = u32($bytes, $offset + 4);
        if (($flags & 0x80) === 0) {
            $cells[$target + ($index >= $first ? $code : 0)] = true;
        }
    }

    return $cells;
}

function overlayXrefs(string $root, int $target, bool $unrelocated = false): array
{
    $bytes = readFile($root.'/godot/original/mac/data/scenery/Pacific Conflict');
    $references = array_map(static fn (string $item): string => "overlay: $item", branches($bytes, $target));
    $runtime = $target - OVERLAY_DELTA;
    $cells = relocatedCells($bytes);
    $limit = strlen($bytes) - 3;
    for ($offset = 0; $offset < $limit; $offset += 2) {
        if (u32($bytes, $offset) !== $runtime) {
            continue;
        }
        if (isset($cells[$offset - OVERLAY_DELTA])) {
            $prior = $offset >= 2 ? bin2hex(substr($bytes, $offset - 2, 2)) : '';
            $references[] = sprintf('overlay: long 0x%x at file 0x%x (after %s)', $runtime, $offset, $prior);
        } elseif ($unrelocated) {
            $references[] = sprintf('overlay: unrelocated value 0x%x at file 0x%x (not a pointer)', $runtime, $offset);
        }
    }

    return $references;
}

function parseOffset(string $argument): int
{
    $negative = str_starts_with($argument, '-');
    $digits = str_starts_with($argument, '-') || str_starts_with($argument, '+') ? substr($argument, 1) : $argument;
    $offset = match (true) {
        preg_match('/^0x[0-9a-f]+$/iD', $digits) === 1 => hexdec(substr($digits, 2)),
        preg_match('/^0o[0-7]+$/iD', $digits) === 1 => octdec(substr($digits, 2)),
        preg_match('/^0b[01]+$/iD', $digits) === 1 => bindec(substr($digits, 2)),
        preg_match('/^(?:0+|[1-9]\d*)$/D', $digits) === 1 => filter_var(ltrim($digits, '0') ?: '0', FILTER_VALIDATE_INT),
        default => false,
    };
    if (!is_int($offset)) {
        throw new InvalidArgumentException("Invalid file offset: $argument");
    }

    return $negative ? -$offset : $offset;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $root = dirname(__DIR__, 2);
        $arguments = array_slice($argv, 1);
        $unrelocated = in_array('--unrelocated', $arguments, true);
        $json = in_array('--json', $arguments, true);
        $arguments = array_values(array_diff($arguments, ['--unrelocated', '--json']));
        if ($arguments === ['--relocations-stdin']) {
            echo json_encode(array_keys(relocatedCells(stream_get_contents(STDIN))), JSON_THROW_ON_ERROR)."\n";
            exit(0);
        }
        if (count($arguments) !== 2) {
            echo "Usage: php tools/decomp/xrefs.php SEGMENT OFFSET [--unrelocated] [--json]\n";
            exit($arguments === ['--help'] ? 0 : 2);
        }
        [$segment, $offset] = $arguments;
        $target = parseOffset($offset);
        $references = match ($segment) {
            '--branches-stdin' => branches(stream_get_contents(STDIN), $target),
            'Pacific Conflict' => overlayXrefs($root, $target, $unrelocated),
            default => segmentXrefs($root, $segment, $target),
        };
        echo ($json ? json_encode($references, JSON_THROW_ON_ERROR)
            : ($references === [] ? 'no reference in the bytes' : implode("\n", $references)))."\n";
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(2);
    }
}
