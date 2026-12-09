<?php

declare(strict_types=1);

namespace Fury\Port68k;

use InvalidArgumentException;
use RuntimeException;

use function Fury\Mac\readFile;

require_once __DIR__.'/decode.php';
require_once dirname(__DIR__).'/mac/hfs.php';

const SEG_BASE = 0x100000;
const SEG_STRIDE = 0x10000;
const A5 = 0x400000;

function parseAddress(string $address): int
{
    if (!preg_match('/^([+-]?\d+):([+-]?)(?:0x)?([\da-f]+)$/iD', $address, $parts)) {
        throw new InvalidArgumentException("Expected a segment and hexadecimal offset, got '$address'.");
    }

    return SEG_BASE + (int) $parts[1] * SEG_STRIDE + ($parts[2] === '-' ? -1 : 1) * (int) hexdec($parts[3]);
}

/** @return array{int, int} CODE segment and resource offset, including the header. */
function segmentOf(int $address): array
{
    $delta = $address - SEG_BASE;
    $offset = $delta & (SEG_STRIDE - 1);

    return [intdiv($delta - $offset, SEG_STRIDE), $offset];
}

function routineName(int $address): string
{
    return sprintf('f_%d_%x', ...segmentOf($address));
}

final class Program
{
    public readonly array $jumpTable;
    public readonly int $jumpTableA5;
    public array $stops = [];
    public array $idles = [];
    public array $natives = [];
    public bool $unwind = false;
    public array $resumes = [];
    public array $keepFlags = [];
    public array $unreached = [];
    public array $stubs = [];

    private readonly Decoder $decoder;
    private readonly array $functionEntries;
    private array $instructions = [];
    private array $flow = [];

    public function __construct(string $sourceRoot, string $edition)
    {
        $directory = "$sourceRoot/extracted/$edition/CODE";
        $memory = str_repeat("\0", 0x1000000);
        foreach (glob("$directory/*.bin") ?: [] as $path) {
            $name = pathinfo($path, PATHINFO_FILENAME);
            if (!preg_match('/^[+-]?\d+$/D', $name)) {
                throw new RuntimeException("Expected a numeric CODE segment, got '$name'.");
            }
            $segment = (int) $name;
            if ($segment <= 0) {
                continue;
            }
            $address = SEG_BASE + $segment * SEG_STRIDE;
            $resource = readFile($path);
            if ($address + strlen($resource) > strlen($memory)) {
                throw new RuntimeException("CODE segment $segment is outside the mapped address space.");
            }
            // Write into the repeated buffer in place to keep one 16 MiB image.
            for ($offset = 0, $limit = strlen($resource); $offset < $limit; ++$offset) {
                $memory[$address + $offset] = $resource[$offset];
            }
        }
        $this->decoder = new Decoder($memory);
        $code0 = new Decoder(readFile("$directory/0.bin"));
        $size = $code0->s32(8) & 0xffffffff;
        $this->jumpTableA5 = $code0->s32(12) & 0xffffffff;
        $jumpTable = [];
        for ($offset = 16; $offset < 16 + $size; $offset += 8) {
            $jumpTable[] = SEG_BASE + $code0->u16($offset + 4) * SEG_STRIDE + $code0->u16($offset) + 4;
        }
        $this->jumpTable = $jumpTable;
        $symbols = json_decode(readFile("$sourceRoot/CODE/$edition/functions.json"), true, flags: JSON_THROW_ON_ERROR);
        $entries = [];
        foreach ($symbols as $symbol) {
            $entries[] = SEG_BASE + $symbol['segment'] * SEG_STRIDE + (int) hexdec($symbol['entry']);
        }
        sort($entries, SORT_NUMERIC);
        $this->functionEntries = $entries;
    }

    public function functionOf(int $address): int
    {
        $left = 0;
        $right = count($this->functionEntries);
        while ($left < $right) {
            $mid = intdiv($left + $right, 2);
            if ($this->functionEntries[$mid] <= $address) {
                $left = $mid + 1;
            } else {
                $right = $mid;
            }
        }

        return $this->functionEntries[$left - 1] ?? -1;
    }

    public function instruction(int $address): Instruction
    {
        return $this->instructions[$address] ??= $this->decoder->decode($address);
    }

    public function jumpTableTarget(int $displacement): int
    {
        $offset = $displacement - $this->jumpTableA5 - 2;
        $slot = intdiv($offset, 8);
        if ($offset % 8 !== 0 || !isset($this->jumpTable[$slot])) {
            throw new UnsupportedInstruction("jsr $displacement(a5) is not a jump-table entry");
        }

        return $this->jumpTable[$slot];
    }

