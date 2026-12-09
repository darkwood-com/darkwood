<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use function Hellcats\Original\stringTableFixture;
use function Hellcats\Original\writeOverlayFixture;

require_once __DIR__.'/evidence.php';
require_once dirname(__DIR__).'/original/string_table_fixtures.php';

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/leyte/gen_leyte_id07_cases.php [OUTPUT.json]\n";
        exit(0);
    }
    if ($argc > 2) {
        throw new \InvalidArgumentException('Specify at most one output file.');
    }
    $root = dirname(__DIR__, 2);
    $output = $argv[1] ?? "$root/godot/tests/leyte/port/fixtures/id07_cases.json";
    $code = codeResources(leyteApplication($root)['rsrc']);
    $fixture = stringTableFixture($code[7], $code[1], $code[2], memmoveSlot: 0x542, lockSlot: 0x28a, worldSize: 0x2400);
    writeOverlayFixture($fixture, $output);
    printf("ID07 (Leyte): %d cases -> %s\n", count($fixture['cases']), $argv[1] ?? 'godot/tests/leyte/port/fixtures/id07_cases.json');
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
