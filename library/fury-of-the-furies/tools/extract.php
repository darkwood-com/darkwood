#!/usr/bin/env php
<?php

declare(strict_types=1);

use function Fury\Mac\decodeMacResource;
use function Fury\Mac\encodePictPng;
use function Fury\Mac\loadMacForks;
use function Fury\Mac\parseResourceFork;
use function Fury\Mac\pefSummary;
use function Fury\Mac\readResourceFile;
use function Fury\Mac\renderPictBitmap;
use function Fury\Mac\writeFile;
use function Fury\Tools\absolutePath;
use function Fury\Tools\makeDirectory;
use function Fury\Tools\options;
use function Fury\Tools\removeDirectory;
use function Fury\Tools\temporaryDirectory;

require_once __DIR__.'/mac/file_forks.php';
require_once __DIR__.'/mac/pict_bitmap.php';
require_once __DIR__.'/mac/resource_decoding.php';

function resourceTypeDirectory(string $type): string
{
    return preg_replace_callback('/[ \/\p{C}\p{Z}]/u', static fn (array $match): string => match ($match[0]) {
        ' ' => '_',
        '/' => '%2F',
        default => sprintf('%%%02X', mb_ord($match[0], 'UTF-8')),
    }, $type);
}

function sortResourceJson(mixed $value): mixed
{
    if ($value instanceof stdClass) {
        $fields = (array) $value;
        ksort($fields, SORT_STRING);

        return (object) array_map(sortResourceJson(...), $fields);
    }
    if (!is_array($value)) {
        return $value;
    }
    if (!array_is_list($value)) {
        ksort($value, SORT_STRING);

        return (object) array_map(sortResourceJson(...), $value);
    }

    return array_map(sortResourceJson(...), $value);
}

function writeExtractJson(string $path, mixed $contents): void
{
    $json = json_encode(sortResourceJson($contents), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE
        | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_LINE_TERMINATORS | JSON_PRESERVE_ZERO_FRACTION | JSON_PRETTY_PRINT);
    $pretty = preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json);

    writeFile($path, $pretty."\n");
}

function extractResourceEntries(array $resources, string $output): array
{
    $records = [];
    foreach ($resources as $resource) {
        $type = $resource['type'];
        $id = $resource['id'];
        $payload = $resource['payload'];
        $path = resourceTypeDirectory($type)."/$id";
        makeDirectory(dirname("$output/$path"));
        writeFile("$output/$path.bin", $payload);
        [$decoded, $status] = decodeMacResource($type, $id, $payload);
        $png = null;
        if ($type === 'PICT' && $status === 'DECODED') {
            $bitmap = null;
            try {
                $bitmap = renderPictBitmap($payload, $decoded);
            } catch (RuntimeException) {
                // The resource remains available even when its pixels cannot be rendered.
            }
            if ($bitmap !== null) {
                writeFile("$output/$path.png", encodePictPng(...$bitmap));
                $png = "$path.png";
            }
        }
        $metadata = [
            'type' => $type, 'id' => $id, 'name' => $resource['name'], 'attributes' => $resource['attributes'],
            'size' => $resource['size'], 'sha256' => hash('sha256', $payload), 'status' => $status,
        ];
        writeExtractJson("$output/$path.json", $metadata + ['decoded' => $decoded]);
        $records[] = $metadata + ['payload' => "$path.bin", 'png' => $png];
    }
    usort($records, static fn (array $a, array $b): int => strcmp($a['type'], $b['type']) ?: ($a['id'] <=> $b['id']));

    return $records;
}

function resourceTypeCounts(array $records): object
{
    $types = array_count_values(array_column($records, 'type'));
    ksort($types, SORT_STRING);

    return (object) $types;
}

function publishExtraction(string $stage, string $output): void
{
    if (is_link($output) || (file_exists($output) && !is_dir($output))) {
        throw new RuntimeException("Cannot extract to $output");
    }
    if (!is_dir($output)) {
        if (!rename($stage, $output)) {
            throw new RuntimeException("Cannot install extraction at $output");
        }

        return;
    }
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($stage, FilesystemIterator::SKIP_DOTS));
    foreach ($entries as $entry) {
        $relative = substr($entry->getPathname(), strlen($stage) + 1);
        $components = explode('/', $relative);
        $leaf = array_pop($components);
        $directory = $output;
        foreach ($components as $component) {
            $directory .= '/'.$component;
            if (is_link($directory)) {
                throw new RuntimeException("Refusing to write through symlink: $directory");
            }
            makeDirectory($directory);
        }
        writeFile("$directory/$leaf", readResourceFile($entry->getPathname()));
    }
}