    public function callTarget(Instruction $instruction): ?int
    {
        if ($instruction->op === 'bsr') {
            return $instruction->target;
        }
        $operand = $instruction->src;

        return match ($operand->mode) {
            'absl', 'absw', 'pcdisp' => $operand->addr,
            'disp' => $operand->reg === 5 ? $this->jumpTableTarget($operand->disp) : null,
            default => null,
        };
    }

    /** Prefer the actual predecessors reached in the current flow over decoding backwards. */
    private function before(Instruction $instruction, int $count): array
    {
        $result = [];
        $address = $instruction->addr;
        $into = [];
        foreach ($this->flow as $candidate) {
            if (!in_array($candidate->op, ['bra', 'rts', 'jmp'], true)) {
                $into[$candidate->next()] = $candidate;
            }
        }
        while (count($result) < $count && isset($into[$address])) {
            $result[] = $into[$address];
            $address = $into[$address]->addr;
        }
        if ($result !== []) {
            return array_reverse($result);
        }

        for ($i = 0; $i < $count; ++$i) {
            for ($length = 2; $length <= 10; $length += 2) {
                try {
                    $candidate = $this->instruction($address - $length);
                } catch (UnsupportedInstruction) {
                    continue;
                }
                if ($candidate->length === $length) {
                    $result[] = $candidate;
                    $address -= $length;
                    continue 2;
                }
            }
            break;
        }

        return array_reverse($result);
    }

    private function indexedTargets(int $base, int $count, bool $pcIndexed): array
    {
        $targets = [];
        for ($index = 0; $index < $count; ++$index) {
            $entry = $base + 2 * $index;
            $targets[] = (($pcIndexed ? $entry : $base) + $this->decoder->s16($entry)) & 0xffffffff;
        }

        return $targets;
    }

    private function switchTargets(Instruction $instruction): ?array
    {
        $prev = $this->before($instruction, 5);
        $src = $instruction->src;
        if ($src->mode === 'ind' && count($prev) >= 4) {
            [$cmp, $bhi, $lea, $adda] = array_slice($prev, -4);
            $reg = $src->reg;
            if ($lea->op === 'lea' && $lea->dst->reg === $reg && in_array($lea->src->mode, ['absl', 'pcdisp'], true)
                && $adda->op === 'adda' && $adda->size === 2 && $adda->src->mode === 'index' && $adda->src->reg === $reg
                && $adda->src->disp === 0 && $adda->src->scale === 2 && $adda->dst->reg === $reg
                && $cmp->op === 'cmpi' && $cmp->dst->mode === 'dn' && $adda->src->xreg === 'd'.$cmp->dst->reg
                && $bhi->op === 'bcc' && $bhi->cond === 'hi') {
                return $this->indexedTargets($lea->src->addr, $cmp->src->imm + 1, false);
            }
        }
        if ($src->mode !== 'pcindex' || $prev === [] || $src->xlong || $src->scale !== 1) {
            return null;
        }
        $add = $prev[array_key_last($prev)];
        if ($add->op !== 'add' || $add->src->mode !== 'pcindex' || $add->src->addr !== $src->addr
            || $src->xreg !== 'd'.$add->dst->reg) {
            return null;
        }
        $andi = $prev[count($prev) - 3] ?? null;
        if ($andi?->op === 'andi') {
            $lsl = $prev[count($prev) - 2];
            if ($lsl->op === 'lsl' && $lsl->src->mode === 'imm' && $lsl->src->imm === 1
                && $andi->dst->mode === 'dn' && $andi->dst->reg === $lsl->dst->reg && $lsl->dst->reg === $add->dst->reg) {
                return $this->indexedTargets($src->addr, $andi->src->imm + 1, true);
            }

            return null;
        }
        if ($add->size !== 2) {
            return null;
        }
        // The layout of this table ends where its first case begins (inferred).
        $count = 1;
        do {
            $targets = $this->indexedTargets($src->addr, $count, true);
            $nextCount = intdiv(min($targets) - $src->addr, 2);
            if ($nextCount <= $count || $nextCount > 256) {
                break;
            }
            $count = $nextCount;
        } while (true);
        if (min($targets) < $src->addr + 2 * $count) {
            return null;
        }
        $instruction->extra['switch_inferred'] = true;

        return $targets;
    }

    private static function popsReturn(Instruction $item, int $register): bool
    {
        return $item->op === 'movea' && $item->size === 4 && $item->src->mode === 'postinc'
            && $item->src->reg === 7 && $item->dst->reg === $register;
    }

