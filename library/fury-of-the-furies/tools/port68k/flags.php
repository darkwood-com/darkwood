<?php

declare(strict_types=1);

namespace Fury\Port68k;

require_once __DIR__.'/program.php';

const FLAG_X = 1 << 4;
const FLAG_N = 1 << 3;
const FLAG_Z = 1 << 2;
const FLAG_V = 1 << 1;
const FLAG_C = 1;
const FLAG_NZVC = FLAG_N | FLAG_Z | FLAG_V | FLAG_C;
const FLAG_ALL = FLAG_X | FLAG_NZVC;
const CONDITION_FLAGS = [
    't' => 0, 'f' => 0, 'hi' => FLAG_C | FLAG_Z, 'ls' => FLAG_C | FLAG_Z, 'cc' => FLAG_C, 'cs' => FLAG_C,
    'ne' => FLAG_Z, 'eq' => FLAG_Z, 'vc' => FLAG_V, 'vs' => FLAG_V, 'pl' => FLAG_N, 'mi' => FLAG_N,
    'ge' => FLAG_N | FLAG_V, 'lt' => FLAG_N | FLAG_V, 'gt' => FLAG_N | FLAG_V | FLAG_Z, 'le' => FLAG_N | FLAG_V | FLAG_Z,
];

function flagNames(int $mask): string
{
    $names = '';
    foreach (['C' => FLAG_C, 'N' => FLAG_N, 'V' => FLAG_V, 'X' => FLAG_X, 'Z' => FLAG_Z] as $name => $flag) {
        if (($mask & $flag) !== 0) {
            $names .= $name;
        }
    }

    return $names;
}

/** @return array{int, int} Masks of flags that the instruction reads and writes. */
function flagEffect(Instruction $instruction, ?callable $callReads): array
{
    $operation = $instruction->op;
    $extra = $instruction->extra;

    return match ($operation) {
        'bcc', 'dbcc', 'scc' => [CONDITION_FLAGS[$instruction->cond], 0],
        'jmp' => match (true) {
            isset($extra['switch']) || isset($extra['unreached']) => [0, 0],
            !empty($extra['glue_return']) => [FLAG_ALL, 0],
            default => [$callReads === null ? 0 : $callReads($instruction), FLAG_ALL],
        },
        'jsr', 'bsr' => [$callReads === null ? 0 : $callReads($instruction), FLAG_ALL],
        'rts' => [FLAG_ALL, 0],
        'trap_a', 'movea', 'adda', 'suba', 'lea', 'pea', 'link', 'unlk', 'bra', 'nop', 'movem', 'exg' => [0, 0],
        'addq', 'subq' => [0, $instruction->dst->mode === 'an' ? 0 : FLAG_ALL],
        'add', 'sub', 'addi', 'subi', 'neg', 'asl', 'asr', 'lsl', 'lsr' => [0, FLAG_ALL],
        'addx', 'subx' => [FLAG_X | FLAG_Z, FLAG_ALL],
        'roxl', 'roxr' => [FLAG_X, FLAG_ALL],
        'rol', 'ror' => [0, FLAG_NZVC],
        'btst', 'bset', 'bclr', 'bchg' => [0, FLAG_Z],
        'cmp2', 'chk2' => [0, FLAG_Z | FLAG_C],
        default => [0, FLAG_NZVC],
    };
}

/** @return array{array<int, int>, array<int, int>} Masks before and after each instruction. */
function flagLiveness(array $body, ?callable $callReads = null): array
{
    $in = array_fill_keys(array_column($body, 'addr'), 0);
    $out = $in;
    $retained = [];
    $successors = [];
    $effects = [];
    foreach ($body as $instruction) {
        $address = $instruction->addr;
        $targets = $instruction->extra['switch'] ?? [];
        if (!in_array($instruction->op, ['bra', 'rts', 'jmp'], true)) {
            $targets[] = $instruction->next();
        }
        if (in_array($instruction->op, ['bra', 'bcc', 'dbcc'], true)) {
            $targets[] = $instruction->target;
        }
        $successors[$address] = array_values(array_filter($targets, static fn (int $target): bool => isset($in[$target])));
        $retained[$address] = isset($instruction->extra['resume']) || isset($instruction->extra['keep_flags']) ? FLAG_ALL : 0;
        $effects[$address] = flagEffect($instruction, $callReads);
    }
    $reverse = array_reverse(array_keys($in));
    do {
        $changed = false;
        foreach ($reverse as $address) {
            $live = $retained[$address];
            foreach ($successors[$address] as $target) {
                $live |= $in[$target];
            }
            [$read, $written] = $effects[$address];
            $new = ($live & ~$written) | $read;
            if ($new !== $in[$address]) {
                $in[$address] = $new;
                $changed = true;
            }
            $out[$address] = $live;
        }
    } while ($changed);

    return [$in, $out];
}

/** Runtime stubs read no flags. Calls without a known target may read all flags. */
function calleeFlags(Program $program, Instruction $call, array $reads): int
{
    $target = $program->callTarget($call);

    return $target === null ? FLAG_ALL : ($reads[$target] ?? (isset($program->stubs[$target]) ? 0 : FLAG_ALL));
}

/** @return array<int, int> Flags read by each routine before their first write. */
function entryFlags(Program $program, array $functions): array
{
    $reads = array_fill_keys(array_keys($functions), 0);
    $callReads = static function (Instruction $call) use ($program, &$reads): int {
        return calleeFlags($program, $call, $reads);
    };
    do {
        $changed = false;
        foreach ($functions as $entry => $body) {
            [$before] = flagLiveness($body, $callReads);
            if ($before[$entry] !== $reads[$entry]) {
                $reads[$entry] = $before[$entry];
                $changed = true;
            }
        }
    } while ($changed);

    return $reads;
}
