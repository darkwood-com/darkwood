#!/usr/bin/env php
<?php

declare(strict_types=1);

use function Hellcats\Leyte\runLoader;
use function Hellcats\MacResources\writeFile;

require __DIR__.'/loader_harness.php';

function fixture(array $run): string
{
    return json_encode([
        'schema' => 1,
        // Preserve the provenance of the committed reference fixture.
        'generated_by' => 'tools/leyte/gen_loader_fixture.py',
        'source' => 'Leyte Gulf CODE 8 FUN_00000006 on tools/original/m68k_emu.py, data fork sources/leyte-gulf-1-0/Leyte Gulf overlay',
        'stopped' => $run['stopped'], 'base' => $run['base'], 'header' => bin2hex($run['header']),
        'image_size' => strlen($run['image']), 'image_sha256' => hash('sha256', $run['image']),
        'payload_ptr' => $run['payload_ptr'], 'payload_size' => strlen($run['payload']),
        'payload_sha256' => hash('sha256', $run['payload']), 'heap' => $run['heap'], 'files' => $run['files'],
    ], JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
}

if ($argc > 2 || ($argc === 2 && $argv[1] !== '--check')) {
    fwrite(STDERR, "Usage: php tools/leyte/gen_loader_fixture.php [--check]\n");
    exit(2);
}
try {
    $relative = 'godot/tests/leyte/port/fixtures/loader_image.json';
    $path = dirname(__DIR__, 2).'/'.$relative;
    $contents = fixture(runLoader());
    if ($argc === 2) {
        $same = is_file($path) && @file_get_contents($path) === $contents;
        printf("%s Leyte loader fixture: %s\n", $same ? 'PASS' : 'FAIL', $relative);
        exit($same ? 0 : 1);
    }
    if (!is_file($path) || @file_get_contents($path) !== $contents) {
        writeFile($path, $contents);
    }
    echo "wrote $relative\n";
} catch (RuntimeException|JsonException $error) {
    fwrite(STDERR, 'FAIL Leyte loader fixture: '.$error->getMessage()."\n");
    exit(1);
}