function extractMacFile(string $input, string $edition, string $output): void
{
    $forks = loadMacForks($input);
    $resource = $forks['rsrc'];
    $data = $forks['data'];
    $summary = [
        'edition' => $edition, 'source' => $input, 'container' => $forks['container'],
        'data_fork' => ['size' => strlen($data), 'sha256' => hash('sha256', $data)],
        'resource_fork' => ['size' => strlen($resource), 'sha256' => hash('sha256', $resource)],
    ];
    $summary += array_intersect_key($forks, array_flip(['name', 'type', 'creator']));
    $pef = pefSummary($data);
    if ($pef !== null) {
        $summary['data_fork']['pef'] = $pef;
    }

    makeDirectory(dirname($output));
    $stage = temporaryDirectory(dirname($output), '.fury-extract-');
    try {
        if ($data !== '') {
            writeFile("$stage/data_fork.bin", $data);
        }
        if ($resource !== '') {
            writeFile("$stage/resource_fork.bin", $resource);
        }
        $records = $resource === '' ? [] : extractResourceEntries(parseResourceFork($resource), $stage);
        $dataRecords = [];
        if ($data !== '') {
            try {
                $dataFork = parseResourceFork($data);
            } catch (RuntimeException) {
                $dataFork = null;
            }
            if ($dataFork !== null) {
                $dataRecords = extractResourceEntries($dataFork, "$stage/datafork");
                foreach ($dataRecords as &$record) {
                    $record['payload'] = 'datafork/'.$record['payload'];
                    if ($record['png'] !== null) {
                        $record['png'] = 'datafork/'.$record['png'];
                    }
                }
                unset($record);
                writeExtractJson("$stage/datafork_resources.json", $dataRecords);
                $summary['data_fork']['resource_file'] = ['resource_count' => count($dataRecords), 'types' => resourceTypeCounts($dataRecords)];
            }
        }
        $summary['resource_count'] = count($records);
        $summary['types'] = resourceTypeCounts($records);
        writeExtractJson("$stage/forks.json", $summary);
        writeExtractJson("$stage/resources.json", $records);
        publishExtraction($stage, $output);
    } finally {
        removeDirectory($stage);
    }

    $statuses = array_count_values(array_column($records, 'status'));
    $dataInfo = $dataRecords === [] ? '' : sprintf('; data fork: %d resources in %d types',
        count($dataRecords), count((array) $summary['data_fork']['resource_file']['types']));
    printf("%s: %s, data %d B, rsrc %d B, %d resources in %d types {'DECODED': %d, 'PARTIAL': %d, 'UNKNOWN': %d}, %d PNG%s%s\n",
        $edition, $forks['container'], strlen($data), strlen($resource), count($records), count((array) $summary['types']),
        $statuses['DECODED'] ?? 0, $statuses['PARTIAL'] ?? 0, $statuses['UNKNOWN'] ?? 0,
        count(array_filter(array_column($records, 'png'))), $pef === null ? '' : ', PEF '.$pef['architecture'], $dataInfo);
}

try {
    $filename = null;
    $arguments = [];
    for ($index = 1; $index < $argc; ++$index) {
        $argument = $argv[$index];
        if (in_array($argument, ['-h', '--help'], true)) {
            echo "Usage: php tools/extract.php FILE --edition NAME [--out DIR]\n";
            exit(0);
        }
        if ($argument === '--' && $filename === null && $index === $argc - 2) {
            $filename = $argv[++$index];
        } elseif (!str_starts_with($argument, '-') && $filename === null) {
            $filename = $argument;
        } else {
            $arguments[] = $argument;
            if (in_array($argument, ['--edition', '--out'], true) && isset($argv[$index + 1])) {
                $arguments[] = $argv[++$index];
            }
        }
    }
    $options = options($arguments, [], ['edition', 'out']);
    $edition = $options['edition'] ?? '';
    if ($filename === null || !preg_match('/^[a-z0-9][a-z0-9._-]*$/iD', $edition)) {
        throw new InvalidArgumentException('Specify an input file and a valid --edition name');
    }
    $output = rtrim(absolutePath($options['out'] ?? dirname(__DIR__)."/sources/extracted/$edition"), '/');
    if ($output === '') {
        throw new InvalidArgumentException('Specify an extraction directory');
    }
    extractMacFile($filename, $edition, $output);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
