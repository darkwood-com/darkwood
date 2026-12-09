#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hellcats\Decomp\Capstone68k;

use const Hellcats\Leyte\OVERLAY_HEADER_SIZE;
use const Hellcats\Leyte\PC_RELATIVE_WORDS;

use function Hellcats\Leyte\firstMaskedMatch;
use function Hellcats\Leyte\functionStarts;
use function Hellcats\Leyte\maskedInstructionPattern;
use function Hellcats\Leyte\maskRelocations;
use function Hellcats\Leyte\nextFunctionOffsets;
use function Hellcats\Leyte\overlayEvidence;
use function Hellcats\Leyte\relocationBytes;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u16;

require __DIR__.'/evidence.php';
require __DIR__.'/function_match.php';
require __DIR__.'/leyte-runtime-map.php';

function layoutOperands(string $mnemonic, string $operands): string
{
    $base = explode('.', $mnemonic, 2)[0];
    if (preg_match('/^(?:b|db|j)/', $mnemonic) && !in_array($base, ['bset', 'bclr', 'btst', 'bchg'], true)
        && !str_starts_with($mnemonic, 'bf')) {
        $operands = preg_replace('/\$[0-9a-f]+/', 'T', $operands);
    }
    $operands = preg_replace(['/-?\$[0-9a-f]+\(pc/', '/\$[0-9a-f]+\.l/'], ['(pc', 'ABS'], $operands);
    $operands = preg_replace_callback('/(?<![\w)$-])\((a[0-7]|sp)\)(?!\+)/',
        static fn (array $match): string => '$0('.$match[1].')', $operands);

    return preg_replace('/-?\$[0-9a-f]+(?=\((?:a[0-7]|sp)[,)])/', 'D', $operands);
}

function hasInstructionRelocation(array $instruction, array $relocations): bool
{
    for ($address = $instruction['address']; $address < $instruction['address'] + $instruction['size']; ++$address) {
        if (isset($relocations[$address])) {
            return true;
        }
    }

    return false;
}

/** A null result means the instructions could not be paired. */
function layoutDifferences(array $original, array $leyte, array $originalRelocations, array $leyteRelocations): ?array
{
    if (count($original) !== count($leyte)) {
        return null;
    }
    $differences = [];
    foreach ($original as $index => $instruction) {
        $other = $leyte[$index];
        $left = layoutOperands($instruction['mnemonic'], $instruction['operands']);
        $right = layoutOperands($other['mnemonic'], $other['operands']);
        if ($left !== $right && hasInstructionRelocation($instruction, $originalRelocations)
            && hasInstructionRelocation($other, $leyteRelocations)) {
            $left = preg_replace('/#\$[0-9a-f]+/', '#R', $left);
            $right = preg_replace('/#\$[0-9a-f]+/', '#R', $right);
        }
        if ($instruction['mnemonic'] !== $other['mnemonic'] || $left !== $right) {
            $differences[] = sprintf('%s %s | %s', $instruction['mnemonic'], $instruction['operands'], $other['operands']);
        }
    }

    return $differences;
}

function relativeCallTarget(string $bytes, int $instruction): int
{
    $displacement = u16($bytes, $instruction + 2);

    return $instruction + 2 + ($displacement >= 0x8000 ? $displacement - 0x10000 : $displacement);
}

function overlayCallPairs(Capstone68k $disassembler, array $named, string $original, string $leyte, array $names, array $sizes): array
{
    $pairs = [];
    foreach ($named as $row) {
        $old = (int) hexdec($row['hellcats_1_0_3']);
        $new = (int) hexdec($row['leyte']);
        $code = substr($original, $old, $sizes[$row['ghidra']]);
        foreach ($disassembler->disassemble($code, $old) as $instruction) {
            $address = $instruction['address'];
            $word = u16($original, $address);
            if ($instruction['size'] !== 4 || $word === 0x4EFA || !in_array($word, PC_RELATIVE_WORDS, true)) {
                continue;
            }
            $offset = $address - $old;
            if (u16($leyte, $new + $offset) !== $word) {
                throw new RuntimeException(sprintf('%s +0x%x: corresponding call opcode changed', $row['name'], $offset));
            }
            $oldTarget = relativeCallTarget($original, $address);
            $newTarget = relativeCallTarget($leyte, $new + $offset);
            if (isset($names[$oldTarget])) {
                $pairs[$oldTarget][$newTarget][$row['name']] = true;
            }
        }
    }

    return $pairs;
}

