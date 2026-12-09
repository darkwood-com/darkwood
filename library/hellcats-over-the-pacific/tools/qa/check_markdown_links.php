#!/usr/bin/env php
<?php

declare(strict_types=1);

$root = dirname(__DIR__, 2);
$tree = new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS);
$files = new RecursiveIteratorIterator(new RecursiveCallbackFilterIterator(
    $tree, static fn (SplFileInfo $file): bool => $file->getFilename() !== '.git'
));
$documents = [];
foreach ($files as $file) {
    if ($file->isFile() && $file->getExtension() === 'md') {
        $documents[] = $file->getPathname();
    }
}
sort($documents, SORT_STRING);

$failures = 0;
foreach ($documents as $source) {
    foreach (new SplFileObject($source, 'r') as $index => $line) {
        preg_match_all('~(?<!!)\[[^\]]*\]\(([^)]+)\)~', (string) $line, $links);
        foreach ($links[1] as $raw) {
            $target = explode('#', trim(trim($raw), '<>'), 2)[0];
            if ($target === '' || preg_match('~^[A-Za-z][A-Za-z0-9+.-]*:~', $target)) {
                continue;
            }

            $target = rawurldecode($target);
            if (!file_exists(str_starts_with($target, '/') ? $target : dirname($source) . '/' . $target)) {
                printf("BROKEN %s:%d: %s\n", substr($source, strlen($root) + 1), $index + 1, $raw);
                ++$failures;
            }
        }
    }
}

printf("%s markdown links: %d broken\n", $failures > 0 ? 'FAIL' : 'PASS', $failures);
exit((int) ($failures > 0));
