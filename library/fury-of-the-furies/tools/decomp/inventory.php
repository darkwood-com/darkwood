#!/usr/bin/env php
<?php

declare(strict_types=1);

use function Fury\Mac\readCodeJumpTable;
use function Fury\Mac\readResourceFile;
use function Fury\Mac\readResourceJson;
use function Fury\Mac\writeResourceReport;

require_once dirname(__DIR__).'/mac/resource_report.php';
require_once dirname(__DIR__).'/mac/code_jump_table.php';

const RESOURCE_TRAPS = [
    '_GetResource', '_Get1Resource', '_GetNamedResource', '_Get1NamedResource', '_GetIndResource',
    '_Get1IndResource', '_LoadResource', '_ReleaseResource', '_DetachResource', '_OpenResFile',
    '_OpenRFPerm', '_HOpenResFile', '_UseResFile', '_CloseResFile', '_CountResources',
    '_Count1Resources', '_GetResInfo', '_SizeRsrc', '_GetResourceSizeOnDisk', '_HighLevelFSDispatch',
];

function functionIdentity(int $segment, int $address): string
{
    return sprintf('%d:0x%x', $segment, $address);
}

function compareFunctionIdentity(string $a, string $b): int
{
    [$aSegment, $aAddress] = explode(':', $a, 2);
    [$bSegment, $bAddress] = explode(':', $b, 2);

    return [(int) $aSegment, hexdec($aAddress)] <=> [(int) $bSegment, hexdec($bAddress)];
}

/** CODE 0 entries that contain MOVE.W #segment and _LoadSeg. */
function inventoryJumpTable(string $code): array
{
    [$base, $entries] = readCodeJumpTable($code);
    $table = [];
    foreach ($entries as $index => $entry) {
        if ($entry['move'] === 0x3F3C && $entry['trap'] === 0xA9F0) {
            $table[$index] = functionIdentity($entry['segment'], $entry['offset'] + 4);
        }
    }

    return [$base, $table];
}

function inventorySegmentNumber(string $path): int
{
    if (!preg_match('/^CODE_(\d+)\.functions\.json$/D', basename($path), $match)) {
        throw new RuntimeException("Invalid segment index path: $path");
    }

    return (int) $match[1];
}

