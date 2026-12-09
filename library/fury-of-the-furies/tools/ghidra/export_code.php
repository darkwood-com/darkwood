#!/usr/bin/env php
<?php

declare(strict_types=1);

use const Fury\Ghidra\MAC_LANGUAGE;
use const Fury\Ghidra\STOCK_LANGUAGE;
use function Fury\Tools\absolutePath;
use function Fury\Ghidra\extensionPath;
use function Fury\Ghidra\installation;
use function Fury\Tools\makeDirectory;
use function Fury\Tools\options;
use function Fury\Tools\removeDirectory;
use function Fury\Tools\runProcess;
use function Fury\Tools\temporaryDirectory;
use function Fury\Mac\readCodeJumpTable;
use function Fury\Mac\readResourceFile;
use function Fury\Mac\readResourceJson;
use function Fury\Mac\writeResourceReport;

require_once __DIR__.'/support.php';
require_once dirname(__DIR__).'/mac/code_jump_table.php';

function exportSegmentHeader(string $data): array
{
    if (strlen($data) < 4) {
        throw new RuntimeException('Truncated CODE segment header');
    }
    $header = unpack('nfirst/ncount', $data);

    return $header['first'] === 0xFFFF
        ? ['model' => 'far', 'code_start' => 0x28]
        : ['model' => 'near', 'first_jump_table_offset' => $header['first'], 'jump_table_entries' => $header['count'], 'code_start' => 4];
}

function exportSegmentSeeds(int $segment, array $header, array $entries): array
{
    $seeds = [$header['code_start'] => true];
    if ($header['model'] === 'near') {
        foreach ($entries as $entry) {
            if ($entry['segment'] === $segment && $entry['move'] === 0x3F3C && $entry['trap'] === 0xA9F0) {
                $seeds[$entry['offset'] + 4] = true;
            }
        }
    }
    $addresses = array_keys($seeds);
    sort($addresses, SORT_NUMERIC);

    return array_map(static fn (int $offset): string => sprintf('0x%x', $offset), $addresses);
}

function checkExportDestination(string $destination): void
{
    if (file_exists($destination) || is_link($destination)) {
        throw new RuntimeException("Existing Ghidra export is immutable: $destination. Use --out with a new directory.");
    }
}

function persistSegmentExport(string $cFile, string $indexFile, string $destination, int $segment): void
{
    $cTarget = "$destination/CODE_$segment.c";
    $indexTarget = "$destination/CODE_$segment.functions.json";
    checkExportDestination($cTarget);
    checkExportDestination($indexTarget);
    if (!@link($cFile, $cTarget)) {
        throw new RuntimeException("Cannot create immutable export: $cTarget");
    }
    if (!@link($indexFile, $indexTarget)) {
        unlink($cTarget);
        throw new RuntimeException("Cannot create immutable export: $indexTarget");
    }
}

function exportSegment(
    int $segment,
    string $source,
    string $destination,
    string $analyzer,
    string $language,
    array $table,
): ?array {
    $payload = "$source/CODE/$segment.bin";
    $data = readResourceFile($payload);
    $size = strlen($data);
    $header = exportSegmentHeader($data);
    $seeds = exportSegmentSeeds($segment, $header, $table);
    $temporary = temporaryDirectory($destination, '.ghidra-export-');
    try {
        $seedFile = "$temporary/seeds.txt";
        writeResourceReport($seedFile, implode("\n", $seeds)."\n", false);
        $cFile = "$temporary/CODE_$segment.c";
        $indexFile = "$temporary/CODE_$segment.functions.json";
        $command = [
            $analyzer, $temporary, "CODE$segment", '-import', $payload,
            '-processor', STOCK_LANGUAGE, '-loader', 'BinaryLoader', '-loader-baseAddr', '0x0',
            '-scriptPath', __DIR__,
        ];
        // MacTraps switches the program before analysis. The initial import can use
        // the stock language even on Ghidra versions that validate -processor early.
        if ($language === MAC_LANGUAGE) {
            array_push($command, '-preScript', 'MacTraps.java', __DIR__.'/mac_traps.json');
        }
        array_push($command, '-preScript', 'SeedEntries.java', $seedFile, '-postScript', 'ExportCodeC.java',
            $cFile, $indexFile, sprintf('0x%x', $size), sprintf('0x%x', $header['code_start']), "CODE $segment (".basename($source).')');
        [$exit, $log] = runProcess($command);
        $functions = is_file($indexFile) ? readResourceJson($indexFile) : [];
        $decompiled = count(array_filter($functions, static fn (array $function): bool => (bool) ($function['decompiled'] ?? false)));
        $valid = $exit === 0 && $functions !== []
            && !str_contains($log, 'SCRIPT ERROR') && is_file($cFile) && filesize($cFile) > 0;
        $complete = $valid && $decompiled === count($functions);
        printf("CODE %d: %d B, %s, %d seeds, %d functions, %d decompiled%s\n",
            $segment, $size, $header['model'], count($seeds), count($functions), $decompiled, $complete ? '' : '  <-- FAILED');
        if (!$valid) {
            $lines = preg_split('/\R/u', $log);
            $errors = preg_grep('/ERROR|Exception|Caused by/', $lines ?: []);
            foreach (array_slice($errors ?: ($lines ?: []), -25) as $line) {
                if (trim($line) !== '') {
                    echo '    '.trim($line)."\n";
                }
            }

            return null;
        }
        persistSegmentExport($cFile, $indexFile, $destination, $segment);

        return $header + [
            'size' => $size, 'language' => $language, 'seeds' => $seeds,
            'functions' => count($functions), 'decompiled' => $decompiled,
        ];
    } finally {
        removeDirectory($temporary);
    }
}

