<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use function Hellcats\MacResources\find;

require_once __DIR__.'/ghidra_runner.php';

if (in_array($argv[1] ?? null, ['--help', '-h'], true)) {
    echo "Usage: php tools/leyte/ghidra_export.php [--output DIRECTORY]\n";
    exit(0);
}
try {
    [$output, $extra] = ghidraArguments(array_slice($argv, 1));
    if ($extra !== []) {
        throw new \InvalidArgumentException('Expected only the optional --output DIRECTORY.');
    }
    $binary = find(GHIDRA_ROOT.'/sources/mac-os-9/LeyteGulf.dsk', 'Leyte Gulf:Leyte Gulf')['data'];
    if (hash('sha256', $binary) !== '110906ae003abe1679713a60e48deb8391d1b2663c1dcfa0f6415cf54c844944') {
        throw new \RuntimeException("The disk's data fork is not the recorded one.");
    }
    $textLength = unpack('N', $binary, 4)[1];
    $entry = unpack('N', $binary, 20)[1];
    $seeds = ghidraSeeds(static fn (string $segment): bool => str_starts_with($segment, 'Pacific Conflict'));
    $seeds[] = $entry + 0x20;
    [, $total, $completed] = exportWithGhidra(
        'LeyteOverlay', 'Leyte Gulf overlay', 'Leyte Gulf overlay', $binary, $seeds, 0x20 + $textLength, $output, showLog: true,
    );
    printf("%d functions, %d decompiled\n", $total, $completed);
    exit($completed === $total ? 0 : 1);
} catch (\RuntimeException|\InvalidArgumentException|\OutOfBoundsException|\JsonException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
