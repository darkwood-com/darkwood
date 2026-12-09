<?php

declare(strict_types=1);

use App\Support\PublicationPdf;

require_once dirname(__DIR__, 2).'/vendor/autoload.php';

function requirePdfCheck(bool $valid, string $message): void
{
    if (! $valid) {
        throw new RuntimeException($message);
    }
}

function checkPdfFooters(string $path, int $count, bool $checkBounds = false): void
{
    $xml = PublicationPdf::run(['mutool', 'draw', '-q', '-F', 'stext', $path]);
    $document = new DOMDocument;
    requirePdfCheck($document->loadXML($xml, LIBXML_NONET), 'Cannot read PDF text geometry');
    $xpath = new DOMXPath($document);
    $pages = $xpath->query('/document/page');
    requirePdfCheck($pages->length === $count, 'Unexpected PDF page count');
    foreach ($pages as $index => $page) {
        $number = $index + 1;
        requirePdfCheck((float) $page->getAttribute('width') === 1920.0 && (float) $page->getAttribute('height') === 1080.0, "Page $number has unexpected dimensions");
        $left = $right = false;
        foreach ($xpath->query('.//char', $page) as $glyph) {
            $quad = array_map('floatval', preg_split('/\s+/', trim($glyph->getAttribute('quad'))));
            requirePdfCheck(count($quad) === 8, "Page $number has invalid text geometry");
            [$x1, $y1, $x2, $y2, $x3, $y3, $x4, $y4] = $quad;
            $x = min($x1, $x2, $x3, $x4);
            $top = min($y1, $y2, $y3, $y4);
            if ($checkBounds) {
                requirePdfCheck($x >= -1 && max($x1, $x2, $x3, $x4) <= 1921 && $top >= -1 && max($y1, $y2, $y3, $y4) <= 1081, "Page $number has text outside its bounds");
            }
            if ($top <= 970 || trim($glyph->getAttribute('c')) === '') {
                continue;
            }
            $left = $left || $x < 600;
            $right = $right || $x > 1500;
            $font = $glyph->parentNode;
            requirePdfCheck(str_contains($font->getAttribute('name'), 'Verdana') && abs((float) $font->getAttribute('size') - 34) < 0.01, "Page $number has unexpected footer typography");
        }
        requirePdfCheck($left, "Page $number: left footer missing");
        requirePdfCheck($right, "Page $number: right footer missing");
    }
}
