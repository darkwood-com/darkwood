<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use Hellcats\Decomp\Capstone68k;
use RuntimeException;

const PC_RELATIVE_WORDS = [0x6100, 0x4EBA, 0x41FA, 0x43FA, 0x45FA, 0x47FA, 0x49FA, 0x4BFA, 0x487A, 0x4EFA];
const A5_AND_PC_RELATIVE_WORDS = [
    ...PC_RELATIVE_WORDS, 0x4EAD, 0x2F2D, 0x486D, 0x41ED, 0x43ED, 0x45ED, 0x47ED, 0x49ED, 0x4BED,
    0x3B6D, 0x2B6D, 0x202D, 0x222D, 0x206D, 0x226D, 0x302D, 0x322D, 0x4A6D, 0x426D,
    0x42AD, 0x3F2D, 0x1B6D, 0x4AAD, 0x2B40, 0x3B40, 0x2B41, 0x3B41, 0x2B47, 0x3B47,
];

function relocationBytes(array $longs): array
{
    $bytes = [];
    foreach ($longs as $offset => $_) {
        for ($position = $offset; $position < $offset + 4; ++$position) {
            $bytes[$position] = true;
        }
    }

    return $bytes;
}

function maskRelocations(string $code, array $relocated): string
{
    $length = strlen($code);
    foreach ($relocated as $offset => $_) {
        if ($offset >= 0 && $offset < $length) {
            $code[$offset] = "\0";
        }
    }

    return $code;
}

function maskedInstructionPattern(string $code, int $start, array $relocated, array $relativeWords = A5_AND_PC_RELATIVE_WORDS): string
{
    $pattern = '';
    $length = strlen($code);
    for ($offset = 0; $offset < $length; $offset += 2) {
        if (isset($relocated[$start + $offset])) {
            $pattern .= '\000\000';
            continue;
        }
        $bytes = substr($code, $offset, 2);
        $pattern .= preg_quote($bytes, '~');
        if (strlen($bytes) === 2 && $offset + 4 <= $length
            && in_array(unpack('n', $bytes)[1], $relativeWords, true) && !isset($relocated[$start + $offset + 2])) {
            $pattern .= '..';
            $offset += 2;
        }
    }

    return '~'.$pattern.'~s';
}

function firstMaskedMatch(string $pattern, string $code, int $offset = 0): ?int
{
    $status = preg_match($pattern, $code, $matches, PREG_OFFSET_CAPTURE, $offset);
    if ($status === false) {
        throw new RuntimeException('Cannot match the masked code: '.preg_last_error_msg());
    }

    return $status === 1 ? $matches[0][1] : null;
}

function functionStarts(array $inventory, string $segment): array
{
    $functions = [];
    foreach ($inventory as $entry) {
        if ($entry['segment'] === $segment) {
            $functions[] = [hexdec($entry['original_address']), $entry['semantic_name'] ?: $entry['original_function']];
        }
    }
    usort($functions, static fn (array $a, array $b): int => ($a[0] <=> $b[0]) ?: strcmp($a[1], $b[1]));

    return $functions;
}

function mnemonicStream(Capstone68k $disassembler, string $bytes): string
{
    return implode(' ', array_column($disassembler->disassemble($bytes, 0), 'mnemonic')).' ';
}
