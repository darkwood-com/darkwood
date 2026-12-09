#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace Fury\Mac;

use InvalidArgumentException;
use OutOfBoundsException;
use RuntimeException;
use Throwable;

const NODE_SIZE = 512;

function macRoman(string $bytes): string
{
    // Some iconv implementations reject DEL even though it maps to itself.
    $parts = explode("\x7f", $bytes);
    foreach ($parts as &$part) {
        $converted = iconv('MACINTOSH', 'UTF-8', $part);
        if ($converted === false) {
            throw new RuntimeException('Invalid Mac Roman text');
        }
        $part = $converted;
    }
    unset($part);

    return implode("\x7f", $parts);
}

function bytesAt(string $bytes, int $offset, int $length): string
{
    if ($offset < 0 || $length < 0 || $offset + $length > strlen($bytes)) {
        throw new RuntimeException(sprintf('Truncated data at offset 0x%x', $offset));
    }

    return substr($bytes, $offset, $length);
}

function u16(string $bytes, int $offset): int
{
    return unpack('n', bytesAt($bytes, $offset, 2))[1];
}

function u32(string $bytes, int $offset): int
{
    return unpack('N', bytesAt($bytes, $offset, 4))[1];
}

function readFile(string $path): string
{
    $bytes = @file_get_contents($path);
    if ($bytes === false) {
        throw new RuntimeException("Cannot read $path");
    }

    return $bytes;
}

