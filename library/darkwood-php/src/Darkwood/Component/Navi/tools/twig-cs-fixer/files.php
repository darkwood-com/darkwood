<?php

declare(strict_types=1);

function naviTwigFiles(bool $trackedOnly): array
{
    $git = proc_open(['git', 'ls-files', '-z', '--cached', ...($trackedOnly ? [] : ['--others', '--exclude-standard']), '--', '*.twig'], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    $paths = explode("\0", stream_get_contents($pipes[1]));
    fclose($pipes[1]);
    if (proc_close($git)) {
        throw new RuntimeException('Unable to inventory Twig files');
    }
    $files = [];

    foreach (array_unique($paths) as $path) {
        if ('' === $path || preg_match('~(^|/)(vendor|node_modules|fixtures|var|cache|dist|build|tools)/~i', $path)) {
            continue;
        }
        for ($dir = dirname($path);; $dir = dirname($dir)) {
            if (is_file($dir . '/ARCHIVE.md')) {
                continue 2;
            }
            if ('.' === $dir) {
                break;
            }
        }
        if (!is_file($path) || realpath($path) !== getcwd() . '/' . $path) {
            throw new RuntimeException('Missing or linked Twig file: ' . $path);
        }
        $files[] = $path;
    }

    return $files;
}
