#!/usr/bin/env php
<?php

declare(strict_types=1);

use Symfony\Component\Process\Process;

require dirname(__DIR__) . '/vendor/autoload.php';

function renderPreview(string $pdf): string
{
    $destination = dirname($pdf) . '/pdf-preview';
    $temporary = sys_get_temp_dir() . '/slide-preview-' . bin2hex(random_bytes(12));
    if (!mkdir($temporary, 0700)) {
        throw new RuntimeException('Cannot create a preview workspace.');
    }
    try {
        $render = new Process([
            'pdftoppm', '-png', '-scale-to-x', '1440', '-scale-to-y', '-1', $pdf, "$temporary/page",
        ], timeout: 300);
        $render->mustRun();
        $pages = glob("$temporary/page-*.png");
        if ($pages === false || $pages === []) {
            throw new RuntimeException('No PDF pages were rendered.');
        }
        natsort($pages);

        $columns = 4;
        $tileWidth = 368;
        $tileHeight = 253;
        $sheet = imagecreatetruecolor($columns * $tileWidth, (int) ceil(count($pages) / $columns) * $tileHeight);
        imagefill($sheet, 0, 0, 0xffffff);
        foreach (array_values($pages) as $index => $page) {
            $image = imagecreatefrompng($page);
            if ($image === false) {
                throw new RuntimeException('Cannot open a rendered page.');
            }
            $width = imagesx($image);
            $height = imagesy($image);
            $scale = min(360 / $width, 225 / $height, 1);
            $x = ($index % $columns) * $tileWidth;
            $y = intdiv($index, $columns) * $tileHeight;
            if (!imagecopyresampled($sheet, $image, $x, $y, 0, 0,
                max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), $width, $height)) {
                throw new RuntimeException('Cannot add a page to the contact sheet.');
            }
            imagestring($sheet, 2, $x + 8, $y + 229, (string) ($index + 1), 0x000000);
        }
        if (!imagepng($sheet, "$temporary/contact-sheet.png")) {
            throw new RuntimeException('Cannot save the contact sheet.');
        }

        if (!is_dir($destination) && !mkdir($destination) && !is_dir($destination)) {
            throw new RuntimeException('Cannot create the preview directory.');
        }
        foreach (array_values($pages) as $index => $page) {
            if (!copy($page, sprintf('%s/page-%02d.png', $destination, $index + 1))) {
                throw new RuntimeException('Cannot write the rendered page.');
            }
        }
        if (!copy("$temporary/contact-sheet.png", "$destination/contact-sheet.png")) {
            throw new RuntimeException('Cannot publish the contact sheet.');
        }

        return "$destination/contact-sheet.png";
    } finally {
        foreach (new FilesystemIterator($temporary) as $file) {
            unlink($file->getPathname());
        }
        rmdir($temporary);
    }
}

try {
    if ($argc !== 2 || !is_file($argv[1])) {
        throw new InvalidArgumentException('Usage: php bin/publication-preview.php <document.pdf>');
    }
    echo renderPreview(realpath($argv[1])), PHP_EOL;
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . PHP_EOL);
    exit(1);
}
