#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Support\PublicationPdf;
use Illuminate\Filesystem\Filesystem;

require __DIR__.'/pdf-checks.php';

try {
    $root = realpath($argv[1] ?? dirname(__DIR__, 2).'/storage/app/catalogue');
    requirePdfCheck($root !== false && is_dir($root), 'The catalogue proof directory does not exist');
    $slugs = ['symfony-ai-in-action', 'holding-the-core-security-engineering-through-darkwaar40-breach'];
    $output = $root.'/ending-proofs.pdf';
    $temporary = $root.'/.ending-proofs-'.bin2hex(random_bytes(6));
    requirePdfCheck(mkdir($temporary, 0700), 'Cannot stage catalogue proofs');
    try {
        foreach ($slugs as $index => $slug) {
            $page = sprintf('%s/page-%03d.pdf', $temporary, $index + 1);
            requirePdfCheck(copy("$root/ending-$slug.pdf", $page), "Missing source proof for $slug");
        }
        PublicationPdf::merge($temporary, $output, count($slugs));
    } finally {
        (new Filesystem)->deleteDirectory($temporary);
    }
    checkPdfFooters($output, count($slugs), checkBounds: true);

    $document = PublicationPdf::inspect($output);
    $objects = $document->qpdf[1];
    $closingPage = PublicationPdf::value($objects, $document->pages[1]->object);
    $found = false;
    foreach (PublicationPdf::value($objects, $closingPage->{'/Annots'} ?? []) as $reference) {
        $link = PublicationPdf::value($objects, $reference);
        $action = PublicationPdf::value($objects, $link->{'/A'} ?? null);
        $found = $found || ($action->{'/URI'} ?? null) === 'u:https://darkwaar.com/games/01a16e69-3593-7df1-b460-e25c4912eae1';
        if (isset($link->{'/Rect'})) {
            [$x1, $y1, $x2, $y2] = PublicationPdf::value($objects, $link->{'/Rect'});
            requirePdfCheck($x1 >= 0 && $x1 <= $x2 && $x2 <= 1920 && $y1 >= 0 && $y1 <= $y2 && $y2 <= 1080, 'Link annotation outside the page');
        }
    }
    requirePdfCheck($found, 'Missing the Darkwaar game link');

    $rows = [];
    foreach ($document->pages as $index => $page) {
        $sizes = array_map(static fn (stdClass $image): array => [$image->width, $image->height], $page->images);
        requirePdfCheck(count($sizes) >= 2 && in_array([640, 640], $sizes, true), 'Expected closing slide images missing');
        $rows[] = ['slug' => $slugs[$index], 'pages' => 1, 'images' => count($sizes), 'image_sizes' => $sizes];
        $number = (string) ($index + 1);
        $preview = sprintf('%s/ending-proof-%02d', $root, $index + 1);
        PublicationPdf::run(['pdftoppm', '-f', $number, '-l', $number, '-r', '54', '-png', '-singlefile', $output, $preview]);
    }
    $report = [
        'file' => $output, 'pages' => count($rows), 'width_pt' => 1920, 'height_pt' => 1080,
        'sha256' => hash_file('sha256', $output), 'excerpts_only' => true, 'presentations' => $rows,
    ];
    requirePdfCheck(file_put_contents($root.'/pdf-validation.json', json_encode($report, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT)."\n") !== false, 'Cannot write catalogue validation report');
    echo "Two closing PDF proofs: one page each, embedded fonts, 16:9, images and footers preserved, no text outside page\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");
    exit(1);
}
