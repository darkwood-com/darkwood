<?php

declare(strict_types=1);

namespace Hellcats\Query;

use Hellcats\Decomp\Capstone68k;
use InvalidArgumentException;
use OutOfBoundsException;

use function Hellcats\MacResources\readFile;

require_once __DIR__.'/query_source.php';
require_once __DIR__.'/capstone.php';

const OVERLAY_CHECKSUM = 'ee6040c7c38586551f95bf62a96453eef41b8b27409bc89d7a6689dc2c8b5030';
const ABSOLUTE_OPERAND = '~^\$([0-9a-f]+)\.([wl])$~D';
const PC_OPERAND = '~^\$([0-9a-f]+)\(pc\)$~D';
const CONDITIONS = ['t', 'f', 'hi', 'ls', 'cc', 'cs', 'ne', 'eq', 'vc', 'vs', 'pl', 'mi', 'ge', 'lt', 'gt', 'le', 'hs', 'lo', 'ra'];
const TERMINATORS = ['rts', 'rte', 'rtd', 'rtr', 'jmp', 'bra'];
const READ_ONLY = ['tst', 'cmp', 'cmpi', 'cmpa', 'cmpm', 'cmp2', 'btst', 'chk', 'chk2', 'pea', 'lea', 'jsr', 'jmp'];
const WRITE_ONLY = ['move', 'movea', 'moveq', 'clr', 'lea'];

function protectedChecksums(string $root): array
{
    $result = [];
    foreach (sourceRows(readFile($root.'/docs/DECOMPILATION_PROTECTED_CHECKSUMS.sha256')) as $line) {
        if (preg_match('~^([0-9a-f]{64})\s+(.+)$~D', rtrim($line), $match)) {
            $result[$match[2]] = $match[1];
        }
    }

    return $result;
}

function segmentBinary(string $root, string $segment): array
{
    if ($segment === 'Pacific Conflict') {
        $path = 'sources/mac-os-9/Pacific Conflict';
        $expected = OVERLAY_CHECKSUM;
        $shift = 0x20;
        $checksumSource = 'docs/topics/DATA_LOCATIONS.md';
        $mapping = 'address = file offset; abs code operands are runtime = file - 0x20';
    } else {
        $name = $segment.'.bin';
        $path = CODE_DIR.'/'.$name;
        $shift = null;
        $checksumSource = 'docs/DECOMPILATION_PROTECTED_CHECKSUMS.sha256';
        $mapping = 'address = CODE payload offset (4-byte header included); A5 operands unresolved';
        $expected = protectedChecksums($root)[$name] ?? null;
        if ($expected === null) {
            throw new OutOfBoundsException("no protected checksum for $path");
        }
    }

    $blob = readFile($root.'/'.$path);
    $actual = hash('sha256', $blob);
    if ($actual !== $expected) {
        throw new InvalidArgumentException("protected binary checksum mismatch: $path $actual != $expected ($checksumSource)");
    }

    return ['path' => $path, 'blob' => $blob, 'sha256' => $actual, 'size' => strlen($blob),
        'checksum_source' => $checksumSource, 'runtime_shift' => $shift, 'mapping' => $mapping];
}

function decode(Capstone68k $engine, string $blob, int $start, int $end): array
{
    $result = [];
    // Include real bytes beyond the window to finish any current M68020 instruction.
    foreach ($engine->disassemble(substr($blob, $start, $end + 22 - $start), $start) as $insn) {
        $address = $insn['address'];
        if ($address >= $end) {
            break;
        }
        if ($address + $insn['size'] > strlen($blob)) {
            throw new InvalidArgumentException(sprintf('instruction at 0x%x runs past end of binary', $address));
        }
        $result[] = ['address' => $address, 'size' => $insn['size'],
            'bytes' => bin2hex(substr($blob, $address, $insn['size'])),
            'mnemonic' => $insn['mnemonic'], 'op_str' => $insn['operands']];
    }

    return $result;
}

function baseMnemonic(array $insn): string
{
    return explode('.', $insn['mnemonic'], 2)[0];
}

