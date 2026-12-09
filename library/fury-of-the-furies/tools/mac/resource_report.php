<?php

declare(strict_types=1);

namespace Fury\Mac;

use RuntimeException;

function readResourceFile(string $path): string
{
    $bytes = @file_get_contents($path);
    if ($bytes === false) {
        throw new RuntimeException("Cannot read $path");
    }

    return $bytes;
}

function readResourceJson(string $path): array
{
    return json_decode(readResourceFile($path), associative: true, flags: JSON_THROW_ON_ERROR);
}

function writeResourceReport(string $output, string $report, bool $check): void
{
    if ($check) {
        if (readResourceFile($output) !== $report) {
            throw new RuntimeException("Report is out of date: $output");
        }

        return;
    }
    if (file_put_contents($output, $report) !== strlen($report)) {
        throw new RuntimeException("Cannot write $output");
    }
}
