#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hellcats\Decomp\Capstone68k;

use function Hellcats\Leyte\a5Operands;
use function Hellcats\Leyte\codeResources;
use function Hellcats\Leyte\leyteApplication;
use function Hellcats\Leyte\nextFunctionOffsets;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u32;

require __DIR__.'/evidence.php';
require __DIR__.'/leyte-runtime-map.php';

function buildA5Map(string $root): array
{
    $leyte = codeResources(leyteApplication($root)['rsrc']);
    $inventory = leyteDocument("$root/docs/DECOMPILATION_INVENTORY.json")['functions'];
    $correspondence = leyteDocument("$root/sources/leyte-gulf-1-0/correspondence.json")['functions'];
    $disassembler = new Capstone68k(skipData: true);
    $pairs = $used = $counts = [];
    for ($id = 1; $id <= 9; ++$id) {
        $segment = sprintf('ID%02d', $id);
        $code = readFile("$root/sources/resedit-1-0-3/CODE/$segment.bin");
        $starts = [];
        foreach ($inventory as $entry) {
            if ($entry['segment'] === $segment) {
                $starts[] = hexdec($entry['original_address']);
            }
        }
        $ends = nextFunctionOffsets($starts, strlen($code));
        foreach ($disassembler->disassemble($code, 0) as $instruction) {
            foreach (a5Operands($instruction) as $offset) {
                $used[$offset] = true;
            }
        }
        $rows = array_filter($correspondence, static fn (array $row): bool =>
            $row['segment'] === $segment && in_array($row['match'], ['identical', 'moved'], true));
        $claims = array_count_values(array_column($rows, 'leyte'));
        foreach ($rows as $row) {
            if ($claims[$row['leyte']] > 1) {
                $key = 'left out (ambiguous Leyte copy)';
                $counts[$key] = ($counts[$key] ?? 0) + 1;
                continue;
            }
            $h = (int) hexdec($row['address']);
            $l = (int) hexdec($row['leyte']);
            $length = $ends[$h] - $h;
            $hellcatsInstructions = $disassembler->disassemble(substr($code, $h, $length), $h);
            $leyteInstructions = $disassembler->disassemble(substr($leyte[$id], $l, $length), $l);
            $key = $row['match'];
            $counts[$key] = ($counts[$key] ?? 0) + 1;
            foreach ($hellcatsInstructions as $index => $instruction) {
                $other = $leyteInstructions[$index] ?? null;
                if ($other === null || $instruction['mnemonic'] !== $other['mnemonic']) {
                    break;
                }
                $old = a5Operands($instruction);
                $new = a5Operands($other);
                for ($operand = 0, $limit = min(count($old), count($new)); $operand < $limit; ++$operand) {
                    $pairs[$old[$operand]][$new[$operand]][$segment.':'.$row['name']] = true;
                }
            }
        }
    }

    $mapped = $conflicts = [];
    ksort($pairs, SORT_NUMERIC);
    foreach ($pairs as $old => $targets) {
        $result = ['hellcats_1_0_3' => $old, 'kind' => $old < 0 ? 'global' : 'jump_table'];
        ksort($targets, SORT_NUMERIC);
        foreach ($targets as &$evidence) {
            $evidence = array_keys($evidence);
            sort($evidence, SORT_STRING);
        }
        unset($evidence);
        if (count($targets) === 1) {
            $target = array_key_first($targets);
            $mapped[] = $result + ['leyte' => $target, 'status' => $target === $old ? 'same' : 'relocated', 'evidence' => $targets[$target]];
        } else {
            $conflicts[] = $result + ['leyte' => array_keys($targets), 'evidence' => (object) $targets];
        }
    }
    $unresolved = array_keys(array_diff_key($used, $pairs));
    sort($unresolved, SORT_NUMERIC);
    ksort($counts, SORT_STRING);
    $byKind = array_count_values(array_column($mapped, 'kind'));

    return [
        // Preserve the generator provenance embedded in the reference map.
        'schema' => 1, 'generated_by' => 'tools/leyte/a5_map.py',
        'a5_world' => ['hellcats_1_0_3' => u32(readFile("$root/sources/resedit-1-0-3/CODE/ID00.bin"), 4),
            'leyte' => u32($leyte[0], 4)],
        'counts' => ['functions' => (object) $counts, 'mapped' => count($mapped), 'mapped_globals' => $byKind['global'] ?? 0,
            'mapped_jump_table' => $byKind['jump_table'] ?? 0, 'conflicts' => count($conflicts),
            'unresolved_used_by_1_0_3_host' => count($unresolved)],
        'mapped' => $mapped, 'conflicts' => $conflicts, 'unresolved' => $unresolved,
    ];
}

if ($argc > 2 || ($argc === 2 && !in_array($argv[1], ['--check', '--help'], true))) {
    fwrite(STDERR, "Usage: php tools/leyte/a5_map.php [--check]\n");
    exit(2);
}
if (($argv[1] ?? null) === '--help') {
    echo "Usage: php tools/leyte/a5_map.php [--check]\n";
    exit(0);
}
try {
    $root = dirname(__DIR__, 2);
    exit(writeLeyteResult($root, 'sources/leyte-gulf-1-0/a5_map.json', buildA5Map($root), 'Leyte A5 map', $argc === 2));
} catch (RuntimeException|JsonException|OutOfBoundsException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