/** @return array<int, string> Decompiled bodies by entry address. */
function inventoryBodies(string $text): array
{
    $text = str_replace(["\r\n", "\r"], "\n", $text);
    preg_match_all('~^// \S+ @ 0x([0-9a-f]+)$~m', $text, $headers, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    $bodies = [];
    foreach ($headers as $index => [[$header, $offset], [$address]]) {
        $start = $offset + strlen($header);
        $next = $headers[$index + 1][0][1] ?? strlen($text);
        $bodies[hexdec($address)] = substr($text, $start, $next - $start);
    }

    return $bodies;
}

/** Join the original Ghidra export with cross-segment and reverse call edges. */
function inventoryFunctions(string $code, int $tableBase, array $table): array
{
    $indices = glob("$code/CODE_*.functions.json");
    usort($indices, static fn (string $a, string $b): int => inventorySegmentNumber($a) <=> inventorySegmentNumber($b));
    $functions = $names = $references = [];
    foreach ($indices as $path) {
        $segment = inventorySegmentNumber($path);
        $bodies = inventoryBodies(readResourceFile("$code/CODE_$segment.c"));
        foreach (readResourceJson($path) as $function) {
            $address = hexdec($function['entry']);
            $key = functionIdentity($segment, $address);
            $functions[$key] = [
                'segment' => $segment, 'entry' => sprintf('0x%x', $address), 'name' => $function['name'],
                'size' => $function['size'], 'decompiled' => $function['decompiled'], 'traps' => $function['traps'],
                'local_calls' => $function['calls'],
            ];
            $names[$segment][$function['name']] = $key;
            preg_match_all('~\(\*\*\(code \*\*\)\(unaff_A5 \+ (0x[0-9a-f]+|\d+)\)\)~',
                $bodies[$address] ?? '', $matches);
            $references[$key] = $matches[1];
        }
    }

    $entryIndices = array_flip($table);
    $unresolved = $callers = [];
    foreach ($functions as $key => &$function) {
        $targets = [];
        foreach ($references[$key] as $operand) {
            $displacement = str_starts_with($operand, '0x') ? hexdec($operand) : (int) $operand;
            $slotOffset = $displacement - $tableBase - 2;
            $target = $slotOffset >= 0 && $slotOffset % 8 === 0 ? ($table[intdiv($slotOffset, 8)] ?? null) : null;
            if ($target !== null && isset($functions[$target])) {
                $targets[$target] = true;
            } else {
                $unresolved[$displacement] = ($unresolved[$displacement] ?? 0) + 1;
            }
        }
        $jumpCalls = array_keys($targets);
        usort($jumpCalls, compareFunctionIdentity(...));
        $function['jt_calls'] = $jumpCalls;

        $local = [];
        foreach ($function['local_calls'] as $name) {
            if (isset($names[$function['segment']][$name])) {
                $local[$names[$function['segment']][$name]] = true;
            }
        }
        $function['local_calls'] = array_keys($local);
        sort($function['local_calls'], SORT_STRING);
        $function['jump_table_index'] = $entryIndices[$key] ?? null;
        foreach ([...$function['jt_calls'], ...$function['local_calls']] as $target) {
            $callers[$target][$key] = true;
        }
    }
    unset($function);
    foreach ($functions as $key => &$function) {
        $callersOfFunction = array_keys($callers[$key] ?? []);
        usort($callersOfFunction, compareFunctionIdentity(...));
        $function['callers'] = $callersOfFunction;
    }
    unset($function);

    return [$functions, $unresolved];
}

function inventoryReport(
    string $edition,
    array $functions,
    int $tableBase,
    array $jumpTable,
    array $unresolved,
    array $segments,
    array $resources,
): array {
    $trapUsers = $bySegment = $names = [];
    $decompiled = $edges = $roots = 0;
    foreach ($functions as $identity => $function) {
        foreach ($function['traps'] as $trap) {
            $trapUsers[$trap][$identity] = true;
        }
        $bySegment[$function['segment']][] = $function;
        $decompiled += (int) $function['decompiled'];
        $edges += count($function['jt_calls']);
        $roots += (int) ($function['callers'] === [] && $function['jump_table_index'] === null);
    }
    foreach ($resources as $resource) {
        if ($resource['type'] === 'CODE') {
            $names[$resource['id']] = $resource['name'];
        }
    }
    $functionsCount = count($functions);
    $trapCount = count($trapUsers);
    $unresolvedCount = array_sum($unresolved);
    $lines = [
        '# CODE of `'.$edition.'`', '',
        'Generated by `tools/decomp/inventory.php '.$edition.'` from the Ghidra exports (do not edit). '
            .'Names and counts only; meanings UNKNOWN until reconstructed.', '',
        sprintf('%d functions, %d decompiled; jump table: %d entries at A5+0x%x; %d jump-table call edges resolved, '
            .'%d A5-relative indirect calls not in the table (%d distinct offsets: procedure pointers kept in globals, INFERRED).',
            $functionsCount, $decompiled, count($jumpTable), $tableBase, $edges, $unresolvedCount, count($unresolved)), '',
        '| Segment | Name | Bytes | Functions | Decompiled | Jump-table entries | Distinct traps |',
        '|---:|---|---:|---:|---:|---:|---:|',
    ];
    ksort($bySegment, SORT_NUMERIC);
    foreach ($bySegment as $number => $rows) {
        $traps = [];
        $entries = 0;
        foreach ($rows as $function) {
            $entries += (int) ($function['jump_table_index'] !== null);
            foreach ($function['traps'] as $trap) {
                $traps[$trap] = true;
            }
        }
        $lines[] = sprintf('| %d | %s | %s | %d | %d | %d | %d |', $number, ($names[$number] ?? '') ?: '–',
            number_format($segments[$number]['size']), count($rows), array_sum(array_column($rows, 'decompiled')), $entries, count($traps));
    }
    array_push($lines, '', 'Language: `'.($segments[1]['language'] ?? '?').'`.', '', "## Trap census ($trapCount distinct traps)", '',
        'Each trap with the number of functions calling it, and its first callers (`segment:entry`).', '',
        '| Trap | Functions | First callers |', '|---|---:|---|');
    uksort($trapUsers, static fn (string $a, string $b): int => count($trapUsers[$b]) <=> count($trapUsers[$a]) ?: strcmp($a, $b));
    foreach ($trapUsers as $trap => $users) {
        $first = array_keys($users);
        usort($first, compareFunctionIdentity(...));
        $lines[] = sprintf('| `%s` | %d | %s%s |', $trap, count($users), implode(', ', array_slice($first, 0, 4)), count($users) > 4 ? ' …' : '');
    }
    array_push($lines, '', '## Resource Manager and file callers', '',
        'Where the custom data types are loaded from: the functions calling a resource or file trap.', '',
        '| Function | Segment | Traps | Jump-table index | Callers |', '|---|---:|---|---:|---:|');
    uksort($functions, compareFunctionIdentity(...));
    foreach ($functions as $identity => $function) {
        $traps = array_unique(array_intersect($function['traps'], RESOURCE_TRAPS));
        if ($traps === []) {
            continue;
        }
        sort($traps, SORT_STRING);
        $lines[] = sprintf('| `%s` | %d | %s | %s | %d |', $identity, $function['segment'],
            implode(', ', array_map(static fn (string $trap): string => '`'.$trap.'`', $traps)),
            $function['jump_table_index'] ?? '–', count($function['callers']));
    }
    $lines[] = '';
    $lines[] = "Functions with no caller and no jump-table entry: $roots (called through procedure pointers, or not code at all: to be checked one by one).";

    return [implode("\n", $lines)."\n", "$edition: $functionsCount functions, $trapCount traps, $edges jump-table edges, $unresolvedCount unresolved"];
}

try {
    $root = dirname(__DIR__, 2);
    $options = getopt('h', ['help', 'sources:', 'registry:', 'output:', 'check'], $argument);
    if (isset($options['help']) || isset($options['h'])) {
        echo "Usage: php tools/decomp/inventory.php [--sources DIR] [--registry JSON] [--output MD] [--check] EDITION\n";
        exit(0);
    }
    if ($argc - $argument !== 1 || array_filter($options, is_array(...)) !== []) {
        throw new InvalidArgumentException('unexpected or repeated argument, or missing edition');
    }
    $edition = $argv[$argument];
    if (!preg_match('/^[a-z0-9][a-z0-9.-]*$/D', $edition)) {
        throw new InvalidArgumentException('Invalid edition name');
    }
    $sources = $options['sources'] ?? "$root/sources";
    $code = "$sources/CODE/$edition";
    $extracted = "$sources/extracted/$edition";
    [$tableBase, $jumpTable] = inventoryJumpTable(readResourceFile("$extracted/CODE/0.bin"));
    [$functions, $unresolved] = inventoryFunctions($code, $tableBase, $jumpTable);
    [$report, $summary] = inventoryReport($edition, $functions, $tableBase, $jumpTable, $unresolved,
        readResourceJson("$code/segments.json"), readResourceJson("$extracted/resources.json"));

    $registry = $options['registry'] ?? "$root/sources/CODE/$edition/functions.json";
    $output = $options['output'] ?? "$root/docs/reverse-engineering/CODE_$edition.md";
    $json = json_encode((object) $functions, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $json = preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 4)), $json);
    $check = isset($options['check']);
    writeResourceReport($registry, $json."\n", $check);
    writeResourceReport($output, $report, $check);
    echo $summary.($check ? "; verified " : "; wrote ")."$registry and $output\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
