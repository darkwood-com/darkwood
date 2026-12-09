#!/usr/bin/env php
<?php

declare(strict_types=1);

use function Fury\Mac\describe;
use function Fury\Mac\extractTo;
use function Fury\Mac\macAttribute;
use function Fury\Mac\macRoman;
use function Fury\Mac\nativeResourceFork;
use function Fury\Mac\readResourceFile;
use function Fury\Mac\readResourceJson;
use function Fury\Mac\readVolume;
use function Fury\Mac\u32;
use function Fury\Mac\writeFile;
use function Fury\Tools\absolutePath;
use function Fury\Tools\makeDirectory;
use function Fury\Tools\options;
use function Fury\Tools\removeDirectory;
use function Fury\Tools\runProcess;
use function Fury\Tools\temporaryDirectory;

require_once __DIR__.'/cli.php';
require_once __DIR__.'/mac/hfs.php';
require_once __DIR__.'/mac/file_forks.php';
require_once __DIR__.'/mac/resource_report.php';

const KNOWN_ARCHIVES = [
    'furyofthefurries.zip' => ['d9ae29327832e133a499719ced9cbae24895e937',
        'macintoshrepository.org/4057 (download id 6323): Version 1.0, Version 1.1 + Manual + Package scans'],
    'FuryoftheFurries_demo.sit' => ['3b163f6878b3c8e3efeb69219d00ef56b2305962',
        'macintoshrepository.org/4057 (download id 48571): demo'],
    'mac-fury1.img' => ['e6981908c581469c3f4b43788c92e6a91633c1cf',
        'archive.org/details/mac-fury: retail floppy 1 of 3, flux dump (FluxEngine, Greaseweazle), dated 1994-08-18'],
    'mac-fury2.img' => ['f4dccf57872698c1eb8f027d2e755eede154c232',
        'archive.org/details/mac-fury: retail floppy 2 of 3, flux dump (FluxEngine, Greaseweazle), dated 1994-08-18'],
    'mac-fury3.img' => ['880b105c8105c1ba9985509aa8f1fe70ee070f93',
        'archive.org/details/mac-fury: retail floppy 3 of 3, flux dump (FluxEngine, Greaseweazle), dated 1994-08-18'],
];
const ARCHIVE_TYPES = ['zip', 'sit', 'sea', 'hqx', 'cpt', 'bin', 'lha', 'lzh', 'gz', 'tar', '7z', 'rar'];
const DISK_TYPES = ['dsk', 'img', 'image', 'hfs', 'toast', 'iso', 'cdr'];

function ingestJson(array $contents, bool $unicode = false): string
{
    $json = json_encode($contents, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR | ($unicode ? JSON_UNESCAPED_UNICODE : 0));

    return preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json)."\n";
}

function archiveManifest(string $originals): array
{
    $files = [];
    foreach (new FilesystemIterator($originals) as $entry) {
        $name = $entry->getFilename();
        if ($entry->isFile() && !str_starts_with($name, '.') && $name !== 'README.md') {
            $files[$name] = $entry->getPathname();
        }
    }
    if ($files === []) {
        throw new RuntimeException("No originals in $originals: see sources/README.md");
    }
    ksort($files, SORT_STRING);
    $manifest = [];
    foreach ($files as $name => $path) {
        $size = filesize($path);
        $sha1 = hash_file('sha1', $path);
        $sha256 = hash_file('sha256', $path);
        if ($size === false || $sha1 === false || $sha256 === false) {
            throw new RuntimeException("Cannot hash original: $path");
        }
        $known = KNOWN_ARCHIVES[$name] ?? null;
        $check = $known === null ? null : ($known[0] === $sha1 ? 'match' : 'MISMATCH');
        $manifest[] = [
            'file' => (string) $name, 'size' => $size, 'sha1' => $sha1, 'sha256' => $sha256, 'published_sha1_check' => $check,
            'provenance' => $known[1] ?? 'UNKNOWN: record it in docs/research/SOURCES.md',
        ];
        printf("%s: %d B sha256 %s… published SHA-1 %s\n", $name, $size, substr($sha256, 0, 16), $check ?? 'None');
    }

    return [$files, $manifest];
}