function updateSegmentIndex(string $destination, array $metadata): void
{
    ksort($metadata, SORT_NUMERIC);
    $json = json_encode((object) $metadata, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    $json = preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json);
    $temporary = tempnam($destination, '.segments-');
    if ($temporary === false) {
        throw new RuntimeException('Cannot stage segment metadata');
    }
    try {
        writeResourceReport($temporary, $json."\n", false);
        if (!rename($temporary, "$destination/segments.json")) {
            throw new RuntimeException('Cannot save segments.json');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}

function exportCode(array $options): int
{
    $root = dirname(__DIR__, 2);
    $edition = $options['edition'] ?? null;
    if ($edition === null && !isset($options['extracted'], $options['out'])) {
        throw new InvalidArgumentException('Specify --edition or both --extracted and --out');
    }
    if ($edition !== null && !preg_match('/^[a-z0-9][a-z0-9.-]*$/D', $edition)) {
        throw new InvalidArgumentException('Invalid edition name');
    }
    $source = rtrim(absolutePath($options['extracted'] ?? "$root/sources/extracted/$edition"), '/');
    $destination = absolutePath($options['out'] ?? "$root/sources/CODE/$edition");
    if (!is_file("$source/CODE/0.bin")) {
        throw new RuntimeException("No CODE 0 under $source/CODE: run php tools/extract.php first");
    }
    $installation = installation();
    $analyzer = "$installation/support/analyzeHeadless";
    if (!is_executable($analyzer)) {
        throw new RuntimeException("Ghidra not found at $installation (set GHIDRA_INSTALL_DIR)");
    }
    $plain = isset($options['plain']);
    $mac = !$plain && is_file(extensionPath($installation).'/data/languages/68040mac.ldefs');
    $language = $mac ? MAC_LANGUAGE : STOCK_LANGUAGE;
    if (!$mac && !$plain) {
        fwrite(STDERR, MAC_LANGUAGE." is not installed (tools/ghidra/install_language.php); exporting with the stock 68000 language\n");
    }
    [, $table] = readCodeJumpTable(readResourceFile("$source/CODE/0.bin"));
    $selected = [];
    foreach ($options['segment'] ?? [] as $value) {
        if (!ctype_digit($value) || (int) $value === 0) {
            throw new InvalidArgumentException("--segment requires a positive integer: $value");
        }
        $selected[] = (int) $value;
    }
    $segments = [];
    foreach (glob("$source/CODE/*.bin") as $path) {
        $name = basename($path, '.bin');
        if (ctype_digit($name) && (int) $name > 0 && ($selected === [] || in_array((int) $name, $selected, true))) {
            $segments[(int) $name] = true;
        }
    }
    if ($segments === [] || array_diff($selected, array_keys($segments)) !== []) {
        throw new InvalidArgumentException('No CODE binary for one or more selected segments');
    }
    ksort($segments, SORT_NUMERIC);
    makeDirectory($destination);
    $lock = fopen("$destination/.fury-ghidra.lock", 'c');
    if ($lock === false) {
        throw new RuntimeException('Cannot open export lock');
    }
    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot lock Ghidra output');
        }
        foreach ($segments as $segment => $_) {
            checkExportDestination("$destination/CODE_$segment.c");
            checkExportDestination("$destination/CODE_$segment.functions.json");
        }
        $metadata = is_file("$destination/segments.json") ? readResourceJson("$destination/segments.json") : [];
        $failed = false;
        foreach ($segments as $segment => $_) {
            $new = exportSegment($segment, $source, $destination, $analyzer, $language, $table);
            if ($new === null) {
                $failed = true;
            } else {
                $metadata[$segment] = $new;
                try {
                    updateSegmentIndex($destination, $metadata);
                } catch (Throwable $error) {
                    unlink("$destination/CODE_$segment.c");
                    unlink("$destination/CODE_$segment.functions.json");
                    throw $error;
                }
                $failed = $failed || $new['decompiled'] !== $new['functions'];
            }
        }

        return $failed ? 1 : 0;
    } finally {
        fclose($lock);
    }
}

try {
    $options = options(array_slice($argv, 1), ['plain'], ['edition', 'extracted', 'out', 'segment'], ['segment']);
    if (isset($options['help'])) {
        echo "Usage: php tools/ghidra/export_code.php [--edition NAME | --extracted DIR --out DIR] [--segment N] [--plain]\n";
        exit(0);
    }
    exit(exportCode($options));
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
