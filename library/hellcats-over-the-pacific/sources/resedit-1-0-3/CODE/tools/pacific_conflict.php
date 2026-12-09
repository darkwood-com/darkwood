<?php

declare(strict_types=1);

namespace Hellcats\PacificConflict;

const HEADER_SIZE = 0x20;
const FILE_SIZE = 255360;
const BASIC_SIGNATURES = [
    0x4e75, 0x4e56, 0x4e5e, 0x4e71, 0x48e7, 0x4cdf, 0x2f00, 0x2f08, 0x2f0f, 0x201f,
    0x41f9, 0x43f9, 0x2079, 0x2279, 0x4ef9, 0x4eb9, 0x6100, 0x6000, 0x6600, 0x6700,
    0x302f, 0x322f, 0x3080, 0x3140, 0x3f00, 0x3e1f, 0x4cee, 0x2f02, 0x242f, 0x202f, 0x2f2f,
];

function readBinary(string $path): string
{
    $data = @file_get_contents($path);
    if ($data === false) {
        throw new \RuntimeException(is_file($path) ? "Error: cannot read file: $path" : "Error: file not found: $path");
    }

    return $data;
}

function readBigEndian(string $data, int $offset, int $bytes): ?int
{
    if ($offset + $bytes > strlen($data)) {
        return null;
    }

    return unpack($bytes === 2 ? 'n' : 'N', $data, $offset)[1];
}

function byteEntropy(string $data): float
{
    $entropy = 0.0;
    $length = strlen($data);
    foreach (count_chars($data, 1) as $count) {
        $p = $count / $length;
        $entropy -= $p * log($p, 2);
    }

    return $entropy;
}

function opcodeHits(string $data, int $offset, int $bytes, array $signatures): int
{
    $hits = 0;
    $end = $offset + $bytes - 1;
    for (; $offset < $end; $offset += 2) {
        $word = (ord($data[$offset]) << 8) | ord($data[$offset + 1]);
        if (isset($signatures[$word])) {
            ++$hits;
        }
    }

    return $hits;
}

function reportJson(array $report): string
{
    $json = json_encode($report, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT | JSON_PRESERVE_ZERO_FRACTION);

    return preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json);
}

function writeReport(string $path, string $report): void
{
    if (@file_put_contents($path, $report) !== strlen($report)) {
        throw new \RuntimeException("Error: cannot write report: $path");
    }
    printf("Wrote %s\n", $path);
}

/** Keep the optional positional input usable even when it precedes the flags. */
function parsePacificArguments(array $argv, array $options): array
{
    $parsed = [];
    $positionalOnly = false;
    for ($index = 1; $index < count($argv); ++$index) {
        $argument = $argv[$index];
        if (!$positionalOnly && $argument === '--') {
            $positionalOnly = true;
            continue;
        }
        if (!$positionalOnly && in_array($argument, ['-h', '--help'], true)) {
            return ['help' => true];
        }
        if (!$positionalOnly && str_starts_with($argument, '-') && $argument !== '-') {
            [$flag, $value] = array_pad(explode('=', $argument, 2), 2, null);
            if (!isset($options[$flag]) && preg_match('/^(-[a-zA-Z])(.+)$/', $flag, $attached) === 1 && $value === null) {
                [, $flag, $value] = $attached;
            }
            if (!isset($options[$flag])) {
                throw new \InvalidArgumentException("Unrecognized option: $flag");
            }
            if ($value === null) {
                $value = $argv[$index + 1] ?? null;
                if ($value === null || (str_starts_with($value, '-') && $value !== '-' && !preg_match('/^-\d+$/D', $value))) {
                    throw new \InvalidArgumentException("Missing value for $flag");
                }
                ++$index;
            }
            $parsed[$options[$flag]] = $value;
            continue;
        }
        if (isset($parsed['input'])) {
            throw new \InvalidArgumentException('Expected at most one input file.');
        }
        $parsed['input'] = $argument;
    }

    return $parsed;
}

function pacificInput(array $options): string
{
    return $options['input'] ?? dirname(__DIR__, 3).'/mac-os-9/Pacific Conflict';
}