function operands(array $insn): array
{
    $parts = [];
    $current = '';
    $depth = 0;
    foreach (str_split($insn['op_str']) as $char) {
        if ($char === ',' && $depth === 0) {
            $parts[] = trim($current);
            $current = '';
            continue;
        }
        $depth += (int) ($char === '(') - (int) ($char === ')');
        $current .= $char;
    }
    if (trim($current) !== '') {
        $parts[] = trim($current);
    }

    return $parts;
}

function branchTarget(array $insn): ?int
{
    $base = baseMnemonic($insn);
    if ($base !== 'bsr'
        && !(str_starts_with($base, 'b') && in_array(substr($base, 1), CONDITIONS, true))
        && !(str_starts_with($base, 'db') && in_array(substr($base, 2), CONDITIONS, true))) {
        return null;
    }
    $parts = operands($insn);

    return preg_match('~^\$([0-9a-f]+)$~D', end($parts) ?: '', $match) ? hexdec($match[1]) : null;
}

function extensionNote(array $insn): ?string
{
    $raw = hex2bin($insn['bytes']);
    if (strlen($raw) < 4 || ord($raw[0]) !== 0x4c || !in_array(ord($raw[1]) & 0xc0, [0, 0x40], true)) {
        return null;
    }
    $word = unpack('n', $raw, 2)[1];
    $low = ($word >> 12) & 7;
    $high = $word & 7;
    $sign = ($word & 0x800) !== 0 ? 's' : 'u';
    $wide = ($word & 0x400) !== 0;
    if ((ord($raw[1]) & 0x40) !== 0) {
        return sprintf('ext $%04x %s %s q=d%d r=d%d', $word, $sign, $wide ? '64/32' : '32/32', $low, $high);
    }

    return sprintf('ext $%04x %s %s d%d', $word, $sign, $wide ? '32x32->64 hi=d'.$high : '32x32->32', $low);
}

function segmentEntries(Registry $registry, string $segment): array
{
    $entries = [];
    foreach ($registry->rows as $entry) {
        if ($entry['segment'] === $segment) {
            $entries[hexdec($entry['original_address'])] = $entry;
        }
    }
    ksort($entries, SORT_NUMERIC);

    return $entries;
}

function functionExtent(Capstone68k $engine, array $row, array $binary, array $entries): array
{
    $start = hexdec($row['original_address']);
    $bound = $binary['size'];
    foreach ($entries as $address => $entry) {
        if ($address > $start) {
            $bound = $address;
            break;
        }
    }
    $insns = decode($engine, $binary['blob'], $start, $bound);
    $notes = [];
    $furthest = $start;
    $end = null;
    foreach ($insns as $insn) {
        $address = $insn['address'];
        if ($insn['mnemonic'] === 'dc.w') {
            $end = $address;
            $method = 'stopped at undecodable word';
            $notes[] = sprintf('UNCERTAIN: undecodable word at 0x%x', $address);
            break;
        }
        $base = baseMnemonic($insn);
        $target = branchTarget($insn);
        if ($target !== null && $base !== 'bsr') {
            if ($start <= $target && $target < $bound) {
                $furthest = max($furthest, $target);
            } else {
                $notes[] = sprintf('UNCERTAIN: branch 0x%x leaves entry range -> 0x%x', $address, $target);
            }
        }
        if ($base === 'jmp' && str_contains($insn['op_str'], ',')) {
            $notes[] = sprintf('UNCERTAIN: computed jump 0x%x %s', $address, $insn['op_str']);
        }
        if (in_array($base, TERMINATORS, true) && $furthest <= $address) {
            $end = $address + $insn['size'];
            $method = sprintf('%s@0x%x, no branch beyond', $insn['mnemonic'], $address);
            break;
        }
    }
    if ($end === null) {
        $last = end($insns);
        $end = $last ? $last['address'] + $last['size'] : $start;
        $method = 'no terminator before next entry';
        $notes[] = sprintf('UNCERTAIN: no terminating instruction before 0x%x', $bound);
    }
    if ($end > $bound) {
        $notes[] = sprintf('UNCERTAIN: last instruction crosses next entry 0x%x', $bound);
    }
    if ($end < $bound) {
        $notes[] = sprintf('%d bytes 0x%x-0x%x precede next entry, outside this extent', $bound - $end, $end, $bound);
    }

    return ['start' => $start, 'end' => $end, 'next_entry' => $bound, 'method' => $method, 'notes' => $notes,
        'insns' => array_values(array_filter($insns, static fn (array $insn): bool => $insn['address'] < $end))];
}

