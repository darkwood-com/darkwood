<?php

declare(strict_types=1);

namespace Fury\Port68k;

use RuntimeException;
use Throwable;

use function Fury\Emu\parseGameKeys;
use function Fury\Tools\makeDirectory;

require_once __DIR__.'/boot_reference.php';
require_once dirname(__DIR__).'/cli.php';

function cachedBootReference(
    string $edition,
    int $level,
    string $sources,
    int $frames,
    string $keys,
    ?array $routines,
    bool $idle,
    ?string $playerName,
    bool $fresh,
    ?string $directory,
): array {
    $extracted = "$sources/extracted/$edition";
    $directory ??= "$extracted/traces/boot";
    $context = hash_init('sha256');
    hash_update($context, serialize([$edition, $level, $frames, $keys, $routines, $idle, $playerName, $extracted, getenv('UNICORN_LIBRARY')]));
    foreach ([__FILE__, __DIR__.'/boot_reference.php', dirname(__DIR__).'/ghidra/mac_traps.json',
        ...glob(dirname(__DIR__).'/emu/*.php'), dirname(__DIR__).'/emu/trap-spec.json',
        "$extracted/datafork_resources.json", ...glob("$extracted/CODE/*.bin")] as $file) {
        if (!hash_update_file($context, $file)) {
            throw new RuntimeException("Cannot fingerprint $file for the original boot cache.");
        }
    }
    $path = "$directory/$level-".substr(hash_final($context), 0, 24).'.php-cache.z';
    if (!$fresh && !getenv('FURY_CHECK_DIRTY') && is_file($path)) {
        $compressed = file_get_contents($path);
        $data = $compressed === false ? false : @gzuncompress($compressed);
        $reference = $data === false ? null : @unserialize($data, ['allowed_classes' => false, 'max_depth' => 12]);
        if (is_array($reference) && count($reference) === 6 && is_string($reference[0] ?? null)
            && strlen($reference[0]) === \Fury\Emu\MacMemory::MEMORY && is_array($reference[1] ?? null)) {
            printf("original: from %s\n", $path);

            return $reference;
        }
        fwrite(STDERR, "Rebuilding unreadable boot cache $path.\n");
    }

    $reference = captureBootReference($edition, $level, $sources, $frames, parseGameKeys($keys), $routines, $idle, $playerName);
    makeDirectory($directory);
    $temporary = tempnam($directory, '.boot-');
    if ($temporary === false) {
        throw new RuntimeException("Cannot create a temporary boot cache in $directory.");
    }
    try {
        $compressed = gzcompress(serialize($reference), 1);
        if ($compressed === false || file_put_contents($temporary, $compressed) !== strlen($compressed) || !rename($temporary, $path)) {
            throw new RuntimeException("Cannot write $path.");
        }
    } catch (Throwable $error) {
        @unlink($temporary);

        throw $error;
    }

    return $reference;
}
