#!/usr/bin/env php
<?php

declare(strict_types=1);

function removeBackground(string $source, string $destination): void
{
    $temporary = tempnam(dirname($destination), '.rembg-');
    if ($temporary === false) {
        throw new RuntimeException('Could not create a temporary output file.');
    }

    try {
        $process = proc_open(['rembg', 'i', '-m', 'u2net', $source, $temporary], [STDIN, STDOUT, STDERR], $pipes);
        if ($process === false || proc_close($process) !== 0) {
            throw new RuntimeException('rembg could not remove the background.');
        }
        if (file_get_contents($temporary, length: 8) !== "\x89PNG\r\n\x1a\n") {
            throw new RuntimeException('rembg did not produce a PNG image.');
        }
        if (!chmod($temporary, 0666 & ~umask()) || !rename($temporary, $destination)) {
            throw new RuntimeException('Could not save the final image.');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}

$input = 'images';
$output = 'images-removed-background';
if (!is_dir($input)) {
    fwrite(STDERR, "Input directory '$input' was not found. Run the command from the Card directory.\n");
    exit(1);
}
if (!is_dir($output) && !mkdir($output, 0777, true) && !is_dir($output)) {
    fwrite(STDERR, "Could not create output directory '$output'.\n");
    exit(1);
}

echo "Removing backgrounds from images in '$input'...\n";
echo "Output will be saved to '$output'...\n";
echo str_repeat('-', 50), "\n";

$failed = false;
$formats = ['jpg', 'jpeg', 'png', 'bmp', 'webp', 'tiff'];
foreach (new DirectoryIterator($input) as $file) {
    if (!$file->isFile() || !in_array(strtolower($file->getExtension()), $formats, true)) {
        continue;
    }

    $filename = $file->getFilename();
    $result = $file->getBasename('.'.$file->getExtension()).'_no_bg.png';
    echo "Processing: $filename\n";

    try {
        removeBackground($file->getPathname(), $output.'/'.$result);
        echo "✓ Saved: $result\n";
    } catch (RuntimeException $exception) {
        fwrite(STDERR, "✗ Error processing $filename: {$exception->getMessage()}\n");
        $failed = true;
    }
}

echo str_repeat('-', 50), "\n";
echo $failed ? "Background removal finished with errors.\n" : "Background removal complete!\n";
exit($failed ? 1 : 0);