function describeAddress(array $entries, int $address): string
{
    $row = $entries[$address] ?? null;

    return $row === null ? sprintf('0x%x (no inventory entry)', $address) : $row['original_function'].'/'.$row['semantic_name'];
}

function callSites(array $insns, array $entries, ?int $shift): array
{
    $targets = [];
    foreach ($insns as $insn) {
        $target = branchTarget($insn);
        if ($target !== null) {
            $targets[$target] = true;
        }
    }
    $registers = $setup = $pushes = $calls = [];
    foreach ($insns as $index => $insn) {
        $address = $insn['address'];
        $base = baseMnemonic($insn);
        $ops = operands($insn);
        $destination = end($ops) ?: '';
        if (isset($targets[$address])) {
            $pushes = [];
        }
        if (($base === 'lea' || !in_array($base, READ_ONLY, true)) && preg_match('~^[ad][0-7]$~D', $destination)) {
            unset($registers[$destination]);
            $setup[$destination] = sprintf('0x%x', $address);
        }
        if ($base === 'lea' && count($ops) === 2 && preg_match('~^a[0-6]$~D', $destination)) {
            if (preg_match(ABSOLUTE_OPERAND, $ops[0], $match)) {
                $registers[$destination] = ['runtime', hexdec($match[1]), $address];
            } elseif (preg_match(PC_OPERAND, $ops[0], $match)) {
                $registers[$destination] = ['file', hexdec($match[1]), $address];
            }
        }
        $instruction = $insn['mnemonic'].' '.$insn['op_str'];
        if ($base === 'pea' || ($destination === '-(a7)' && in_array($base, ['move', 'clr', 'movea'], true))) {
            $size = $base === 'pea' || str_ends_with($insn['mnemonic'], '.l') ? 4 : 2;
            $pushes[] = ['address' => $address, 'bytes' => $size, 'text' => $instruction];
            continue;
        }
        if (in_array($base, ['bsr', 'jsr'], true)) {
            $call = ['address' => $address, 'text' => $instruction] + callTarget($insn, $ops[0], $registers, $shift);
            if (isset($call['file_target'])) {
                $call['callee'] = describeAddress($entries, $call['file_target']);
            }
            $next = $insns[$index + 1] ?? null;
            $cleanup = null;
            if ($next !== null && in_array(baseMnemonic($next), ['addq', 'adda', 'lea'], true)) {
                $nextOps = operands($next);
                if (end($nextOps) === 'a7' && preg_match('~^#?\$([0-9a-f]+)~', $nextOps[0], $match)) {
                    $cleanup = hexdec($match[1]);
                }
            }
            $tracked = array_intersect_key($setup, array_flip(['d0', 'd1', 'a0', 'a1']));
            ksort($tracked);
            $calls[] = $call + ['pushes' => $pushes, 'cleanup' => $cleanup, 'regs' => (object) $tracked];
            $pushes = $setup = [];
        } elseif (in_array($base, TERMINATORS, true) || branchTarget($insn) !== null || $destination === 'a7') {
            $pushes = [];
        }
    }

    return $calls;
}

