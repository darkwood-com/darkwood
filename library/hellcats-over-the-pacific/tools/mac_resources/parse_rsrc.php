#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace Hellcats\MacResources;

use RuntimeException;
use Throwable;

require_once __DIR__.'/resource_fork.php';

function inspectResourceFork(string $data): array
{
    $result = ['parse_status' => 'failed', 'format' => 'classic-resource-fork', 'resources' => [], 'error' => null];
    $failure = static fn (string $error): array => array_replace($result, ['error' => $error]);
    $length = strlen($data);
    if ($length < 16) {
        return $failure('file shorter than 16-byte resource fork header');
    }
    $header = unpack('Ndata_offset/Nmap_offset/Ndata_length/Nmap_length', $data);
    $result['header'] = $header;
    $failure = static fn (string $error): array => array_replace($result, ['error' => $error]);
    ['data_offset' => $start, 'map_offset' => $map, 'data_length' => $dataLength] = $header;
    if ($map + 16 > $length) {
        return $failure('map_offset beyond file end');
    }
    if ($dataLength !== 0 && $start + $dataLength > $length && $start >= $length) {
        return $failure('data_offset beyond file end');
    }
    if ($map + 28 > $length) {
        return $failure('resource map too short for type-list fields');
    }
    $mapData = u32($data, $map);
    $mapMap = u32($data, $map + 4);
    if ($mapData !== $start || $mapMap !== $map) {
        return [
            ...$failure(sprintf('resource map header does not echo fork header (map data_offset=0x%x map_offset=0x%x)', $mapData, $mapMap)),
            'header_echo' => ['map_data_offset' => $mapData, 'map_map_offset' => $mapMap],
        ];
    }
    $type = $map + u16($data, $map + 24);
    $names = $map + u16($data, $map + 26);
    if ($type + 2 > $length) {
        return $failure('type list offset out of range');
    }
    $typeCount = u16($data, $type) + 1;
    if ($typeCount > 4096) {
        return $failure("implausible type count $typeCount");
    }
    try {
        $entries = parseResourceFork($data, inspection: true);
    } catch (RuntimeException $error) {
        return $failure($error->getMessage());
    }
    $resources = [];
    foreach ($entries as $entry) {
        $resources[] = [
            'type' => $entry['type'], 'id' => $entry['id'], 'name' => $entry['name'],
            'attrs' => $entry['attributes'], 'size' => $entry['size'], 'data_file_offset' => $entry['payload_offset'],
        ];
    }

    return array_replace($result, [
        'parse_status' => 'ok', 'resources' => $resources, 'type_count' => $typeCount,
        'resource_count' => count($resources), 'name_list_offset' => $names,
    ]);
}

function canonicalJson(mixed $value): string
{
    $normalize = static function (mixed $item) use (&$normalize): mixed {
        if (!is_array($item)) {
            return $item;
        }
        if (!array_is_list($item)) {
            ksort($item, SORT_STRING);
        }

        return array_map($normalize, $item);
    };

    return json_encode($normalize($value), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    if ($argc !== 2) {
        fwrite(STDERR, "usage: php tools/mac_resources/parse_rsrc.php PATH\n");
        exit(2);
    }
    try {
        $data = readFile($argv[1]);
        echo canonicalJson([...inspectResourceFork($data), 'path' => $argv[1], 'file_size' => strlen($data)]);
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
