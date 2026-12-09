#!/usr/bin/env php
<?php

declare(strict_types=1);

// Identify identical runtime Toolbox glue between the two archived CODE 9 segments.
function word(string $bytes, int $offset): int
{
    return unpack('n', $bytes, $offset)[1];
}

function glueTable(string $code): array
{
    $header = unpack('Nsize/Noffset', $code, 8);
    $table = [];
    for ($index = 0, $count = intdiv($header['size'], 8); $index < $count; ++$index) {
        $entry = 16 + 8 * $index;
        if (word($code, $entry + 4) === 9) {
            $table[$header['offset'] + 8 * $index + 2] = word($code, $entry) + 4;
        }
    }

    return $table;
}

function glueBytes(string $code, int $offset): ?string
{
    for ($end = $offset, $limit = min($offset + 0x80, strlen($code) - 1); $end < $limit; $end += 2) {
        $opcode = word($code, $end);
        if ($opcode === 0x4e75 || ($opcode & 0xfff8) === 0x4ed0 || $opcode === 0x4efa) {
            // Stop before a PC-relative jump's displacement.
            return substr($code, $offset, $end + 2 - $offset);
        }
    }

    return null;
}

function glueTraps(string $bytes): array
{
    $traps = [];
    for ($offset = 0, $last = strlen($bytes) - 1; $offset < $last; $offset += 2) {
        $opcode = word($bytes, $offset);
        if (($opcode & 0xf000) !== 0xa000) {
            continue;
        }
        $entry = ['trap' => sprintf('%04x', $opcode)];
        if ($opcode === 0xa260 && $offset >= 2 && ord($bytes[$offset - 2]) === 0x70) {
            $entry['selector'] = ord($bytes[$offset - 1]);
        }
        $traps[] = $entry;
    }

    return $traps;
}

function buildGlueSlots(string $root): array
{
    $original = "$root/sources/resedit-1-0-3/CODE";
    $leyte = "$root/sources/leyte-gulf-1-0/CODE";
    $originalCode = file_get_contents("$original/ID09.bin");
    $leyteCode = file_get_contents("$leyte/ID09.bin");

    $byBytes = [];
    foreach (glueTable(file_get_contents("$original/ID00.bin")) as $offset => $target) {
        $bytes = glueBytes($originalCode, $target);
        $byBytes[$bytes === null ? '-' : 'b:' . bin2hex($bytes)][] = $offset;
    }
    $same = $new = [];
    $leyteTable = glueTable(file_get_contents("$leyte/ID00.bin"));
    ksort($leyteTable, SORT_NUMERIC);
    foreach ($leyteTable as $offset => $target) {
        $bytes = glueBytes($leyteCode, $target);
        $hits = $byBytes[$bytes === null ? '-' : 'b:' . bin2hex($bytes)] ?? [];
        $slot = '0x' . dechex($offset);
        if ($bytes !== null && count($hits) === 1) {
            $same[$slot] = '0x' . dechex($hits[0]);
        } else {
            $new[$slot] = [
                'target' => '0x' . dechex($target),
                'traps' => glueTraps($bytes ?? ''),
                'why' => $hits === [] ? 'no 1.0.3 slot with these bytes'
                    : 'several 1.0.3 slots: [' . implode(', ', $hits) . ']',
            ];
        }
    }

    return ['schema' => 1, 'generated_by' => 'tools/leyte/build_glue_slots.php', 'same' => $same, 'new' => $new];
}

$root = dirname(__DIR__, 2);
$relative = 'godot/original/leyte/data/glue_slots.json';
$output = "$root/$relative";
$document = buildGlueSlots($root);
$encoded = json_encode($document, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
$text = preg_replace_callback('/^ +/m', static fn (array $match): string =>
    str_repeat(' ', intdiv(strlen($match[0]), 4)), $encoded) . "\n";
if (in_array('--check', $argv, true)) {
    $ok = is_file($output) && file_get_contents($output) === $text;
    printf("%s Leyte glue slots: %s\n", $ok ? 'PASS' : 'FAIL', $relative);
    exit((int) !$ok);
}
if (file_put_contents($output, $text) === false) {
    throw new RuntimeException("Cannot write $relative.");
}
printf("wrote %s: %d same, %d new\n", $relative, count($document['same']), count($document['new']));
