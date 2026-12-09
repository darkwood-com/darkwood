<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

/** Matching blocks in the same order as SequenceMatcher with autojunk disabled. */
function instructionMatchingBlocks(array $left, array $right): array
{
    $positions = [];
    foreach ($right as $index => $key) {
        $positions[$key][] = $index;
    }
    $blocks = [];
    $pending = [[0, count($left), 0, count($right)]];
    while ($pending !== []) {
        [$leftStart, $leftEnd, $rightStart, $rightEnd] = array_pop($pending);
        [$bestLeft, $bestRight, $length] = [$leftStart, $rightStart, 0];
        $previous = [];
        for ($i = $leftStart; $i < $leftEnd; ++$i) {
            $current = [];
            foreach ($positions[$left[$i]] ?? [] as $j) {
                if ($j < $rightStart) {
                    continue;
                }
                if ($j >= $rightEnd) {
                    break;
                }
                $current[$j] = ($previous[$j - 1] ?? 0) + 1;
                // Keep the first match when lengths tie.
                if ($current[$j] > $length) {
                    $length = $current[$j];
                    $bestLeft = $i - $length + 1;
                    $bestRight = $j - $length + 1;
                }
            }
            $previous = $current;
        }
        if ($length === 0) {
            continue;
        }
        $blocks[] = [$bestLeft, $bestRight, $length];
        if ($leftStart < $bestLeft && $rightStart < $bestRight) {
            $pending[] = [$leftStart, $bestLeft, $rightStart, $bestRight];
        }
        if ($bestLeft + $length < $leftEnd && $bestRight + $length < $rightEnd) {
            $pending[] = [$bestLeft + $length, $leftEnd, $bestRight + $length, $rightEnd];
        }
    }
    sort($blocks);
    $merged = [];
    foreach ($blocks as [$leftStart, $rightStart, $length]) {
        $last = array_key_last($merged);
        if ($last !== null && $merged[$last][0] + $merged[$last][2] === $leftStart
            && $merged[$last][1] + $merged[$last][2] === $rightStart) {
            $merged[$last][2] += $length;
        } else {
            $merged[] = [$leftStart, $rightStart, $length];
        }
    }
    $merged[] = [count($left), count($right), 0];

    return $merged;
}

/** Report equal, inserted, deleted and replaced ranges between the matching blocks. */
function instructionOpcodes(array $left, array $right): iterable
{
    $i = $j = 0;
    foreach (instructionMatchingBlocks($left, $right) as [$leftStart, $rightStart, $length]) {
        if ($i < $leftStart || $j < $rightStart) {
            $tag = match (true) {
                $i === $leftStart => 'insert',
                $j === $rightStart => 'delete',
                default => 'replace',
            };
            yield [$tag, $i, $leftStart, $j, $rightStart];
        }
        $i = $leftStart + $length;
        $j = $rightStart + $length;
        if ($length > 0) {
            yield ['equal', $leftStart, $i, $rightStart, $j];
        }
    }
}
