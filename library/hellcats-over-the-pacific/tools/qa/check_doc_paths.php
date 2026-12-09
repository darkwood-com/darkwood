#!/usr/bin/env php
<?php

declare(strict_types=1);

// Check plain docs/ mentions and quoted Godot or tool paths in the current documentation.
$root = dirname(__DIR__, 2);
$process = proc_open(
    ['git', '-C', $root, 'ls-files', '-z', '--cached', '--others', '--exclude-standard'],
    [0 => ['file', '/dev/null', 'r'], 1 => ['pipe', 'w'], 2 => STDERR],
    $pipes,
);
if (!is_resource($process)) {
    fwrite(STDERR, "Could not enumerate repository files.\n");
    exit(1);
}
$tracked = stream_get_contents($pipes[1]);
fclose($pipes[1]);
if (proc_close($process) !== 0 || $tracked === false) {
    exit(1);
}

$failures = 0;
$extensions = ['md', 'php', 'py', 'gd', 'c', 'txt', 'cfg', 'sh'];
foreach (explode("\0", $tracked) as $name) {
    $source = "$root/$name";
    $extension = pathinfo($name, PATHINFO_EXTENSION);
    if (!in_array($extension, $extensions, true) || in_array('fixtures', explode('/', $name), true)
        || !is_file($source)) {
        continue;
    }
    foreach (new SplFileObject($source, 'r') as $index => $line) {
        preg_match_all('~(?<![\w./-])docs/[\w./#-]*[\w]~u', (string) $line, $matches);
        foreach ($matches[0] ?? [] as $mention) {
            $target = rtrim(explode('#', $mention, 2)[0], '.');
            if (!file_exists("$root/$target")) {
                printf("BROKEN %s:%d: %s\n", $name, $index + 1, $mention);
                ++$failures;
            }
        }
        if ($extension === 'md' && !str_starts_with($name, 'docs/history/')) {
            preg_match_all('~`((?:godot|tools)/[\w./-]+)`~u', (string) $line, $code);
            foreach ($code[1] ?? [] as $mention) {
                if (!file_exists("$root/$mention")) {
                    printf("BROKEN %s:%d: %s\n", $name, $index + 1, $mention);
                    ++$failures;
                }
            }
        }
    }
}

printf("%s docs/ and quoted code path mentions: %d broken\n", $failures > 0 ? 'FAIL' : 'PASS', $failures);
exit((int) ($failures > 0));
