<?php

declare(strict_types=1);

require_once __DIR__ . '/reconstructed.php';

function leyteDocument(string $file): array
{
    return json_decode(file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
}

function leyteHostMethods(string $root): Generator
{
    $base = "$root/sources/leyte-gulf-1-0";
    $correspondence = [];
    foreach (leyteDocument("$base/correspondence.json")['functions'] as $row) {
        $correspondence[$row['segment']][$row['name']] = $row['leyte'];
    }
    foreach (leyteDocument("$base/host_ports.json")['segments'] as $key => $row) {
        $segment = (int) substr($key, 2);
        $methods = array_unique($row['functions']);
        sort($methods, SORT_STRING);
        foreach ($methods as $method) {
            $offset = ($row['relocated'][$method] ?? null) ?: ($correspondence[$key][$method] ?? null);
            if ($offset !== null && $offset !== '') {
                yield [$segment, hexdec($offset), $row['port'], $method];
            }
        }
    }
}

function leyteJson(array $document, int $flags = 0): string
{
    $encoded = json_encode($document, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | $flags);

    return preg_replace_callback('/^ +/m', static fn (array $match): string =>
        str_repeat(' ', intdiv(strlen($match[0]), 4)), $encoded) . "\n";
}

function writeLeyteResult(string $root, string $relative, array $document, string $description, bool $check): int
{
    $text = leyteJson($document);
    $filename = "$root/$relative";
    if ($check) {
        $ok = is_file($filename) && file_get_contents($filename) === $text;
        printf("%s %s: %s\n", $ok ? 'PASS' : 'FAIL', $description, $relative);

        return (int) !$ok;
    }
    $directory = dirname($filename);
    if (!is_dir($directory) && !mkdir($directory, 0777, true) && !is_dir($directory)) {
        throw new RuntimeException("Cannot create $directory.");
    }
    if (file_put_contents($filename, $text) === false) {
        throw new RuntimeException("Cannot write $relative.");
    }
    printf("wrote %s\n", $relative);

    return 0;
}