function writeFile(string $path, string $contents): void
{
    if (is_link($path) || (file_exists($path) && !is_file($path))) {
        throw new RuntimeException("Unsafe output path $path");
    }
    $temporary = tempnam(dirname($path), '.fury-hfs-');
    if ($temporary === false) {
        throw new RuntimeException("Cannot stage $path");
    }
    try {
        $mode = is_file($path) ? fileperms($path) & 0777 : 0666 & ~umask();
        if (file_put_contents($temporary, $contents) !== strlen($contents)
            || !chmod($temporary, $mode) || !rename($temporary, $path)) {
            throw new RuntimeException("Cannot write $path");
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}

function readFork(string $image, string $record, int $extentOffset, int $diskOffset, int $blockSize, int $length, string $label): string
{
    $fork = '';
    for ($index = 0; $index < 3; $index++) {
        $offset = $extentOffset + $index * 4;
        $first = u16($record, $offset);
        $count = u16($record, $offset + 2);
        if ($count !== 0) {
            $fork .= bytesAt($image, $diskOffset + $first * $blockSize, $count * $blockSize);
        }
    }
    if (strlen($fork) < $length) {
        throw new RuntimeException("$label: fork needs the extents-overflow file (".strlen($fork)." < $length bytes)");
    }

    return substr($fork, 0, $length);
}

/** @return list<array{path: string, type: string, creator: string, data: string, rsrc: string}> */
function readVolume(string $image): array
{
    $mdb = bytesAt($image, 0x400, 0x200);
    if (substr($mdb, 0, 2) !== 'BD') {
        throw new InvalidArgumentException("not an HFS volume (no 'BD' signature at 0x400)");
    }
    $blockSize = u32($mdb, 0x14);
    if ($blockSize < 512 || $blockSize % 512 !== 0) {
        throw new RuntimeException('Invalid HFS allocation block size');
    }
    $diskOffset = u16($mdb, 0x1C) * 512;
    $catalog = readFork($image, $mdb, 0x96, $diskOffset, $blockSize, u32($mdb, 0x92), 'catalog');
    $node = u32($catalog, 24);
    $folders = $records = $visited = [];
    while ($node !== 0) {
        if (isset($visited[$node])) {
            throw new RuntimeException('Cycle in HFS catalog leaf nodes');
        }
        $visited[$node] = true;
        $raw = bytesAt($catalog, $node * NODE_SIZE, NODE_SIZE);
        $count = u16($raw, 10);
        if ($count > intdiv(NODE_SIZE - 14, 2)) {
            throw new RuntimeException('Invalid HFS catalog record count');
        }
        for ($index = 1; $index <= $count; $index++) {
            $offset = u16($raw, NODE_SIZE - 2 * $index);
            $keyLength = ord(bytesAt($raw, $offset, 1));
            $parent = u32($raw, $offset + 2);
            $name = macRoman(bytesAt($raw, $offset + 7, ord(bytesAt($raw, $offset + 6, 1))));
            $dataOffset = $offset + 1 + $keyLength;
            $dataOffset += $dataOffset & 1;
            $kind = ord(bytesAt($raw, $dataOffset, 1));
            if ($kind === 1) {
                $folders[u32($raw, $dataOffset + 6)] = [$parent, $name];
            } elseif ($kind === 2) {
                $records[] = [$parent, $name, bytesAt($raw, $dataOffset, 102)];
            }
        }
        $node = u32($raw, 0);
    }

    $files = [];
    foreach ($records as [$parent, $name, $record]) {
        $parts = [$name];
        $visited = [];
        while (isset($folders[$parent])) {
            if (isset($visited[$parent])) {
                throw new RuntimeException('Cycle in HFS parent directory records');
            }
            $visited[$parent] = true;
            [$parent, $segment] = $folders[$parent];
            $parts[] = $segment;
        }
        $path = implode(':', array_reverse($parts));
        $files[] = [
            'path' => $path,
            'type' => macRoman(bytesAt($record, 4, 4)),
            'creator' => macRoman(bytesAt($record, 8, 4)),
            'data' => readFork($image, $record, 74, $diskOffset, $blockSize, u32($record, 26), "$path data"),
            'rsrc' => readFork($image, $record, 86, $diskOffset, $blockSize, u32($record, 36), "$path rsrc"),
        ];
    }
    usort($files, static fn (array $a, array $b): int => strcmp($a['path'], $b['path']));

    return $files;
}

function find(string $image, string $path): array
{
    foreach (readVolume(readFile($image)) as $file) {
        if ($file['path'] === $path) {
            return $file;
        }
    }

    throw new OutOfBoundsException("$path is not on $image");
}

function describe(array $file): array
{
    return [
        'path' => $file['path'], 'type' => $file['type'], 'creator' => $file['creator'],
        'data_size' => strlen($file['data']), 'data_sha256' => hash('sha256', $file['data']),
        'rsrc_size' => strlen($file['rsrc']), 'rsrc_sha256' => hash('sha256', $file['rsrc']),
    ];
}

function extractTo(array $files, string $target): void
{
    if (!is_dir($target) && !mkdir($target, 0755, true) && !is_dir($target)) {
        throw new RuntimeException("Cannot create $target");
    }
    $root = realpath($target);
    if ($root === false) {
        throw new RuntimeException("Cannot resolve $target");
    }
    $paths = [];
    foreach ($files as $file) {
        // Classic HFS names can contain a literal slash. The Fury extractor has
        // always represented it as a directory component in the unpacked tree.
        $relative = str_replace(':', '/', $file['path']);
        $parts = explode('/', $relative);
        foreach ($parts as $part) {
            if ($part === '' || $part === '.' || $part === '..' || str_contains($part, "\0")) {
                throw new RuntimeException('HFS path cannot be safely extracted: '.$file['path']);
            }
        }
        if (isset($paths[$relative])) {
            throw new RuntimeException('HFS paths collide after normalizing separators: '.$file['path']);
        }
        $paths[$relative] = [$file, $parts];
    }
    foreach ($paths as [$file, $parts]) {
        $name = array_pop($parts);
        $directory = $root;
        foreach ($parts as $part) {
            $directory .= '/'.$part;
            if (is_link($directory) || (!is_dir($directory) && !mkdir($directory, 0755) && !is_dir($directory))) {
                throw new RuntimeException("Unsafe extraction directory $directory");
            }
        }
        foreach (['data', 'rsrc'] as $fork) {
            $destination = "$directory/$name.$fork";
            writeFile($destination, $file[$fork]);
        }
    }
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        $command = $argv[1] ?? '';
        if ($command === '--help' || $command === '-h') {
            echo "Usage: php hfs.php list IMAGE | extract IMAGE --out DIR | forks IMAGE HFS_PATH\n";
            exit(0);
        }
        if ($command === 'forks' && $argc === 4) {
            $file = find($argv[2], $argv[3]);
            $file['data'] = base64_encode($file['data']);
            $file['rsrc'] = base64_encode($file['rsrc']);
            echo json_encode($file, JSON_THROW_ON_ERROR)."\n";
            exit(0);
        }
        $image = $target = null;
        if ($command === 'list' && $argc === 3) {
            $image = $argv[2];
        } elseif ($command === 'extract') {
            for ($index = 2; $index < $argc; $index++) {
                $argument = $argv[$index];
                if ($argument === '-o' || $argument === '--out') {
                    $target = $argv[++$index] ?? '';
                } elseif (str_starts_with($argument, '--out=')) {
                    $target = substr($argument, 6);
                } elseif ($image === null && !str_starts_with($argument, '-')) {
                    $image = $argument;
                } else {
                    throw new InvalidArgumentException("Unexpected argument: $argument");
                }
            }
        }
        if ($image === null || ($command === 'extract' && ($target === null || $target === ''))) {
            throw new InvalidArgumentException('Usage: php hfs.php list IMAGE | extract IMAGE --out DIR');
        }
        $files = readVolume(readFile($image));
        if ($command === 'extract') {
            extractTo($files, $target);
        }
        $json = json_encode(array_map(describe(...), $files), JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        echo preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json)."\n";
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(match (true) {
            $error instanceof OutOfBoundsException => 3,
            $error instanceof InvalidArgumentException => 2,
            default => 1,
        });
    }
}