function initialOverlayNames(array $index, array $correspondence): array
{
    $byOffset = [];
    foreach ($correspondence as $row) {
        if (str_starts_with($row['segment'], 'Pacific Conflict') && $row['leyte'] !== null) {
            $byOffset[hexdec($row['leyte'])][] = [
                'name' => $row['name'], 'hellcats_1_0_3' => $row['address'], 'evidence' => $row['match'],
            ];
        }
    }
    $state = [];
    foreach ($index as $function) {
        $address = hexdec($function['entry']);
        $row = ['leyte' => $function['entry'], 'ghidra' => $function['name']];
        $claims = $byOffset[$address] ?? [];
        if (count($claims) > 1) {
            $state[$address] = $row + ['kind' => 'ambiguous', 'claims' => $claims];
        } elseif ($claims !== []) {
            $state[$address] = $row + overlayNameFromClaim($claims[0]);
        } else {
            $state[$address] = $row + ['kind' => 'own'];
        }
    }

    return $state;
}

function overlayNameFromClaim(array $claim): array
{
    $named = in_array($claim['evidence'], ['identical', 'moved'], true);

    return ['kind' => $named ? 'named' : 'candidate', ($named ? 'name' : 'candidate') => $claim['name'],
        'hellcats_1_0_3' => $claim['hellcats_1_0_3'], 'evidence' => $claim['evidence']];
}

function dropOverlayClaim(array &$state, string $name): void
{
    foreach ($state as &$row) {
        if ($row['kind'] !== 'ambiguous') {
            continue;
        }
        $row['claims'] = array_values(array_filter($row['claims'], static fn (array $claim): bool => $claim['name'] !== $name));
        if (count($row['claims']) === 1) {
            $claim = $row['claims'][0];
            unset($row['claims']);
            $row = array_replace($row, overlayNameFromClaim($claim));
        }
    }
    unset($row);
}

function matchOverlayCodeAt(string $code, int $oldStart, int $newStart, string $leyte, string $leyteMasked, array $originalRelocatedBytes): ?string
{
    if ($newStart < 0 || $newStart > strlen($leyteMasked)) {
        return null;
    }
    if (substr($leyte, $newStart, strlen($code)) === $code) {
        return 'identical';
    }
    $pattern = maskedInstructionPattern($code, $oldStart, $originalRelocatedBytes);

    return firstMaskedMatch($pattern, $leyteMasked, $newStart) === $newStart ? 'moved' : null;
}

function placeOverlayCallName(
    array &$state, Capstone68k $disassembler, string $originalFile, string $leyteFile,
    array $names, array $sizes, array $lengths, array $originalRelocatedBytes, string $leyteMasked,
): bool {
    $named = array_filter($state, static fn (array $row): bool => $row['kind'] === 'named' && !str_starts_with($row['evidence'], 'layout'));
    $placed = [];
    foreach ($state as $row) {
        if (in_array($row['kind'], ['named', 'called'], true)) {
            $placed[$row['name']] = true;
        }
    }
    $targets = overlayCallPairs($disassembler, $named, $originalFile, $leyteFile, $names, $sizes);
    ksort($targets, SORT_NUMERIC);
    foreach ($targets as $original => $choices) {
        $name = $names[$original];
        if (isset($placed[$name]) || count($choices) !== 1) {
            continue;
        }
        $leyte = array_key_first($choices);
        $row = $state[$leyte] ?? null;
        if ($row === null || in_array($row['kind'], ['named', 'called'], true)) {
            continue;
        }
        $callers = array_keys($choices[$leyte]);
        sort($callers, SORT_STRING);
        $via = 'call site in '.implode(', ', $callers);
        $code = substr($originalFile, $original, $lengths[$original]);
        $match = matchOverlayCodeAt($code, $original - OVERLAY_HEADER_SIZE, $leyte - OVERLAY_HEADER_SIZE,
            substr($leyteFile, OVERLAY_HEADER_SIZE, strlen($leyteMasked)), $leyteMasked, $originalRelocatedBytes);
        unset($row['claims'], $row['candidate'], $row['evidence'], $row['hellcats_1_0_3']);
        $state[$leyte] = array_replace($row, [
            'kind' => $match === null ? 'called' : 'named', 'name' => $name, 'hellcats_1_0_3' => sprintf('0x%x', $original),
            'evidence' => $match === null ? $via : "$match; $via",
        ]);
        dropOverlayClaim($state, $name);

        return true;
    }

    return false;
}

