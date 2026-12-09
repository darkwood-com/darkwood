#!/usr/bin/env php
<?php

declare(strict_types=1);

use function Hellcats\MacResources\find;
use function Hellcats\MacResources\writeFile;
use function Hellcats\MacResources\parseResourceFork;

require dirname(__DIR__).'/mac_resources/resource_fork.php';

const BASE = 'sources/leyte-gulf-1-0';
const MIRROR = 'godot/assets/leyte-gulf-1.0';
const FOLDERS = ['snd ' => 'snds', 'icl4' => 'icI4', 'icl8' => 'icI8'];
// Keep the original provenance string in the protected, byte-stable manifests.
const SOURCE_GENERATOR = 'tools/leyte/extract_resources.py';

function formatManifest(array $manifest): string
{
    $json = json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);

    return preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 4)), $json)."\n";
}

function buildFiles(string $root): array
{
    $app = find($root.'/sources/mac-os-9/LeyteGulf.dsk', 'Leyte Gulf:Leyte Gulf');
    $entries = parseResourceFork($app['rsrc']);
    usort($entries, static fn (array $a, array $b): int => (strcmp($a['type'], $b['type']) ?: $a['id'] <=> $b['id']));
    $files = $rows = $mirror = [];
    foreach ($entries as $entry) {
        ['type' => $type, 'id' => $id, 'name' => $name, 'payload' => $payload, 'size' => $size, 'attributes' => $attributes] = $entry;
        $sha256 = hash('sha256', $payload);
        if ($type === 'CODE') {
            $path = sprintf('CODE/ID%02d.bin', $id);
        } else {
            $directory = str_replace('/', '_', $type);
            $folder = strtolower(FOLDERS[$type] ?? $directory);
            if (in_array($directory, ['', '.', '..'], true) || str_contains($directory, "\0")) {
                throw new RuntimeException("Invalid resource directory for $type");
            }
            $path = "resources/$directory/$id.bin";
            $files[MIRROR."/$folder/$id.bin"] = $payload;
            $row = ['folder' => $folder, 'type' => $type, 'id' => $id, 'sha256' => $sha256];
            if ($name !== null && $name !== '') {
                $row['name'] = $name;
            }
            $mirror[] = $row;
        }
        $files[BASE.'/'.$path] = $payload;
        $rows[] = [
            'type' => $type, 'id' => $id, 'name' => $name, 'attributes' => $attributes,
            'size' => $size, 'sha256' => $sha256, 'file' => $path,
        ];
    }
    $files[BASE.'/resources.json'] = formatManifest([
        'schema' => 1, 'generated_by' => SOURCE_GENERATOR,
        'source' => 'sources/mac-os-9/LeyteGulf.dsk Leyte Gulf:Leyte Gulf (resource fork)',
        'count' => count($rows), 'resources' => $rows,
    ]);
    $files[MIRROR.'/resources.json'] = formatManifest([
        'schema' => 1, 'generated_by' => SOURCE_GENERATOR, 'resources' => $mirror,
    ]);

    return $files;
}

function checkExtraFiles(string $root, array $files): array
{
    $extra = [];
    foreach ([BASE.'/resources', BASE.'/CODE', MIRROR] as $directory) {
        if (!is_dir($root.'/'.$directory)) {
            continue;
        }
        $entries = new RecursiveIteratorIterator(
            new RecursiveDirectoryIterator($root.'/'.$directory, FilesystemIterator::SKIP_DOTS),
        );
        foreach ($entries as $file) {
            $relative = substr($file->getPathname(), strlen($root) + 1);
            if (!str_ends_with($relative, '.bin') || isset($files[$relative])) {
                continue;
            }
            if ($directory === BASE.'/CODE' && (dirname($relative) !== $directory || !str_starts_with($file->getFilename(), 'ID'))) {
                continue;
            }
            if ($directory === MIRROR && $file->getFilename() === 'data_fork.bin') {
                continue;
            }
            $extra[] = $relative;
        }
    }
    sort($extra, SORT_STRING);

    return $extra;
}

if ($argc === 2 && $argv[1] === '--help') {
    echo "Usage: php tools/leyte/extract_resources.php [--check]\n";
    exit(0);
}
if ($argc > 2 || ($argc === 2 && $argv[1] !== '--check')) {
    fwrite(STDERR, "Usage: php tools/leyte/extract_resources.php [--check]\n");
    exit(2);
}

try {
    $root = dirname(__DIR__, 2);
    $files = buildFiles($root);
    $different = [];
    foreach ($files as $target => $payload) {
        $path = $root.'/'.$target;
        if (is_file($path) && @file_get_contents($path) === $payload) {
            continue;
        }
        if ($argc === 2) {
            $different[] = $target;
            continue;
        }
        $parent = dirname($path);
        if (!is_dir($parent) && !mkdir($parent, 0755, true) && !is_dir($parent)) {
            throw new RuntimeException("cannot create $parent");
        }
        writeFile($path, $payload);
    }

    if ($argc === 2) {
        $different = [...$different, ...checkExtraFiles($root, $files)];
        if ($different !== []) {
            foreach ($different as $target) {
                echo "FAIL Leyte resources: $target\n";
            }
            exit(1);
        }
        printf("PASS Leyte resources: %d files\n", count($files));
    } else {
        printf("wrote %d files under %s\n", count($files), BASE);
    }
} catch (RuntimeException|OutOfBoundsException|InvalidArgumentException|JsonException $error) {
    fwrite(STDERR, 'FAIL Leyte resources: '.$error->getMessage()."\n");
    exit(1);
}
