<?php

declare(strict_types=1);

namespace Fury\Tools;

use RuntimeException;

function absolutePath(string $path): string
{
    return str_starts_with($path, '/') ? $path : getcwd().'/'.$path;
}

function makeDirectory(string $path, int $mode = 0755): void
{
    if (!is_dir($path) && !@mkdir($path, $mode, true) && !is_dir($path)) {
        throw new RuntimeException("Cannot create $path");
    }
}

function temporaryDirectory(string $parent, string $prefix): string
{
    $path = rtrim($parent, '/').'/'.$prefix.bin2hex(random_bytes(6));
    if (!mkdir($path, 0700)) {
        throw new RuntimeException("Cannot create temporary directory: $path");
    }

    return $path;
}

function removeDirectory(string $path): void
{
    if (!is_dir($path) || is_link($path)) {
        if ((is_file($path) || is_link($path)) && !unlink($path)) {
            throw new RuntimeException("Cannot remove $path");
        }

        return;
    }
    $files = new \FilesystemIterator($path);
    foreach ($files as $file) {
        removeDirectory($file->getPathname());
    }
    if (!rmdir($path)) {
        throw new RuntimeException("Cannot remove $path");
    }
}

function runProcess(array $arguments): array
{
    $stdout = tmpfile();
    $stderr = tmpfile();
    if ($stdout === false || $stderr === false) {
        throw new RuntimeException('Cannot open process logs');
    }
    try {
        $child = @proc_open($arguments, [0 => ['file', '/dev/null', 'r'], 1 => $stdout, 2 => $stderr], $pipes);
        if (!is_resource($child)) {
            throw new RuntimeException("Cannot run {$arguments[0]}");
        }
        $status = proc_close($child);
        rewind($stdout);
        rewind($stderr);

        return [$status, stream_get_contents($stdout).stream_get_contents($stderr)];
    } finally {
        fclose($stdout);
        fclose($stderr);
    }
}

function options(array $arguments, array $switches, array $values, array $repeated = []): array
{
    $options = [];
    while ($arguments !== []) {
        $argument = array_shift($arguments);
        if (in_array($argument, ['-h', '--help'], true)) {
            return ['help' => true];
        }
        if (!str_starts_with($argument, '--')) {
            throw new \InvalidArgumentException("Unrecognized option: $argument");
        }
        [$name, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, null);
        if (in_array($name, $switches, true) && $value === null && !isset($options[$name])) {
            $options[$name] = true;
        } elseif (in_array($name, $values, true) && (!isset($options[$name]) || in_array($name, $repeated, true))) {
            $value ??= array_shift($arguments);
            if ($value === null || $value === '' || str_starts_with($value, '--')) {
                throw new \InvalidArgumentException("--$name requires a value");
            }
            if (in_array($name, $repeated, true)) {
                $options[$name][] = $value;
            } else {
                $options[$name] = $value;
            }
        } else {
            throw new \InvalidArgumentException("Unknown or repeated option: $argument");
        }
    }

    return $options;
}
