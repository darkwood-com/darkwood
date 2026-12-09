<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use Hellcats\Decomp\Capstone68k;
use RuntimeException;

use function Hellcats\MacResources\bytesAt;
use function Hellcats\MacResources\find;
use function Hellcats\MacResources\parseResourceFork;
use function Hellcats\MacResources\u32;

require_once dirname(__DIR__).'/mac_resources/resource_fork.php';
require_once dirname(__DIR__).'/decomp/capstone.php';

const OVERLAY_HEADER_SIZE = 0x20;

function leyteApplication(string $root): array
{
    return find("$root/sources/mac-os-9/LeyteGulf.dsk", 'Leyte Gulf:Leyte Gulf');
}

function codeResources(string $fork): array
{
    $code = [];
    foreach (parseResourceFork($fork) as $entry) {
        if ($entry['type'] === 'CODE') {
            $code[$entry['id']] = $entry['payload'];
        }
    }

    return $code;
}

function a5Operands(array $instruction): array
{
    preg_match_all('/(-?)\$([0-9a-f]+)\(a5\)/', $instruction['operands'], $matches, PREG_SET_ORDER);

    return array_map(static fn (array $match): int => ($match[1] === '-' ? -1 : 1) * (int) hexdec($match[2]), $matches);
}

/** Relocations are the starts of relocated longs, measured from the beginning of the text. */
function overlayEvidence(string $bytes): array
{
    $text = u32($bytes, 4);
    $data = u32($bytes, 8);
    $bss = u32($bytes, 12);
    $relocationBytes = u32($bytes, 24);
    if ($relocationBytes % 8 !== 0) {
        throw new RuntimeException('Invalid overlay relocation table length');
    }
    $start = OVERLAY_HEADER_SIZE + $text + $data;
    $relocations = [];
    for ($offset = $start; $offset < $start + $relocationBytes; $offset += 8) {
        $address = u32($bytes, $offset);
        $flags = u32($bytes, $offset + 4);
        if (($flags & 0x80) === 0) {
            $relocations[$address] = true;
        }
    }

    return ['code' => bytesAt($bytes, OVERLAY_HEADER_SIZE, $text),
        'image' => bytesAt($bytes, OVERLAY_HEADER_SIZE, $text + $data), 'relocations' => $relocations,
        'sizes' => compact('text', 'data', 'bss')];
}

function nextFunctionOffsets(array $starts, int $lastEnd): array
{
    sort($starts, SORT_NUMERIC);
    $result = [];
    foreach ($starts as $index => $start) {
        $result[$start] ??= $starts[$index + 1] ?? $lastEnd;
    }

    return $result;
}

/** Find the natural routine end after all outstanding forward branches. */
function overlayRoutineBody(Capstone68k $disassembler, string $image, int $textSize, int $entry, ?int &$naturalEnd = null): array
{
    $naturalEnd = null;
    $instructions = [];
    $farthestTarget = $entry;
    $length = min($textSize - $entry, 0x4000);
    foreach ($disassembler->disassemble(substr($image, $entry, $length), $entry) as $instruction) {
        $instructions[] = $instruction;
        $mnemonic = $instruction['mnemonic'];
        if (preg_match('/^(?:db|b(?!set|clr|tst|chg|sr|f|kpt))/', $mnemonic)
            && preg_match('/\$([0-9a-f]+)$/', $instruction['operands'], $target)) {
            $farthestTarget = max($farthestTarget, hexdec($target[1]));
        }
        if (preg_match('/^(?:rt[sedr]$|jmp|bra)/', $mnemonic)
            && $instruction['address'] + $instruction['size'] > $farthestTarget) {
            $naturalEnd = $instruction['address'] + $instruction['size'];
            break;
        }
    }

    return $instructions;
}
