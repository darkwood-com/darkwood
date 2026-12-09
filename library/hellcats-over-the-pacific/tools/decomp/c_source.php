<?php

declare(strict_types=1);

use function Hellcats\MacResources\readFile;

require_once dirname(__DIR__).'/mac_resources/hfs.php';

function sourceText(string $path): string
{
    $bytes = readFile($path);
    if (!mb_check_encoding($bytes, 'UTF-8')) {
        $previous = mb_substitute_character();
        mb_substitute_character(0xfffd);
        try {
            $bytes = mb_convert_encoding($bytes, 'UTF-8', 'UTF-8');
        } finally {
            mb_substitute_character($previous);
        }
    }

    return str_replace(["\r\n", "\r"], "\n", $bytes);
}

function matchBrace(string $code, int $opening): int
{
    $depth = 0;
    $length = strlen($code);
    for ($index = $opening; $index < $length; $index++) {
        if ($code[$index] === '{') {
            $depth++;
        } elseif ($code[$index] === '}' && --$depth === 0) {
            return $index;
        }
    }

    throw new RuntimeException("unclosed function body at byte offset $opening");
}
