#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__.'/hfs.php';

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\readVolume;
use function Hellcats\MacResources\writeFile;

function makeDirectory(string $path): void
{
    if (!is_dir($path) && !mkdir($path, 0755, true) && !is_dir($path)) {
        throw new RuntimeException("Cannot create $path");
    }
}

function exportInventory(string $disk, string $target): array
{
    $image = readFile($disk);
    $entries = $destinations = [];
    foreach (readVolume($image) as $file) {
        // The legacy extractor omits the volume label and uses flat fork filenames.
        $path = str_replace(':', '/', explode(':', $file['path'], 2)[1] ?? $file['path']);
        // Finder's volume databases were omitted by the legacy exporter.
        if (in_array($path, ['Desktop', 'Desktop DB', 'Desktop DF'], true)) {
            continue;
        }
        $safe = str_replace(['/', ':', "\0"], ['__', '_', ''], $path);
        $entry = ['path' => $path, 'type' => $file['type'], 'creator' => $file['creator']];
        foreach (['data', 'rsrc'] as $fork) {
            $bytes = $file[$fork];
            $entry[$fork.'_size'] = strlen($bytes);
            $entry[$fork.'_sha256'] = $bytes === '' ? null : hash('sha256', $bytes);
            if ($bytes !== '') {
                $name = "$safe.$fork";
                if (isset($destinations[$name])) {
                    throw new RuntimeException("HFS entries collide at $name");
                }
                $destinations[$name] = $bytes;
                $entry[$fork.'_file'] = $name;
            }
        }
        ksort($entry, SORT_STRING);
        $entries[] = $entry;
    }
    makeDirectory($target);
    foreach ($destinations as $name => $bytes) {
        writeFile($target.'/'.$name, $bytes);
    }
    usort($entries, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));
    $inventory = [
        'entries' => $entries, 'entry_count' => count($entries), 'schema' => 'hellcats-hfs-extract-v1',
        'source_dsk' => $disk, 'source_sha256' => hash('sha256', $image),
    ];
    writeFile($target.'/inventory.json', json_encode(
        $inventory,
        JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR,
    )."\n");

    return $inventory;
}

function findExecutable(string $name): ?string
{
    foreach (explode(PATH_SEPARATOR, getenv('PATH') ?: '') as $part) {
        if ($part !== '' && is_file($part.'/'.$name) && is_executable($part.'/'.$name)) {
            return $part.'/'.$name;
        }
    }

    return null;
}

function decodeFork(string $input, string $stem, string $output, ?string $dasm): void
{
    $directory = $output.'/'.$stem;
    makeDirectory($directory);
    $command = $dasm === null
        ? ['rsrcdump', '--extract', $input, '-o', $directory.'/index.json']
        : [$dasm, '--data-fork', $input, $directory];
    $tool = $dasm === null ? 'rsrcdump' : 'resource_dasm';
    foreach (['stdout', 'stderr'] as $stream) {
        writeFile($directory."/$tool.$stream.txt", '');
    }
    $process = proc_open($command, [
        0 => ['file', '/dev/null', 'r'], 1 => ['file', $directory."/$tool.stdout.txt", 'w'],
        2 => ['file', $directory."/$tool.stderr.txt", 'w'],
    ], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException("Cannot start $tool");
    }
    printf("%s %s exit=%d\n", $tool, basename($input), proc_close($process));
}

$options = getopt('o:', ['dsk:', 'output:', 'decode-app-rsrc', 'resource-dasm:', 'help'], $argument);
if (isset($options['help'])) {
    echo "Usage: php tools/mac_resources/extract.php --dsk IMAGE --output DIR [--decode-app-rsrc] [--resource-dasm PATH]\n";
    exit(0);
}
$input = $options['dsk'] ?? null;
$output = $options['output'] ?? $options['o'] ?? null;
if ($argument !== $argc || !is_string($input) || !is_string($output) || $output === '') {
    fwrite(STDERR, "Provide --dsk and --output. See --help.\n");
    exit(2);
}
$disk = realpath($input);
if ($disk === false || !is_file($disk)) {
    fwrite(STDERR, "missing dsk: $input\n");
    exit(1);
}

try {
    $target = $output.'/hfs';
    $inventory = exportInventory($disk, $target);
    printf("HFS entries: %d -> %s/inventory.json\n", $inventory['entry_count'], $target);
    if (isset($options['decode-app-rsrc'])) {
        $dasm = $options['resource-dasm'] ?? null;
        foreach ([getenv('RESOURCE_DASM'), getenv('HOME').'/Sites/tests/_local_prefix/bin/resource_dasm', findExecutable('resource_dasm')] as $candidate) {
            if ($dasm === null && is_string($candidate) && is_file($candidate) && is_executable($candidate)) {
                $dasm = $candidate;
            }
        }
        foreach ($inventory['entries'] as $entry) {
            if ($entry['rsrc_size'] <= 0 || ($entry['type'] !== 'APPL' && $entry['rsrc_size'] < 10_000)) {
                continue;
            }
            $input = $target.'/'.$entry['rsrc_file'];
            $stem = pathinfo($input, PATHINFO_FILENAME);
            if ($dasm !== null) {
                decodeFork($input, 'resource_dasm_'.$stem, $output, $dasm);
            } else {
                fwrite(STDERR, "resource_dasm not found; skip decode\n");
            }
            decodeFork($input, 'rsrcdump_'.$stem, $output, null);
        }
    }
} catch (RuntimeException|JsonException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
