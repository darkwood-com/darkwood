#!/usr/bin/env php
<?php

declare(strict_types=1);

use App\Support\PublicationPdf;

require dirname(__DIR__).'/vendor/autoload.php';

if ($argc !== 4 || ! ctype_digit($argv[3])) {
    fwrite(STDERR, "Usage: php bin/publication-merge.php INPUT_DIR OUTPUT_PDF CANONICAL_SLIDES\n");
    exit(2);
}

try {
    echo json_encode(PublicationPdf::merge($argv[1], $argv[2], (int) $argv[3]), JSON_THROW_ON_ERROR)."\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");
    exit(1);
}
