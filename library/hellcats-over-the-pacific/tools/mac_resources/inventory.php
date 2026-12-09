#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__.'/parse_rsrc.php';

use function Hellcats\MacResources\canonicalJson;
use function Hellcats\MacResources\inspectResourceFork;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u16;
use function Hellcats\MacResources\writeFile;

function classify(string $path): string
{
    $name = basename($path);
    $parent = basename(dirname($path));
    $extension = pathinfo($name, PATHINFO_EXTENSION);

    return match (true) {
        $parent === 'CODE' && str_starts_with($name, 'ID') && $extension === 'bin' => 'code-bin',
        $parent === 'CODE' && str_starts_with($name, 'ID') && $extension === '' => 'code-hex',
        $parent === 'CODE' && str_ends_with($name, '.decomp.c') => 'decomp-c',
        $parent === 'CODE' && $extension === 'c' => 'ghidra-c',
        $name === 'Pacific Conflict' && $parent === 'Hellcats' => 'overlay',
        $extension === 'rsrc' => 'rsrc-candidate',
        strtolower($extension) === 'dsk' => 'disk-image',
        in_array(strtolower($extension), ['png', 'pdf', 'txt', 'mov', 'sit'], true) => 'reference',
        strtolower($extension) === 'import' => 'godot-import-meta',
        default => 'other',
    };
}

function inventorySources(string $sources): array
{
    $paths = [];
    // Preserve the established historical scan roots and their relative names.
    foreach (['ResEdit/CODE', 'Hellcats', 'Screenshots', 'hellcatsoverthepacific/docs', 'hellcatsoverthepacific'] as $name) {
        $root = $sources.'/'.$name;
        if (!is_dir($root)) {
            continue;
        }
        $tree = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS),
        );
        foreach ($tree as $file) {
            if ($file->isFile()) {
                $path = $file->getPathname();
                $relative = str_replace('\\', '/', substr($path, strlen($sources) + 1));
                $paths[$relative] ??= $path;
            }
        }
    }
    ksort($paths, SORT_STRING);
    $entries = [];
    foreach ($paths as $relative => $path) {
        $kind = classify($path);
        $size = filesize($path);
        $sha256 = hash_file('sha256', $path);
        if ($size === false || $sha256 === false) {
            throw new RuntimeException("Cannot inventory $path");
        }
        $entry = [
            'path' => $relative, 'absolute_path' => $path, 'kind' => $kind,
            'size' => $size, 'sha256' => $sha256, 'parse_status' => 'n/a',
        ];
        if ($kind === 'rsrc-candidate') {
            $parsed = inspectResourceFork(readFile($path));
            $entry['parse_status'] = $parsed['parse_status'];
            $entry['rsrc'] = array_intersect_key($parsed, array_fill_keys([
                'format', 'error', 'header', 'type_count', 'resource_count', 'resources',
            ], true));
        } elseif ($kind === 'disk-image') {
            $entry['parse_status'] = 'hfs-candidate';
            $entry['note'] = 'Classic HFS floppy image; extract with tools/mac_resources/extract.php';
        } elseif ($kind === 'code-bin' && $size > 0) {
            $head = file_get_contents($path, length: 8);
            if ($head === false) {
                throw new RuntimeException("Cannot read $path");
            }
            $entry['parse_status'] = 'header-bytes-only';
            $entry['header_hex'] = bin2hex($head);
            if (strlen($head) >= 4) {
                $entry['first_u16_be'] = u16($head, 0);
                $entry['second_u16_be'] = u16($head, 2);
            }
        }
        $entries[] = $entry;
    }

    return [
        'schema' => 'hellcats-mac-resources-inventory-v1',
        'sources_root' => $sources, 'entry_count' => count($entries), 'entries' => $entries,
    ];
}

$options = getopt('o:', ['sources:', 'output:', 'help'], $argument);
if (isset($options['help'])) {
    echo "Usage: php tools/mac_resources/inventory.php --output INVENTORY [--sources DIR]\n";
    exit(0);
}
$sources = $options['sources'] ?? dirname(__DIR__, 2).'/sources';
$output = $options['output'] ?? $options['o'] ?? null;
if ($argument !== $argc || !is_string($sources) || !is_string($output) || $output === '') {
    fwrite(STDERR, "Provide --output INVENTORY. See --help.\n");
    exit(2);
}
if (!is_dir($sources) || ($root = realpath($sources)) === false) {
    fwrite(STDERR, "sources not found: $sources\n");
    exit(1);
}
try {
    $inventory = inventorySources($root);
    $parent = dirname($output);
    if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
        throw new RuntimeException("Cannot create $parent");
    }
    writeFile($output, canonicalJson($inventory));
    printf("wrote %s (%d entries)\n", $output, $inventory['entry_count']);
} catch (RuntimeException|JsonException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
