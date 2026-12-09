#!/usr/bin/env php
<?php

declare(strict_types=1);

use function Hellcats\MacResources\find;
use function Hellcats\MacResources\writeFile;

require dirname(__DIR__).'/mac_resources/hfs.php';

$root = dirname(__DIR__, 2);
$targets = ['sources/leyte-gulf-1-0/Leyte Gulf overlay', 'godot/assets/leyte-gulf-1.0/data_fork.bin'];
$sha256 = '110906ae003abe1679713a60e48deb8391d1b2663c1dcfa0f6415cf54c844944';

if ($argc === 2 && $argv[1] === '--help') {
    echo "Usage: php tools/leyte/extract_overlay.php [--check]\n";
    exit(0);
}
if ($argc > 2 || ($argc === 2 && $argv[1] !== '--check')) {
    fwrite(STDERR, "Usage: php tools/leyte/extract_overlay.php [--check]\n");
    exit(2);
}
try {
    $data = find($root.'/sources/mac-os-9/LeyteGulf.dsk', 'Leyte Gulf:Leyte Gulf')['data'];
    if (hash('sha256', $data) !== $sha256) {
        throw new RuntimeException("the disk's data fork is not the recorded one");
    }
    foreach ($targets as $target) {
        $path = $root.'/'.$target;
        if ($argc === 2) {
            if (!is_file($path) || @file_get_contents($path) !== $data) {
                throw new RuntimeException("$target missing or not the data fork");
            }
        } elseif (!is_file($path) || @file_get_contents($path) !== $data) {
            writeFile($path, $data);
        }
    }
    if ($argc === 2) {
        printf("PASS Leyte overlay: %d bytes, sha256 %s\n", strlen($data), substr($sha256, 0, 12));
    } else {
        printf("wrote %s and %s (%d bytes)\n", $targets[0], $targets[1], strlen($data));
    }
} catch (RuntimeException|OutOfBoundsException|InvalidArgumentException $error) {
    printf("FAIL Leyte overlay: %s\n", $error->getMessage());
    exit(1);
}