function compareIngestPaths(string $left, string $right): int
{
    $parts = explode('/', $right);
    foreach (explode('/', $left) as $index => $component) {
        if (!isset($parts[$index])) {
            return 1;
        }
        $comparison = strcmp($component, $parts[$index]);
        if ($comparison !== 0) {
            return $comparison;
        }
    }

    return substr_count($left, '/') <=> substr_count($right, '/');
}

function ingestTreeFiles(string $root): array
{
    $files = [];
    $iterator = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($iterator as $entry) {
        if ($entry->isFile() && !$entry->isLink()) {
            $files[] = $entry->getPathname();
        }
    }
    usort($files, compareIngestPaths(...));

    return $files;
}

function unpackClassicArchive(string $unar, string $archive, string $destination): bool
{
    makeDirectory($destination);
    [$exit, $log] = runProcess([$unar, '-q', '-forks', 'fork', '-no-directory', '-force-overwrite', '-o', $destination, $archive]);
    if ($exit !== 0) {
        printf("  unar failed on %s: %s\n", basename($archive), mb_substr(trim($log), 0, 300));
    }

    return $exit === 0;
}

function unpackClassicDisk(string $image, string $destination): void
{
    $disk = readResourceFile($image);
    // Disk Copy 4.2 starts the HFS volume after its 84-byte header.
    if (strlen($disk) > 84 && substr($disk, 0x52, 2) === "\x01\x00" && ord($disk[0]) < 64) {
        $declared = u32($disk, 0x40);
        if ($declared > strlen($disk) - 84) {
            throw new RuntimeException('Truncated Disk Copy volume: '.$image);
        }
        $disk = substr($disk, 84, $declared);
        makeDirectory($destination);
        $image = preg_replace('/\.[^\/.]+$/D', '.volume', $destination);
        writeFile($image, $disk);
    }

    try {
        $files = readVolume($disk);
        extractTo($files, $destination);
        writeFile("$destination/hfs.json", ingestJson(array_map(describe(...), $files)));
    } catch (RuntimeException|InvalidArgumentException $error) {
        printf("  hfs.php could not read %s: %s\n", basename($image), mb_substr($error->getMessage(), -300));
    }
}

/** Reassemble the ordered Compact Pro volume payloads behind a volume-one header. */
function joinCompactPro(string $unpacked): array
{
    $sets = [];
    foreach (ingestTreeFiles($unpacked) as $file) {
        $name = basename($file);
        if (!preg_match('/^(.+?)\.sea(?:\.#[^\/]+)?\.data$/D', $name, $match)) {
            continue;
        }
        $header = file_get_contents($file, length: 4);
        if ($header === false || strlen($header) !== 4 || $header[0] !== "\x01" || substr($header, 2) !== 'ld') {
            continue;
        }
        $sets[dirname($file, 3)][$match[1]][ord($header[1])] = $file;
    }
    uksort($sets, compareIngestPaths(...));
    $joined = [];
    foreach ($sets as $directory => $installers) {
        ksort($installers, SORT_STRING);
        foreach ($installers as $name => $parts) {
            ksort($parts, SORT_NUMERIC);
            if (count($parts) < 2 || array_keys($parts) !== range(1, count($parts))) {
                continue;
            }
            $segments = array_values(array_map(readResourceFile(...), $parts));
            $last = array_pop($segments);
            if (strlen($last) < 8) {
                continue;
            }
            $offset = u32($last, 4);
            if ($offset < 8 || $offset > strlen($last)) {
                continue;
            }
            $payload = implode('', array_map(static fn (string $segment): string => substr($segment, 8), $segments))
                .substr($last, 8, $offset - 8);
            $result = "$directory/$name.joined.cpt";
            writeFile($result, "\x01\x01ld".pack('N', 8 + strlen($payload)).$payload.substr($last, $offset));
            printf("  joined %d Compact Pro segments -> %s\n", count($parts), substr($result, strlen($unpacked) + 1));
            $joined[] = $result;
        }
    }

    return $joined;
}

