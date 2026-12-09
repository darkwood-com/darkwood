#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/leyte-runtime-map.php';

$root = dirname(__DIR__, 2);
verifyReconstructed($root);

$source = 'sources/leyte-gulf-1-0/CODE/ID00.bin';
$bytes = file_get_contents("$root/$source");
$header = unpack('Nabove/Nbelow/Nsize/Noffset', $bytes);
$ported = [];
foreach ([...leyteHostMethods($root), ...LEYTE_ROUTINES] as [$segment, $offset, $port, $method]) {
    $ported[$segment][$offset] = [LEYTE_PORT_FILES[$segment] ?? $port, $method];
}

$entries = [];
$named = 0;
for ($index = 0, $count = intdiv($header['size'], 8); $index < $count; ++$index) {
    $entry = 16 + 8 * $index;
    $target = unpack('n', $bytes, $entry)[1] + 4;
    $segment = unpack('n', $bytes, $entry + 4)[1];
    [$port, $method] = $ported[$segment][$target] ?? [null, null];
    $named += (int) ($method !== null);
    $entries[] = [
        'a5_offset' => $header['offset'] + 8 * $index + 2, 'segment' => $segment,
        'target' => $target, 'port' => $port, 'method' => $method, 'pascal' => $segment === 9,
    ];
}

exit(writeLeyteResult($root, 'godot/original/leyte/data/jump_table.json', [
    'source' => $source, 'above_a5' => $header['above'], 'below_a5' => $header['below'], 'jump_table_offset' => $header['offset'],
    'named' => $named, 'entries' => $entries,
], 'Leyte jump table', in_array('--check', $argv, true)));
