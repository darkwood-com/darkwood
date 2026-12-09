#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hellcats\Decomp\Capstone68k;

use const Hellcats\Leyte\OVERLAY_HEADER_SIZE;

use function Hellcats\Leyte\codeResources;
use function Hellcats\Leyte\firstMaskedMatch;
use function Hellcats\Leyte\functionStarts;
use function Hellcats\Leyte\leyteApplication;
use function Hellcats\Leyte\maskedInstructionPattern;
use function Hellcats\Leyte\maskRelocations;
use function Hellcats\Leyte\overlayEvidence;
use function Hellcats\Leyte\relocationBytes;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\writeFile;

require dirname(__DIR__).'/leyte/evidence.php';
require dirname(__DIR__).'/leyte/function_match.php';
require dirname(__DIR__).'/leyte/leyte-runtime-map.php';

function instructionIndex(Capstone68k $disassembler, string $code): array
{
    $stream = '';
    $addresses = [];
    foreach ($disassembler->disassemble($code, 0) as $instruction) {
        $addresses[strlen($stream)] = $instruction['address'];
        $stream .= $instruction['mnemonic'].' ';
    }

    return [$stream, $addresses];
}

/** Old and new exclude the overlay header. The document records file offsets. */
function matchFunctions(
    Capstone68k $disassembler, array $functions, string $segment, string $old, string $new,
    array $oldRelocations = [], array $newRelocations = [], int $header = 0,
): array {
    $masked = maskRelocations($new, $newRelocations);
    [$stream, $addresses] = instructionIndex($disassembler, $new);
    $rows = [];
    foreach ($functions as $index => [$address, $name]) {
        $end = $functions[$index + 1][0] ?? (strlen($old) + $header);
        $start = $address - $header;
        $code = substr($old, $start, $end - $address);
        $match = 'not_found';
        $target = null;
        if (strlen($code) >= 6) {
            $exact = strpos($new, $code);
            if ($exact !== false) {
                $match = 'identical';
                $target = $exact;
            } else {
                $relocated = firstMaskedMatch(maskedInstructionPattern($code, $start, $oldRelocations), $masked);
                if ($relocated !== null) {
                    $match = 'moved';
                    $target = $relocated;
                } else {
                    $mnemonics = array_column($disassembler->disassemble($code, 0), 'mnemonic');
                    $position = $mnemonics === [] ? false : strpos($stream, implode(' ', $mnemonics).' ');
                    if ($position !== false && isset($addresses[$position])) {
                        $match = 'same_instructions';
                        $target = $addresses[$position];
                    }
                }
            }
        }
        $rows[] = [
            'segment' => $segment, 'address' => sprintf('0x%x', $address), 'name' => $name, 'match' => $match,
            'leyte' => $target === null ? null : sprintf('0x%x', $target + $header),
        ];
    }

    return $rows;
}

function buildLeyteCorrespondence(string $root): array
{
    $leyte = leyteApplication($root);
    $resources = codeResources($leyte['rsrc']);
    $inventory = leyteDocument("$root/docs/DECOMPILATION_INVENTORY.json")['functions'];
    $disassembler = new Capstone68k(skipData: true);
    $rows = [];
    for ($id = 1; $id <= 9; ++$id) {
        $segment = sprintf('ID%02d', $id);
        $source = readFile("$root/sources/resedit-1-0-3/CODE/$segment.bin");
        array_push($rows, ...matchFunctions($disassembler, functionStarts($inventory, $segment), $segment, $source, $resources[$id]));
    }
    $originalOverlay = overlayEvidence(readFile("$root/sources/mac-os-9/Pacific Conflict"));
    $leyteOverlay = overlayEvidence($leyte['data']);
    array_push($rows, ...matchFunctions(
        $disassembler, functionStarts($inventory, 'Pacific Conflict'), 'Pacific Conflict -> Leyte overlay',
        $originalOverlay['code'], $leyteOverlay['code'],
        relocationBytes($originalOverlay['relocations']), relocationBytes($leyteOverlay['relocations']), OVERLAY_HEADER_SIZE,
    ));
    $counts = [];
    foreach ($rows as $row) {
        $group = str_starts_with($row['segment'], 'ID') ? 'host' : 'overlay';
        $match = $row['match'];
        $counts[$group][$match] = ($counts[$group][$match] ?? 0) + 1;
    }

    return [
        // Preserve the generator provenance of the checked-in evidence.
        'schema' => 'hellcats-leyte-correspondence-v1',
        'generated_by' => 'tools/mac_resources/leyte_correspondence.py',
        'leyte' => 'sources/mac-os-9/LeyteGulf.dsk Leyte Gulf:Leyte Gulf',
        'counts' => $counts, 'functions' => $rows,
    ];
}

if ($argc > 2 || ($argc === 2 && !in_array($argv[1], ['--check', '--help'], true))) {
    fwrite(STDERR, "Usage: php tools/mac_resources/leyte_correspondence.php [--check]\n");
    exit(2);
}
if (($argv[1] ?? null) === '--help') {
    echo "Usage: php tools/mac_resources/leyte_correspondence.php [--check]\n";
    exit(0);
}
try {
    $root = dirname(__DIR__, 2);
    $report = buildLeyteCorrespondence($root);
    $relative = 'sources/leyte-gulf-1-0/correspondence.json';
    if ($argc === 2) {
        exit(writeLeyteResult($root, $relative, $report, 'Leyte correspondence', true));
    }
    $path = "$root/$relative";
    $directory = dirname($path);
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException("Cannot create $directory");
    }
    $text = leyteJson($report);
    if (!is_file($path) || readFile($path) !== $text) {
        writeFile($path, $text);
    }
    echo json_encode($report['counts'], JSON_THROW_ON_ERROR)."\n";
} catch (RuntimeException|JsonException|OutOfBoundsException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
