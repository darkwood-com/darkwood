<?php

declare(strict_types=1);

// CircleCI has no Nix store. Use the same verified artifacts as Navi.
function qualityPhar(string $tool): string
{
    $pins = json_decode(file_get_contents(__DIR__ . '/quality.json'), true, flags: JSON_THROW_ON_ERROR);
    $pin = $pins[$tool] ?? throw new InvalidArgumentException("Unknown tool {$tool}");
    $hash = $pin['sha256'];
    $dir = (getenv('NAVI_PHAR_CACHE') ?: getenv('HOME') . '/.cache/darkwood-quality') . '/' . $hash;
    if (!is_dir($dir) && !mkdir($dir, 0o700, true) && !is_dir($dir)) {
        throw new RuntimeException("Cannot create {$dir}");
    }
    $path = $dir . '/' . $tool . '.phar';
    if (is_file($path) && hash_file('sha256', $path) === $hash) {
        return $path;
    }
    $temp = tempnam($dir, 'download');

    try {
        $command = ['curl', '--proto', '=https', '--proto-redir', '=https', '-fsSL', '--retry', '2', '--max-time', '180', '-o', $temp, $pin['url']];
        $process = proc_open($command, [], $pipes);
        if (!is_resource($process) || 0 !== proc_close($process) || hash_file('sha256', $temp) !== $hash || !rename($temp, $path)) {
            throw new RuntimeException("Cannot install verified {$tool}");
        }
    } finally {
        if (is_file($temp)) {
            unlink($temp);
        }
    }

    return $path;
}
