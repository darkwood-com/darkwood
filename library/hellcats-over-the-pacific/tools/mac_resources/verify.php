#!/usr/bin/env php
<?php

declare(strict_types=1);

require_once __DIR__.'/hfs.php';

use function Hellcats\MacResources\readFile;

/** Sort JSON object keys recursively while preserving list order and JSON types. */
function canonicalize(mixed $value): mixed
{
    if (is_object($value)) {
        $fields = get_object_vars($value);
        ksort($fields, SORT_STRING);

        return (object) array_map(canonicalize(...), $fields);
    }
    if (is_array($value)) {
        return array_map(canonicalize(...), $value);
    }

    return $value;
}

function readInventory(string $file): object
{
    $document = json_decode(readFile($file), flags: JSON_THROW_ON_ERROR);
    if (!is_object($document) || !is_array($document->entries ?? null)) {
        throw new RuntimeException("Invalid inventory $file");
    }

    return $document;
}

try {
    if (($argv[1] ?? '') === '--help') {
        echo "Usage: php tools/mac_resources/verify.php INVENTORY [--compare INVENTORY]\n";
        exit(0);
    }
    if ($argc !== 2 && ($argc !== 4 || $argv[2] !== '--compare')) {
        fwrite(STDERR, "Usage: php tools/mac_resources/verify.php INVENTORY [--compare INVENTORY]\n");
        exit(2);
    }
    $path = $argv[1];
    if (!is_file($path)) {
        fwrite(STDERR, "missing $path\n");
        exit(1);
    }
    $inventory = readInventory($path);
    $errors = [];
    foreach ($inventory->entries as $entry) {
        foreach (['data', 'rsrc'] as $fork) {
            $relative = $entry->{$fork.'_file'} ?? null;
            if ($relative === null || $relative === '') {
                continue;
            }
            $file = dirname($path).'/'.$relative;
            if (!is_file($file)) {
                $errors[] = 'missing file for '.($entry->path ?? 'None').": $relative";
                continue;
            }
            $expected = $entry->{$fork.'_sha256'} ?? null;
            $actual = hash_file('sha256', $file);
            if ($actual === false) {
                $errors[] = "cannot hash $relative";
            } elseif ($expected !== null && $expected !== '' && $expected !== $actual) {
                $errors[] = "hash mismatch $relative: expected $expected actual $actual";
            }
            $expected = $entry->{$fork.'_size'} ?? 'None';
            $actual = filesize($file);
            if ($expected !== $actual) {
                $errors[] = "size mismatch $relative: inventory $expected file $actual";
            }
        }
    }
    if ($argc === 4) {
        $other = readInventory($argv[3]);
        if (json_encode(canonicalize($inventory), JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)
            !== json_encode(canonicalize($other), JSON_PRESERVE_ZERO_FRACTION | JSON_THROW_ON_ERROR)) {
            $errors[] = "inventories differ: $path vs {$argv[3]}";
        }
    }
    if ($errors !== []) {
        echo "FAIL\n";
        foreach ($errors as $error) {
            echo " - $error\n";
        }
        exit(1);
    }
    echo "PASS $path\n";
} catch (RuntimeException|JsonException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
