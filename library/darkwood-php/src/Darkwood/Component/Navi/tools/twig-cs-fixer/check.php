<?php

declare(strict_types=1);

// Run at the checkout root or inside a card. Never traverse ignored build trees.
$mode = $argv[1] ?? '--lint';
if ($argc > 2 || !in_array($mode, ['--lint', '--list', '--github', '--fix'], true)) {
    throw new InvalidArgumentException('Choose --lint, --list, --github or --fix');
}
$fix = '--fix' === $mode;
if ($fix && getenv('CI')) {
    throw new RuntimeException('Twig rewriting is disabled in CI');
}
require_once __DIR__ . '/files.php';
$files = [];
$status = 0;
$paths = naviTwigFiles(false);
if ($paths && '--list' !== $mode && !is_file(__DIR__ . '/vendor/bin/twig-cs-fixer')) {
    throw new RuntimeException('Run composer install in ' . __DIR__);
}
foreach ($paths as $path) {
    if ('--list' === $mode) {
        echo $path, PHP_EOL;

        continue;
    }
    // Twig-CS-Fixer 4.2 reads past the end of files ending in ASCII spaces.
    $source = file_get_contents($path);
    if (str_ends_with($source, ' ')) {
        if (!$fix) {
            fwrite(STDERR, "{$path} ends with trailing spaces\n");
            $status = 1;

            continue;
        }
        if (false === file_put_contents($path, rtrim($source, ' '))) {
            throw new RuntimeException("Cannot update {$path}");
        }
    }
    $files[] = './' . $path;
}
if ('--list' === $mode) {
    exit(0);
}
printf("Twig templates: %d\n", count($files));
$command = [PHP_BINARY, __DIR__ . '/vendor/bin/twig-cs-fixer', 'lint', '--no-cache', '--config', __DIR__ . '/.twig-cs-fixer.php', '--report', '--github' === $mode ? 'github' : 'text'];
if ($fix) {
    $command[] = '--fix';
}
foreach (array_chunk($files, 200) as $chunk) {
    $process = proc_open([...$command, '--', ...$chunk], [STDIN, STDOUT, STDERR], $pipes);
    if (0 !== proc_close($process)) {
        $status = 1;
    }
}
exit($status);