function callTarget(array $insn, string $operand, array $registers, ?int $shift): array
{
    $tracked = null;
    if (preg_match('~^\((a[0-6])\)$~D', $operand, $register)) {
        $tracked = $registers[$register[1]] ?? null;
    }
    if (baseMnemonic($insn) === 'bsr' || preg_match(PC_OPERAND, $operand, $match)) {
        $file = isset($match[1]) ? hexdec($match[1]) : branchTarget($insn);

        return ['file_target' => $file, 'ghidra_name' => sprintf('FUN_%08x', $file), 'via' => 'pc-relative'];
    }
    if ($tracked !== null && $tracked[0] === 'file') {
        return ['file_target' => $tracked[1], 'ghidra_name' => sprintf('FUN_%08x', $tracked[1]),
            'via' => sprintf('lea pc@0x%x', $tracked[2])];
    }
    if (preg_match(ABSOLUTE_OPERAND, $operand, $match)) {
        $runtime = hexdec($match[1]);
        $via = 'abs.l';
    } elseif ($tracked !== null) {
        $runtime = $tracked[1];
        $via = sprintf('lea@0x%x', $tracked[2]);
    } elseif (isset($register[1])) {
        return ['via' => 'register not traced'];
    } else {
        return ['via' => 'unresolved operand (A5 jump table or indirect)'];
    }

    return ['runtime' => $runtime, 'file_target' => $shift === null ? null : $runtime + $shift,
        'ghidra_name' => sprintf('FUN_%08x', $runtime), 'via' => $via];
}

function signedWord(int $word, int $bits): int
{
    $sign = 1 << ($bits - 1);

    return ($word ^ $sign) - $sign;
}

function binaryCallers(Capstone68k $engine, array $row, array $binary, array $entries): array
{
    $blob = $binary['blob'];
    $shift = $binary['runtime_shift'];
    $target = hexdec($row['original_address']);
    $hits = [];
    $rejected = 0;
    $decoded = [];
    $end = strlen($blob) - 6;
    $entryAddresses = array_keys($entries);
    $next = 0;
    $owner = null;
    for ($offset = 0; $offset < $end; $offset += 2) {
        $word = unpack('n', $blob, $offset)[1];
        $resolved = match (true) {
            $word === 0x6100 || $word === 0x4eba => $offset + 2 + signedWord(unpack('n', $blob, $offset + 2)[1], 16),
            $word === 0x61ff => $offset + 2 + signedWord(unpack('N', $blob, $offset + 2)[1], 32),
            ($word & 0xff00) === 0x6100 => $offset + 2 + signedWord($word & 0xff, 8),
            $shift !== null && (($word & 0xf1ff) === 0x41f9 || in_array($word, [0x4eb9, 0x4879, 0x4ef9], true)) => unpack('N', $blob, $offset + 2)[1] + $shift,
            default => null,
        };
        if ($resolved !== $target) {
            continue;
        }
        while (isset($entryAddresses[$next]) && $entryAddresses[$next] <= $offset) {
            $owner = $entryAddresses[$next++];
        }
        if ($owner === null) {
            $rejected++;
            continue;
        }
        $decoded[$owner] ??= array_column(functionExtent($engine, $entries[$owner], $binary, $entries)['insns'], null, 'address');
        $insn = $decoded[$owner][$offset] ?? null;
        if ($insn === null) {
            $rejected++;
            continue;
        }
        $hits[] = sprintf('0x%x %s: %s %s', $offset, describeAddress($entries, $owner), $insn['mnemonic'], $insn['op_str']);
    }

    return [$hits, $rejected];
}

function binaryGlobals(array $insns): array
{
    $seen = $locations = [];
    foreach ($insns as $insn) {
        $base = baseMnemonic($insn);
        if (in_array($base, ['lea', 'pea', 'jsr', 'jmp'], true)) {
            continue;
        }
        $ops = operands($insn);
        $read = in_array($base, READ_ONLY, true);
        $write = in_array($base, WRITE_ONLY, true) || (str_starts_with($base, 's') && in_array(substr($base, 1), CONDITIONS, true));
        $width = explode('.', $insn['mnemonic'], 2)[1] ?? '?';
        foreach ($ops as $index => $operand) {
            if (!preg_match(ABSOLUTE_OPERAND, $operand, $match)) {
                continue;
            }
            $access = $read || $index !== count($ops) - 1 ? 'R' : ($write ? 'W' : 'RW');
            $name = sprintf('DAT_%08x', hexdec($match[1]));
            $seen[$name][$access.'.'.$width] = true;
            $locations[$name][] = sprintf('0x%x', $insn['address']);
        }
    }
    ksort($seen);
    $result = [];
    foreach ($seen as $name => $accesses) {
        ksort($accesses);
        $result[] = $name.' '.implode(',', array_keys($accesses)).' @ '.implode(' ', $locations[$name]);
    }

    return $result;
}
