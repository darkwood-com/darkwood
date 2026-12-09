#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__.'/pdf-checks.php';

try {
    requirePdfCheck($argc === 2, 'Usage: php tests/Browser/publication-pdf.php PRESENTATION_PDF');
    checkPdfFooters($argv[1], 20);
    echo "20 PDF pages: 1920×1080 pt; left/right footer Verdana 34 pt\n";
} catch (Throwable $exception) {
    fwrite(STDERR, $exception->getMessage()."\n");
    exit(1);
}
