#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hellcats\Decomp\Capstone68k;

use const Hellcats\Leyte\OVERLAY_HEADER_SIZE;

use function Hellcats\Leyte\leyteApplication;
use function Hellcats\Leyte\nextFunctionOffsets;
use function Hellcats\Leyte\overlayEvidence;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u32;

require __DIR__.'/evidence.php';
require __DIR__.'/leyte-runtime-map.php';

function canPairPcRelative(string $mnemonic): bool
{
    return !preg_match('/^(?:b|db)/', $mnemonic) || preg_match('/^(?:bset|bclr|btst|bchg)/', $mnemonic) === 1;
}

function relocationPositions(array $instruction, array $relocations): array
{
    $positions = [];
    for ($index = 0; $index < $instruction['size']; ++$index) {
        if (isset($relocations[$instruction['address'] + $index])) {
            $positions[] = $index;
        }
    }

    return $positions;
}

function overlayFunctionClaims(array $rows): array
{
    $claims = [];
    foreach ($rows as $row) {
        if ($row['leyte'] !== null && $row['leyte'] !== '') {
            $claims[$row['leyte']][] = $row['name'];
        }
    }
    $collisions = [];
    foreach ($claims as $names) {
        if (count($names) > 1) {
            $collisions += array_fill_keys($names, true);
        }
    }

    return $collisions;
}

function buildOverlayMap(string $root): array
{
    $original = overlayEvidence(readFile("$root/sources/mac-os-9/Pacific Conflict"));
    $leyte = overlayEvidence(leyteApplication($root)['data']);
    $inventory = leyteDocument("$root/docs/DECOMPILATION_INVENTORY.json")['functions'];
    $starts = [];
    foreach ($inventory as $entry) {
        if ($entry['segment'] === 'Pacific Conflict') {
            $starts[] = hexdec($entry['original_address']) - OVERLAY_HEADER_SIZE;
        }
    }
    $ends = nextFunctionOffsets(array_unique($starts), $original['sizes']['text']);
    $correspondence = leyteDocument("$root/sources/leyte-gulf-1-0/correspondence.json")['functions'];
    $candidates = array_filter($correspondence, static fn (array $row): bool => str_starts_with($row['segment'], 'Pacific'));
    $collisions = overlayFunctionClaims($candidates);
    $disassembler = new Capstone68k(skipData: true);
    $pairs = [];
    $aligned = $identicalOrMoved = 0;

    foreach ($candidates as $row) {
        $name = $row['name'];
        if (isset($collisions[$name]) || !in_array($row['match'], ['identical', 'moved', 'same_instructions'], true)) {
            continue;
        }
        $old = (int) hexdec($row['address']) - OVERLAY_HEADER_SIZE;
        $new = (int) hexdec($row['leyte']) - OVERLAY_HEADER_SIZE;
        $end = $ends[$old] ?? $original['sizes']['text'];
        if ($row['match'] !== 'same_instructions') {
            ++$identicalOrMoved;
            for ($offset = $old; $offset < $end; ++$offset) {
                $counterpart = $new + ($offset - $old);
                if (isset($original['relocations'][$offset], $leyte['relocations'][$counterpart])) {
                    $pairs[u32($original['code'], $offset)][u32($leyte['code'], $counterpart)][$name] = true;
                }
            }
        }

        $length = $end - $old;
        $oldInstructions = $disassembler->disassemble(substr($original['code'], $old, $length), $old);
        $newInstructions = array_slice($disassembler->disassemble(substr($leyte['code'], $new, $length + 0x400), $new), 0, count($oldInstructions));
        if (array_column($oldInstructions, 'mnemonic') !== array_column($newInstructions, 'mnemonic')) {
            continue;
        }
        ++$aligned;
        foreach ($oldInstructions as $index => $instruction) {
            $other = $newInstructions[$index];
            if (canPairPcRelative($instruction['mnemonic'])) {
                preg_match_all('/\$([0-9a-f]+)\(pc/', $instruction['operands'], $pcOld);
                preg_match_all('/\$([0-9a-f]+)\(pc/', $other['operands'], $pcNew);
                if (count($pcOld[1]) === count($pcNew[1])) {
                    foreach ($pcOld[1] as $position => $target) {
                        $pairs[hexdec($target)][hexdec($pcNew[1][$position])][$name] = true;
                    }
                }
            }
            $positions = relocationPositions($instruction, $original['relocations']);
            if ($positions !== relocationPositions($other, $leyte['relocations'])) {
                continue;
            }
            foreach ($positions as $position) {
                $from = u32($original['code'], $instruction['address'] + $position);
                $to = u32($leyte['code'], $other['address'] + $position);
                $pairs[$from][$to][$name] = true;
            }
        }
    }

    $mapped = $conflicts = [];
    $counts = ['text' => 0, 'data' => 0, 'bss' => 0];
    ksort($pairs, SORT_NUMERIC);
    foreach ($pairs as $old => $targets) {
        $entry = ['hellcats_1_0_3' => sprintf('0x%x', $old)];
        $evidence = [];
        ksort($targets, SORT_NUMERIC);
        foreach ($targets as $target => $names) {
            $members = array_keys($names);
            sort($members, SORT_STRING);
            $evidence[sprintf('0x%x', $target)] = $members;
        }
        if (count($evidence) === 1) {
            $target = array_key_first($evidence);
            $kind = match (true) {
                $old < $original['sizes']['text'] => 'text',
                $old < $original['sizes']['text'] + $original['sizes']['data'] => 'data',
                default => 'bss',
            };
            ++$counts[$kind];
            $mapped[] = $entry + ['leyte' => $target, 'kind' => $kind, 'evidence' => $evidence[$target]];
        } else {
            $conflicts[] = $entry + ['leyte' => $evidence];
        }
    }

    return [
        // Preserve the generator provenance embedded in the reference map.
        'schema' => 1, 'generated_by' => 'tools/leyte/overlay_map.py',
        'images' => ['hellcats_1_0_3' => $original['sizes'], 'leyte' => $leyte['sizes']],
        'counts' => [
            'pairs_from_functions' => $identicalOrMoved, 'functions_aligned_by_instruction' => $aligned,
            'collided_rows_left_out' => count($collisions), 'mapped' => count($mapped), 'conflicts' => count($conflicts),
            'by_kind' => $counts,
        ],
        'mapped' => $mapped, 'conflicts' => $conflicts,
    ];
}

if ($argc > 2 || ($argc === 2 && !in_array($argv[1], ['--check', '--help'], true))) {
    fwrite(STDERR, "Usage: php tools/leyte/overlay_map.php [--check]\n");
    exit(2);
}
if (($argv[1] ?? null) === '--help') {
    echo "Usage: php tools/leyte/overlay_map.php [--check]\n";
    exit(0);
}
try {
    $root = dirname(__DIR__, 2);
    exit(writeLeyteResult($root, 'sources/leyte-gulf-1-0/overlay_map.json', buildOverlayMap($root), 'Leyte overlay map', $argc === 2));
} catch (RuntimeException|JsonException|OutOfBoundsException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
