#!/usr/bin/env php
<?php

declare(strict_types=1);

use Hellcats\Decomp\Capstone68k;

use function Hellcats\Decomp\parseOffset;
use function Hellcats\Decomp\signed;
use function Hellcats\MacResources\readFile;

require_once __DIR__.'/../decomp/capstone.php';
require_once __DIR__.'/../decomp/xrefs.php';

/** Read a signed big-endian word or long from an inline jump table. */
function tableEntry(string $bytes, int $offset, int $width = 2): int
{
    if ($offset < 0 || $offset + $width > strlen($bytes)) {
        throw new RuntimeException(sprintf('Truncated switch table at 0x%x', $offset));
    }

    $value = unpack($width === 2 ? 'n' : 'N', $bytes, $offset)[1];
    return signed($value, $width * 8);
}

function displayAddress(int $address): string
{
    return ($address < 0 ? '-0x' : '0x').dechex(abs($address));
}

function switchTarget(string $bytes, int $offset, string $zero): string
{
    $relative = tableEntry($bytes, $offset);

    return $relative === 0 ? $zero : displayAddress($offset + $relative);
}

function displayCaseValue(int $value): string
{
    if ($value < 32 || $value >= 127) {
        return (string) $value;
    }

    return match ($value) {
        39 => "\"'\"",
        92 => "'\\\\'",
        default => "'".chr($value)."'",
    };
}

function listSwitch(string $bytes, int $offset, string $helper): int
{
    if ($helper === '$3a(a5)') {
        $low = tableEntry($bytes, $offset);
        $high = tableEntry($bytes, $offset + 2);
        $default = $offset + 4;
        printf("    dense %d..%d default -> %s\n", $low, $high, switchTarget($bytes, $default, 'loop'));
        $entry = $default + 2;
        for ($case = $low; $case <= $high; ++$case, $entry += 2) {
            printf("      case %d -> %s\n", $case, switchTarget($bytes, $entry, 'default'));
        }

        return $entry;
    }

    $width = $helper === '$2a(a5)' ? 2 : 4;
    $count = tableEntry($bytes, $offset);
    $entry = $offset + 2;
    for ($index = 0; $index < $count; ++$index, $entry += 2 + $width) {
        $value = tableEntry($bytes, $entry + 2, $width);
        printf("      case %s -> %s\n", displayCaseValue($value), switchTarget($bytes, $entry, displayAddress($entry)));
    }
    printf("      default -> %s\n", switchTarget($bytes, $entry, 'loop'));

    return $entry + 2;
}

if ($argc !== 4) {
    $help = $argc === 2 && $argv[1] === '--help';
    fwrite($help ? STDOUT : STDERR, "Usage: php tools/leyte/switch_listing.php BIN HEX_START HEX_END\n");
    exit($help ? 0 : 2);
}

try {
    [, $path, $start, $end] = $argv;
    $range = [];
    foreach ([$start, $end] as $argument) {
        if (!preg_match('/^(?:0x)?([0-9a-f]+)$/iD', $argument, $match)) {
            throw new InvalidArgumentException("Invalid hexadecimal offset: $argument");
        }
        $range[] = parseOffset('0x'.$match[1]);
    }
    [$position, $end] = $range;
    $bytes = readFile($path);
    if ($end > strlen($bytes)) {
        throw new InvalidArgumentException('End offset exceeds binary size');
    }

    $decoder = new Capstone68k();
    while ($position < $end) {
        $instruction = $decoder->disassemble(substr($bytes, $position, 10), $position, 1)[0] ?? null;
        if ($instruction === null) {
            printf("%s dc.w %s\n", displayAddress($position), displayAddress(tableEntry($bytes, $position) & 0xFFFF));
            $position += 2;
            continue;
        }

        printf("%s %s %s\n", displayAddress($position), $instruction['mnemonic'], $instruction['operands']);
        $position += $instruction['size'];
        if ($instruction['mnemonic'] === 'jsr' && in_array($instruction['operands'], ['$2a(a5)', '$32(a5)', '$3a(a5)'], true)) {
            $position = listSwitch($bytes, $position, $instruction['operands']);
        }
    }
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(2);
}
