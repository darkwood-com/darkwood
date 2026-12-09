<?php

declare(strict_types=1);

namespace Hellcats\PacificConflict;

require_once __DIR__.'/tools/pacific_conflict.php';

function printableRuns(string $data): int
{
    return preg_match_all('/[\x20-\x7e]{4,}/', $data);
}

try {
    echo "file,size,entropy,linkA6(4e56),rts(4e75),bsr(4eba),trap_Ax(0xA?),strings>=4\n";
    foreach (glob('ID*.bin') as $path) {
        $data = readBinary($path);
        printf("%s,%d,%.2f,%d,%d,%d,%d,%d\n", $path, strlen($data), byteEntropy($data),
            substr_count($data, "\x4e\x56"), substr_count($data, "\x4e\x75"), substr_count($data, "\x4e\xba"),
            preg_match_all('/[\xa0-\xaf]/', $data), printableRuns($data));
    }
} catch (\RuntimeException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
