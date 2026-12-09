#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hellcats\Decomp\Capstone68k;

use const Hellcats\Leyte\A5_AND_PC_RELATIVE_WORDS;
use const Hellcats\Leyte\OVERLAY_HEADER_SIZE;
use const Hellcats\Leyte\PC_RELATIVE_WORDS;

use function Hellcats\Leyte\codeResources;
use function Hellcats\Leyte\firstMaskedMatch;
use function Hellcats\Leyte\functionStarts;
use function Hellcats\Leyte\leyteApplication;
use function Hellcats\Leyte\maskedInstructionPattern;
use function Hellcats\Leyte\maskRelocations;
use function Hellcats\Leyte\mnemonicStream;
use function Hellcats\Leyte\overlayEvidence;
use function Hellcats\Leyte\relocationBytes;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u32;

require dirname(__DIR__).'/leyte/evidence.php';
require dirname(__DIR__).'/leyte/function_match.php';

function compareSegment(array $functions, string $old, string $new, int $header, array $oldRelocations = [], array $newRelocations = []): array
{
    $relative = $header === 0 ? A5_AND_PC_RELATIVE_WORDS : PC_RELATIVE_WORDS;
    $masked = maskRelocations($new, $newRelocations);
    $maskLabel = $header === 0 ? 'masked' : 'relocation-masked';
    $counts = ['exact' => 0, $maskLabel => 0, 'missing' => 0];
    $missing = [];
    foreach ($functions as $index => [$address, $name]) {
        $end = $functions[$index + 1][0] ?? (strlen($old) + $header);
        $code = substr($old, $address - $header, $end - $address);
        if (strlen($code) < 6) {
            continue;
        }
        if (strpos($new, $code) !== false) {
            ++$counts['exact'];
        } elseif (firstMaskedMatch(maskedInstructionPattern($code, $address - $header, $oldRelocations, $relative), $masked) !== null) {
            ++$counts[$maskLabel];
        } else {
            ++$counts['missing'];
            $missing[] = [$name, $code];
        }
    }

    return [$counts, $missing];
}

function countMatchingMnemonics(Capstone68k $disassembler, string $new, array $missing): int
{
    $stream = mnemonicStream($disassembler, $new);
    $count = 0;
    foreach ($missing as [, $code]) {
        if (str_contains($stream, mnemonicStream($disassembler, $code))) {
            ++$count;
        }
    }

    return $count;
}

function reportCounts(array $counts): string
{
    $fields = [];
    foreach ($counts as $key => $count) {
        $fields[] = "'$key': $count";
    }

    return '{'.implode(', ', $fields).'}';
}

/** The loose scan is an estimate. The correspondence generator applies its own match rules. */
function printLeyteComparison(string $root): void
{
    $base = "$root/sources/resedit-1-0-3/CODE";
    $leyte = leyteApplication($root);
    $segments = codeResources($leyte['rsrc']);
    $inventory = json_decode(readFile("$root/docs/DECOMPILATION_INVENTORY.json"), true, flags: JSON_THROW_ON_ERROR)['functions'];

    $totals = ['exact' => 0, 'masked' => 0, 'missing' => 0];
    $hostMissing = [];
    for ($id = 1; $id <= 9; ++$id) {
        $segment = sprintf('ID%02d', $id);
        $original = readFile("$base/$segment.bin");
        [$counts, $missing] = compareSegment(functionStarts($inventory, $segment), $original, $segments[$id], 0);
        foreach ($counts as $key => $amount) {
            $totals[$key] += $amount;
        }
        $hostMissing[$id] = $missing;
        $shortList = array_slice(array_column($missing, 0), 0, 6);
        $names = $shortList === [] ? '[]' : "['".implode("', '", $shortList)."']";
        printf("%s %d -> %d %s %s\n", $segment, strlen($original), strlen($segments[$id]), reportCounts($counts), $names);
    }
    printf("total %s\n", reportCounts($totals));
    printf("data fork %d %s code size 0x%x\n", strlen($leyte['data']), bin2hex(substr($leyte['data'], 0, 8)), u32($leyte['data'], 4));

    $old = overlayEvidence(readFile("$root/sources/mac-os-9/Pacific Conflict"));
    $new = overlayEvidence($leyte['data']);
    $functions = functionStarts($inventory, 'Pacific Conflict');
    $oldRelocations = relocationBytes($old['relocations']);
    $newRelocations = relocationBytes($new['relocations']);
    [$overlayCounts, $overlayMissing] = compareSegment(
        $functions, $old['code'], $new['code'], OVERLAY_HEADER_SIZE,
        $oldRelocations, $newRelocations,
    );
    printf("overlay %d -> %d %s of %d relocations %d -> %d\n",
        strlen($old['code']), strlen($new['code']), reportCounts($overlayCounts), count($functions),
        intdiv(count($oldRelocations), 4), intdiv(count($newRelocations), 4));

    try {
        $disassembler = new Capstone68k(skipData: true);
    } catch (RuntimeException) {
        return;
    }
    $same = countMatchingMnemonics($disassembler, $new['code'], $overlayMissing);
    printf("overlay not found: %d with the same instruction sequence, %d without\n", $same, count($overlayMissing) - $same);
    $same = 0;
    foreach ($hostMissing as $id => $missing) {
        $same += countMatchingMnemonics($disassembler, $segments[$id], $missing);
    }
    printf("host not found: %d with the same instruction sequence, %d without\n", $same, $totals['missing'] - $same);
}

if ($argc !== 1) {
    $help = $argc === 2 && $argv[1] === '--help';
    fwrite($help ? STDOUT : STDERR, "Usage: php tools/mac_resources/leyte_match.php\n");
    exit($help ? 0 : 2);
}
try {
    printLeyteComparison(dirname(__DIR__, 2));
} catch (RuntimeException|JsonException|OutOfBoundsException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
