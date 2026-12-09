#!/usr/bin/env php
<?php

declare(strict_types=1);

$cookies = __DIR__ . '/youtube.cookies.txt';
if (!is_file($cookies)) {
    fwrite(STDERR, "Missing cookies file: $cookies\n");
    exit(1);
}

$directory = __DIR__ . '/download_cursor';
if (!is_dir($directory) && !mkdir($directory) && !is_dir($directory)) {
    throw new RuntimeException("Cannot create $directory.");
}
$playlist = json_decode(file_get_contents(__DIR__ . '/playlist_tracks.json'), true, flags: JSON_THROW_ON_ERROR);
$tracks = $playlist['tracks'] ?? [];
$total = count($tracks);
$position = 0;
foreach ($tracks as $track) {
    $query = $track['artists'] . ' - ' . $track['title'];
    $output = sprintf('%s/%03d - %%(title)s.%%(ext)s', $directory, (int) $track['index']);
    printf("[%d/%d] %s\n", ++$position, $total, $query);
    fflush(STDOUT);

    $download = proc_open([
        'yt-dlp', '--js-runtimes', 'node', '--remote-components', 'ejs:github',
        '--cookies', $cookies, '-x', '--audio-format', 'mp3', '-o', $output,
        '--no-playlist', '--restrict-filenames', '--sleep-requests', '1', 'ytsearch1:' . $query,
    ], [STDIN, STDOUT, STDERR], $pipes);
    if (!is_resource($download)) {
        throw new RuntimeException('Cannot start yt-dlp.');
    }
    $code = proc_close($download);
    if ($code !== 0) {
        fwrite(STDERR, "  FAILED (exit $code)\n");
    }
}
