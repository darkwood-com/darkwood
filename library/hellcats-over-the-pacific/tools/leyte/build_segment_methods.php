#!/usr/bin/env php
<?php

declare(strict_types=1);

require __DIR__ . '/leyte-runtime-map.php';

$root = dirname(__DIR__, 2);
verifyReconstructed($root);

$segments = [];
foreach ([...leyteHostMethods($root), ...LEYTE_ROUTINES] as [$segment, $offset, , $method]) {
    $existing = $segments[$segment][$offset] ?? $method;
    if ($existing !== $method) {
        throw new RuntimeException(sprintf('CODE %d +0x%x: %s and %s', $segment, $offset, $existing, $method));
    }
    $segments[$segment][$offset] = $method;
}
ksort($segments, SORT_NUMERIC);
foreach ($segments as &$methods) {
    ksort($methods, SORT_NUMERIC);
    $methods = array_combine(array_map(static fn (int $offset): string => '0x' . dechex($offset), array_keys($methods)),
        array_values($methods));
}
unset($methods);

exit(writeLeyteResult($root, 'godot/original/leyte/data/segment_methods.json', [
    'schema' => 1,
    'generated_by' => 'tools/leyte/build_segment_methods.php',
    'segments' => (object) $segments,
], 'Leyte segment methods', in_array('--check', $argv, true)));
