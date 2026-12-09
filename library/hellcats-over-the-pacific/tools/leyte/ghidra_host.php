<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use function Hellcats\MacResources\readFile;

require_once __DIR__.'/ghidra_runner.php';

if (in_array($argv[1] ?? null, ['--help', '-h'], true)) {
    echo "Usage: php tools/leyte/ghidra_host.php [--output DIRECTORY] SEGMENT [SEGMENT ...]\n";
    exit(0);
}
try {
    [$output, $segments] = ghidraArguments(array_slice($argv, 1));
    $table = readFile(GHIDRA_EVIDENCE_DIRECTORY.'/ID00.bin');
    $size = unpack('N', $table, 8)[1];
    foreach ($segments as $segment) {
        if (!ctype_digit($segment) || (int) $segment < 1 || (int) $segment > 9) {
            throw new \InvalidArgumentException("Expected a CODE segment from 1 to 9, got $segment.");
        }
        $number = (int) $segment;
        $name = sprintf('ID%02d', $number);
        $seeds = ghidraSeeds(static fn (string $value): bool => $value === $name);
        for ($offset = 16; $offset < 16 + $size; $offset += 8) {
            ['target' => $target, 'segment' => $targetSegment] = unpack('ntarget/x2/nsegment', $table, $offset);
            if ($targetSegment === $number) {
                $seeds[] = $target + 4;
            }
        }
        $binary = readFile(GHIDRA_EVIDENCE_DIRECTORY."/$name.bin");
        [$seedCount, $total, $completed] = exportWithGhidra(
            'Leyte'.$name, $name, $name.'.bin', $binary, $seeds, strlen($binary), $output,
            ['0x4', "Leyte Gulf CODE $number (Leyte Gulf:Leyte Gulf resource fork)"],
        );
        printf("%s: %d seeds, %d functions, %d decompiled\n", $name, $seedCount, $total, $completed);
        if ($completed !== $total) {
            exit(1);
        }
    }
} catch (\RuntimeException|\InvalidArgumentException|\JsonException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