function buildOverlayNames(string $root): array
{
    $base = "$root/sources/leyte-gulf-1-0";
    $index = leyteDocument("$base/CODE/Leyte Gulf overlay.functions.json");
    $correspondence = leyteDocument("$base/correspondence.json")['functions'];
    $inventory = leyteDocument("$root/docs/DECOMPILATION_INVENTORY.json")['functions'];
    $names = [];
    foreach (functionStarts($inventory, 'Pacific Conflict') as [$address, $name]) {
        $names[$address] = $name;
    }
    $originalFile = readFile("$root/sources/mac-os-9/Pacific Conflict");
    $leyteFile = readFile("$base/Leyte Gulf overlay");
    $original = overlayEvidence($originalFile);
    $leyte = overlayEvidence($leyteFile);
    $originalRelocatedBytes = relocationBytes($original['relocations']);
    $leyteMasked = maskRelocations($leyte['code'], relocationBytes($leyte['relocations']));
    $ends = nextFunctionOffsets(array_keys($names), strlen($original['code']) + OVERLAY_HEADER_SIZE);
    $lengths = [];
    foreach ($ends as $address => $end) {
        $lengths[$address] = $end - $address;
    }
    $sizes = array_column($index, 'size', 'name');
    $state = initialOverlayNames($index, $correspondence);
    $disassembler = new Capstone68k(skipData: true);

    // Recompute call evidence after each placement so newly named functions can contribute.
    while (placeOverlayCallName($state, $disassembler, $originalFile, $leyteFile, $names, $sizes, $lengths, $originalRelocatedBytes, $leyteMasked)) {
    }

    $originalRelocations = array_fill_keys(array_map(static fn (int $o): int => $o + OVERLAY_HEADER_SIZE, array_keys($original['relocations'])), true);
    $leyteRelocations = array_fill_keys(array_map(static fn (int $o): int => $o + OVERLAY_HEADER_SIZE, array_keys($leyte['relocations'])), true);
    ksort($state, SORT_NUMERIC);
    $groups = ['named' => [], 'called' => [], 'candidate' => [], 'ambiguous' => [], 'own' => []];
    foreach ($state as $address => $row) {
        if ($row['kind'] === 'candidate') {
            $source = (int) hexdec($row['hellcats_1_0_3']);
            $originalInstructions = $disassembler->disassemble(substr($originalFile, $source, $lengths[$source]), $source);
            $leyteInstructions = $disassembler->disassemble(substr($leyteFile, $address, $sizes[$row['ghidra']]), $address);
            $differences = layoutDifferences($originalInstructions, $leyteInstructions, $originalRelocations, $leyteRelocations);
            if ($differences === null) {
                $row['differences'] = ['instruction count differs'];
            } elseif ($differences !== []) {
                $row['differences'] = array_slice($differences, 0, 3);
            } else {
                $row['kind'] = 'named';
                $row['name'] = $row['candidate'];
                unset($row['candidate']);
                $row['evidence'] = 'layout: same instructions, structure offsets / addresses moved';
            }
        }
        $kind = $row['kind'];
        unset($row['kind']);
        $groups[$kind][] = $row;
    }

    return [
        // Preserve the generator provenance of the checked-in evidence.
        'schema' => 2, 'generated_by' => 'tools/leyte/names_from_correspondence.py',
        'counts' => [
            'functions' => count($index), 'named' => count($groups['named']), 'called' => count($groups['called']),
            'candidates' => count($groups['candidate']), 'ambiguous' => count($groups['ambiguous']), 'leyte_own' => count($groups['own']),
        ],
        'named' => $groups['named'], 'called' => $groups['called'], 'candidates' => $groups['candidate'],
        'ambiguous' => $groups['ambiguous'], 'leyte_own' => $groups['own'],
    ];
}

if ($argc > 2 || ($argc === 2 && !in_array($argv[1], ['--check', '--help'], true))) {
    fwrite(STDERR, "Usage: php tools/leyte/names_from_correspondence.php [--check]\n");
    exit(2);
}
if (($argv[1] ?? null) === '--help') {
    echo "Usage: php tools/leyte/names_from_correspondence.php [--check]\n";
    exit(0);
}
try {
    $root = dirname(__DIR__, 2);
    $names = buildOverlayNames($root);
    $result = writeLeyteResult($root, 'sources/leyte-gulf-1-0/CODE/Leyte Gulf overlay.names.json', $names, 'Leyte names', $argc === 2);
    if ($argc === 1 && $result === 0) {
        echo json_encode($names['counts'], JSON_THROW_ON_ERROR)."\n";
    }
    exit($result);
} catch (RuntimeException|JsonException|OutOfBoundsException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
