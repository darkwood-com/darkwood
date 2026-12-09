<?php

declare(strict_types=1);

// Convert a ResEdit CODE hex export to a raw binary for Ghidra.
function convertHexDump(array $arguments): void
{
    $input = null;
    $output = null;
    $parseOptions = true;
    while ($arguments !== []) {
        $argument = array_shift($arguments);
        if ($parseOptions && in_array($argument, ['-h', '--help'], true)) {
            echo "Usage: php hex2bin.php INPUT [-o OUTPUT | --output OUTPUT]\n";
            return;
        }
        if ($parseOptions && $argument === '--') {
            $parseOptions = false;
            continue;
        }
        if ($parseOptions && in_array($argument, ['-o', '--output'], true)) {
            $output = array_shift($arguments);
            if ($output === null || $output === '' || ($output !== '-' && str_starts_with($output, '-'))) {
                throw new \InvalidArgumentException("Expected a path after $argument");
            }
        } elseif ($parseOptions && str_starts_with($argument, '--output=')) {
            $output = substr($argument, strlen('--output='));
        } elseif ($parseOptions && str_starts_with($argument, '-o') && strlen($argument) > 2) {
            $output = substr($argument, str_starts_with($argument, '-o=') ? 3 : 2);
        } elseif ($input === null && (!$parseOptions || $argument === '-' || !str_starts_with($argument, '-'))) {
            $input = $argument;
        } else {
            throw new \InvalidArgumentException("Unexpected argument: $argument");
        }
    }

    if ($input === null || $input === '') {
        throw new \InvalidArgumentException('An input file is required. See --help.');
    }
    $text = @file_get_contents($input);
    if ($text === false || !is_file($input)) {
        throw new \RuntimeException("Could not read input file: $input");
    }
    $hex = preg_replace('/[^0-9A-Fa-f]/', '', $text);
    if (strlen($hex) % 2 !== 0) {
        throw new \RuntimeException('Odd number of hex characters after cleanup');
    }
    $binary = hex2bin($hex);
    if ($binary === false) {
        throw new \RuntimeException('Could not decode the hex dump');
    }
    $output ??= $input.'.bin';
    if (@file_put_contents($output, $binary) !== strlen($binary)) {
        throw new \RuntimeException("Could not write output file: $output");
    }
    printf("OK: wrote %d bytes to %s\n", strlen($binary), $output);
}

try {
    convertHexDump(array_slice($argv, 1));
} catch (\Throwable $error) {
    fwrite(STDERR, 'Error: '.$error->getMessage()."\n");
    exit(1);
}