function unpackArchiveTree(string $unar, array $originals, string $unpacked): void
{
    $queue = [];
    $seen = [];
    $enqueue = static function (string $archive, string $destination) use (&$queue, &$seen): void {
        $identity = realpath($archive) ?: $archive;
        if (!isset($seen[$identity])) {
            $queue[] = [$archive, $destination];
            $seen[$identity] = true;
        }
    };
    foreach ($originals as $name => $path) {
        $extension = strtolower(pathinfo((string) $name, PATHINFO_EXTENSION));
        if (in_array($extension, ARCHIVE_TYPES, true)) {
            $enqueue($path, "$unpacked/$name");
        } elseif (in_array($extension, DISK_TYPES, true)) {
            unpackClassicDisk($path, "$unpacked/$name");
        }
    }
    $processed = 0;
    $joined = false;
    while (true) {
        while ($processed < count($queue)) {
            [$archive, $destination] = $queue[$processed++];
            if (!unpackClassicArchive($unar, $archive, $destination)) {
                continue;
            }
            foreach (ingestTreeFiles($destination) as $file) {
                $identity = realpath($file) ?: $file;
                if (isset($seen[$identity])) {
                    continue;
                }
                $extension = strtolower(pathinfo($file, PATHINFO_EXTENSION));
                if (in_array($extension, ARCHIVE_TYPES, true) && ($extension !== 'bin' || filesize($file) >= 128)) {
                    $enqueue($file, $file.'.unpacked');
                } elseif (in_array($extension, DISK_TYPES, true)) {
                    $seen[$identity] = true;
                    unpackClassicDisk($file, $file.'.unpacked');
                }
            }
        }
        if ($joined) {
            break;
        }
        $joined = true;
        foreach (joinCompactPro($unpacked) as $archive) {
            $enqueue($archive, $archive.'.unpacked');
        }
    }
}

function finderInformation(string $path): ?array
{
    $bytes = macAttribute($path, 'com.apple.FinderInfo');
    if ($bytes === null || strlen($bytes) < 8 || substr($bytes, 0, 8) === str_repeat("\0", 8)) {
        return null;
    }

    return ['type' => macRoman(substr($bytes, 0, 4)), 'creator' => macRoman(substr($bytes, 4, 4))];
}

function unpackedInventory(string $unpacked): array
{
    $files = ingestTreeFiles($unpacked);
    $catalog = [];
    foreach ($files as $file) {
        if (basename($file) === 'hfs.json') {
            foreach (readResourceJson($file) as $entry) {
                $catalog[dirname($file).'/'.str_replace(':', '/', $entry['path'])] = $entry;
            }
        }
    }

    $inventory = [];
    $prefix = strlen($unpacked) + 1;
    foreach ($files as $file) {
        $extension = pathinfo($file, PATHINFO_EXTENSION);
        if ($extension === 'volume' || basename($file) === 'hfs.json') {
            continue;
        }
        $stem = substr($file, 0, -(strlen($extension) + 1));
        if (in_array($extension, ['data', 'rsrc'], true) && isset($catalog[$stem])) {
            if ($extension === 'rsrc') {
                continue;
            }
            $entry = $catalog[$stem];
            $inventory[] = ['path' => substr($stem, $prefix), 'finder' => ['type' => $entry['type'], 'creator' => $entry['creator']],
                'data_size' => $entry['data_size'], 'data_sha256' => $entry['data_sha256'], 'rsrc_size' => $entry['rsrc_size'],
                'rsrc_sha256' => $entry['rsrc_size'] > 0 ? $entry['rsrc_sha256'] : null, 'forks' => 'hfs.php (.data / .rsrc)'];
            continue;
        }
        $data = readResourceFile($file);
        $resource = nativeResourceFork($file);
        $inventory[] = ['path' => substr($file, $prefix), 'finder' => finderInformation($file),
            'data_size' => strlen($data), 'data_sha256' => hash('sha256', $data), 'rsrc_size' => strlen($resource),
            'rsrc_sha256' => $resource !== '' ? hash('sha256', $resource) : null];
    }

    return $inventory;
}