    /** Recognize the MPW glue that pops its return address and uses jmp (An). */
    private function glueReturn(int $entry, Instruction $instruction): bool
    {
        if ($instruction->src->mode !== 'ind') {
            return false;
        }
        $register = $instruction->src->reg;
        $first = $this->instruction($entry);
        if (self::popsReturn($first, $register)) {
            for ($address = $first->next(); $address < $instruction->addr; $address = $item->next()) {
                $item = $this->instruction($address);
                if ($item->op !== 'trap_a' && $item->dst?->mode === 'an' && $item->dst->reg === $register) {
                    return false;
                }
            }
            $instruction->extra['glue_return'] = true;

            return $address === $instruction->addr;
        }
        $run = [];
        for ($address = $entry; $address < $instruction->addr; $address = $item->next()) {
            $item = $this->instruction($address);
            if (in_array($item->op, ['bra', 'bcc', 'dbcc', 'rts', 'jmp'], true)) {
                break;
            }
            $run[] = $item;
        }
        if ($address !== $instruction->addr) {
            $run = $this->before($instruction, 4);
            if ($run === [] || $run[array_key_last($run)]->next() !== $instruction->addr) {
                return false;
            }
        }
        foreach (array_reverse($run) as $item) {
            if (self::popsReturn($item, $register)) {
                $instruction->extra['glue_return'] = true;

                return true;
            }
            $adjustsStack = in_array($item->op, ['addq', 'lea'], true) && $item->dst?->mode === 'an' && $item->dst->reg === 7;
            $storesResult = $item->op === 'move' && in_array($item->dst?->mode, ['ind', 'disp'], true)
                && $item->dst->reg === 7 && in_array($item->src->mode, ['imm', 'dn'], true);
            if (!$adjustsStack && !$storesResult) {
                return false;
            }
        }

        return false;
    }

    private function resumesCaller(int $entry, Instruction $branch, ?Instruction $previous): bool
    {
        return $branch->op === 'bra' && $previous?->next() === $branch->addr && $previous->op === 'addq'
            && $previous->size === 4 && $previous->src->mode === 'imm' && $previous->src->imm === 4
            && $previous->dst->mode === 'an' && $previous->dst->reg === 7
            && $this->functionOf($branch->target) !== $this->functionOf($branch->addr)
            && $this->functionOf($branch->target) !== $this->functionOf($entry);
    }

    /** @return array{list<Instruction>, array<int, true>} Reachable instructions and static callees. */
    public function routine(int $entry): array
    {
        $pending = [$entry];
        $calls = [];
        try {
            while ($pending !== []) {
                $address = array_pop($pending);
                $previous = null;
                while (!isset($this->flow[$address]) && !isset($this->stops[$address])) {
                    $instruction = $this->flow[$address] = $this->instruction($address);
                    if ($this->resumesCaller($entry, $instruction, $previous)) {
                        $instruction->extra['resume'] = $instruction->target;
                        $this->resumes[$entry][$instruction->target] = true;
                        break;
                    }
                    $previous = $instruction;
                    if (in_array($instruction->op, ['bsr', 'jsr', 'jmp'], true)) {
                        $target = $this->callTarget($instruction);
                        if ($target !== null) {
                            $calls[$target] = true;
                        } elseif ($instruction->op === 'jmp') {
                            if (isset($this->unreached[$address])) {
                                $instruction->extra['unreached'] = $this->unreached[$address];
                            } elseif (!$this->glueReturn($entry, $instruction)) {
                                $targets = $this->switchTargets($instruction);
                                if ($targets === null) {
                                    throw new UnsupportedInstruction("$instruction: jmp through a register, not a known jump table");
                                }
                                $instruction->extra['switch'] = $targets;
                                array_push($pending, ...$targets);
                            }
                        }
                    }
                    if (in_array($instruction->op, ['bcc', 'dbcc', 'bra'], true)) {
                        $pending[] = $instruction->target;
                    }
                    if (in_array($instruction->op, ['jmp', 'bra', 'rts'], true)) {
                        break;
                    }
                    $address = $instruction->next();
                }
            }
            ksort($this->flow, SORT_NUMERIC);

            return [array_values($this->flow), $calls];
        } finally {
            $this->flow = [];
        }
    }

    /** @return array<int, list<Instruction>> Transitive closure of static calls through non-stub bodies. */
    public function closure(array $roots): array
    {
        $result = [];
        $parents = [];
        while ($roots !== []) {
            $entry = array_pop($roots);
            if (isset($result[$entry]) || isset($this->stubs[$entry])) {
                continue;
            }
            try {
                [$result[$entry], $calls] = $this->routine($entry);
            } catch (UnsupportedInstruction $error) {
                $chain = [];
                for ($caller = $entry; isset($parents[$caller]);) {
                    $caller = $parents[$caller];
                    $chain[] = routineName($caller);
                }
                throw new UnsupportedInstruction($error->getMessage().' -- in '.routineName($entry)
                    .", called from ".implode(' <- ', $chain), previous: $error);
            }
            foreach (array_diff_key($calls, $result) as $target => $_) {
                $parents[$target] ??= $entry;
                $roots[] = $target;
            }
        }

        return $result;
    }
}