function replaceIngestTree(string $stage, string $output): void
{
    $unpacked = "$output/unpacked";
    $manifest = "$output/manifest.json";
    if (is_link($unpacked) || is_link($manifest)
        || (file_exists($unpacked) && !is_dir($unpacked)) || (file_exists($manifest) && !is_file($manifest))) {
        throw new RuntimeException("Refusing to replace nonstandard ingest paths in $output");
    }
    $previous = "$stage/previous";
    $exists = is_dir($unpacked);
    if ($exists && !rename($unpacked, $previous)) {
        throw new RuntimeException("Cannot move existing $unpacked");
    }
    $installed = rename("$stage/unpacked", $unpacked);
    if ($installed && rename("$stage/manifest.json", $manifest)) {
        return;
    }
    if ($installed && !rename($unpacked, "$stage/unpacked")) {
        throw new RuntimeException("Cannot roll back $unpacked; previous unpacked data is in $previous");
    }
    if ($exists && !rename($previous, $unpacked)) {
        throw new RuntimeException("Cannot restore $unpacked from $previous");
    }
    throw new RuntimeException("Cannot install ingest outputs in $output");
}

try {
    $root = dirname(__DIR__);
    $options = options(array_slice($argv, 1), [], ['originals', 'out']);
    if (isset($options['help'])) {
        echo "Usage: php tools/ingest.php [--originals DIR] [--out DIR]\n";
        exit(0);
    }
    $originals = realpath(absolutePath($options['originals'] ?? "$root/sources/originals"));
    if ($originals === false || !is_dir($originals)) {
        throw new RuntimeException('Originals directory not found; see sources/README.md');
    }
    $output = absolutePath($options['out'] ?? "$root/sources");
    $parent = $output;
    while (!is_dir($parent) && dirname($parent) !== $parent) {
        $parent = dirname($parent);
    }
    if (str_starts_with(realpath($parent).'/', $originals.'/')) {
        throw new RuntimeException('Select an output directory outside the originals');
    }
    makeDirectory($output);
    $output = realpath($output);
    if ($output === $originals || str_starts_with($output.'/', $originals.'/')
        || str_starts_with($originals.'/', "$output/unpacked/")) {
        throw new RuntimeException('Select an output directory that keeps the originals outside the ingest outputs');
    }
    $unar = null;
    foreach (explode(PATH_SEPARATOR, getenv('PATH') ?: '') as $directory) {
        if ($directory !== '' && is_executable("$directory/unar")) {
            $unar = "$directory/unar";
            break;
        }
    }
    if ($unar === null) {
        throw new RuntimeException('unar is not on PATH: run inside nix-shell');
    }
    $lock = fopen("$output/.fury-ingest.lock", 'c');
    if ($lock === false) {
        throw new RuntimeException('Cannot open ingest lock');
    }
    try {
        if (!flock($lock, LOCK_EX)) {
            throw new RuntimeException('Cannot lock ingest output');
        }
        [$files, $manifest] = archiveManifest($originals);
        $stage = temporaryDirectory($output, '.fury-ingest-');
        try {
            makeDirectory("$stage/unpacked");
            unpackArchiveTree($unar, $files, "$stage/unpacked");
            $inventory = unpackedInventory("$stage/unpacked");
            writeFile("$stage/unpacked/inventory.json", ingestJson($inventory, unicode: true));
            writeFile("$stage/manifest.json", ingestJson($manifest));
            replaceIngestTree($stage, $output);
            removeDirectory("$stage/previous");
        } finally {
            if (!is_dir("$stage/previous")) {
                removeDirectory($stage);
            }
        }
    } finally {
        fclose($lock);
    }

    $apps = array_filter($inventory, static fn (array $entry): bool => ($entry['finder']['type'] ?? null) === 'APPL');
    printf("%d files unpacked, %d applications:\n", count($inventory), count($apps));
    foreach ($apps as $app) {
        printf("  %s  %s  data %d rsrc %d\n", $app['path'], $app['finder']['creator'], $app['data_size'], $app['rsrc_size']);
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
