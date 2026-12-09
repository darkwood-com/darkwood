<?php

declare(strict_types=1);

namespace Fury\Tools;

use FilesystemIterator;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

use function Fury\Mac\readResourceFile;
use function Fury\Mac\readResourceJson;

require_once dirname(__DIR__).'/build_assets.php';
require_once dirname(__DIR__).'/mac/resource_report.php';

/** Compare all children by name and bytes, including nested extraction results. */
function selftestTree(string $directory): array
{
    $result = [];
    $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::SELF_FIRST);
    foreach ($entries as $entry) {
        $path = substr($entry->getPathname(), strlen($directory) + 1);
        $result[$path] = $entry->isDir() ? null : hash_file('sha256', $entry->getPathname());
    }
    ksort($result, SORT_STRING);

    return $result;
}

function selftestReport(string $name, bool $ok, string $detail): void
{
    printf("%s: %s (%s)\n", $name, $ok ? 'ok' : 'FAILED', $detail);
}

function selftestLastLine(string $log): string
{
    $lines = preg_split('/\R/', rtrim($log));

    return end($lines);
}

function selftestPixelValue(\GdImage $image, int $x, int $y): int
{
    $value = imagecolorat($image, $x, $y);
    if (imageistruecolor($image)) {
        return $value & 0xFFFFFF;
    }
    $colour = imagecolorsforindex($image, $value);

    return ($colour['red'] << 16) | ($colour['green'] << 8) | $colour['blue'];
}

function selftestSamePixels(string $generated, string $reference): bool
{
    $left = is_file($generated) ? @imagecreatefrompng($generated) : false;
    $right = is_file($reference) ? @imagecreatefrompng($reference) : false;
    if ($left === false || $right === false || imagesx($left) !== imagesx($right) || imagesy($left) !== imagesy($right)) {
        return false;
    }
    $width = imagesx($left);
    $height = imagesy($left);
    for ($y = 0; $y < $height; ++$y) {
        for ($x = 0; $x < $width; ++$x) {
            if (selftestPixelValue($left, $x, $y) !== selftestPixelValue($right, $x, $y)) {
                return false;
            }
        }
    }

    return true;
}

function selftestExports(string $root, string $hellcats, string $source, string $destination): bool
{
    [, $log] = runProcess([PHP_BINARY, "$root/tools/ghidra/export_code.php", '--extracted', $source, '--out', $destination]);
    $found = $total = 0;
    for ($segment = 1; $segment <= 9; ++$segment) {
        $reference = "$hellcats/sources/resedit-1-0-3/CODE/ID0$segment.c";
        $export = "$destination/CODE_$segment.functions.json";
        if (!is_file($reference)) {
            continue;
        }
        preg_match_all('/^\w[\w\s*]*?\bFUN_([0-9a-f]{8})\s*\(/m', readResourceFile($reference), $matches);
        $expected = array_unique(array_map(hexdec(...), $matches[1]));
        $total += count($expected);
        if (is_file($export)) {
            $entries = array_map(hexdec(...), array_column(readResourceJson($export), 'entry'));
            $found += count(array_intersect($expected, $entries));
        }
    }
    $functions = $decompiled = 0;
    preg_match_all('/^CODE[^\r\n]*?\b(\d+) functions[^\r\n]*?\b(\d+) decompiled/m', $log, $matches, PREG_SET_ORDER);
    foreach ($matches as [, $count, $withCode]) {
        $functions += (int) $count;
        $decompiled += (int) $withCode;
    }
    $ok = $total > 0 && $found >= $total - 2;
    selftestReport('4 Ghidra', $ok, "$functions functions, $decompiled decompiled; $found/$total Hellcats export entries found");
    if (!$ok) {
        fwrite(STDERR, selftestLastLine($log)."\n");
    }

    return $ok;
}

function selftestGodot(string $root, string $temporary, string $source): bool
{
    $project = "$temporary/project";
    $godot = getenv('GODOT') ?: '/Applications/Godot.app/Contents/MacOS/Godot';
    $name = 'selftest-hellcats-1.0.3';
    if (!is_executable($godot)) {
        echo "5 Godot: skipped (Godot not found)\n";
        return true;
    }

    // Work on an isolated project, so importing assets never touches an existing corpus or editor state.
    [$status, $tracked] = runProcess(['git', '-C', $root, 'ls-files', '-z', '-c', '-o', '--exclude-standard', '--', 'godot']);
    if ($status !== 0) {
        throw new RuntimeException('Cannot list the Godot project sources for the self-test.');
    }
    foreach (array_unique(explode("\0", $tracked)) as $path) {
        if (str_starts_with($path, 'godot/') && is_file("$root/$path") && !is_link("$root/$path")) {
            copyGameAsset("$root/$path", "$project/$path");
        }
    }
    // Restored private scripts are ignored by Git but the imported scenes still resolve their classes.
    foreach (['godot/original', 'godot/native'] as $directory) {
        $entries = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/$directory", FilesystemIterator::SKIP_DOTS));
        foreach ($entries as $entry) {
            if ($entry->isFile() && !$entry->isLink() && $entry->getExtension() === 'gd') {
                $relative = substr($entry->getPathname(), strlen($root) + 1);
                if (!is_file("$project/$relative")) {
                    copyGameAsset($entry->getPathname(), "$project/$relative");
                }
            }
        }
    }
    ob_start();
    try {
        buildGameAssets($project, $source, $name);
    } finally {
        ob_end_clean();
    }
    [$status, $log] = runProcess([$godot, '--headless', '--path', "$project/godot", '--import']);
    if ($status !== 0 || str_contains($log, 'SCRIPT ERROR')) {
        selftestReport('5 Godot', false, selftestLastLine($log));
        fwrite(STDERR, implode("\n", array_slice(array_values(preg_grep('/ERROR|Parse Error/', preg_split('/\R/', $log))), 0, 8))."\n");
        return false;
    }
    [$status, $log] = runProcess([$godot, '--headless', '--path', "$project/godot", '--script', 'res://tests/test_corpus.gd',
        '--', "--corpus=$name"]);
    $ok = $status === 0 && str_contains($log, 'RESULT: PASS') && !str_contains($log, 'SCRIPT ERROR');
    preg_match('/^'.preg_quote($name, '/').'.*$/m', $log, $summary);
    selftestReport('5 Godot', $ok, $ok ? $summary[0] ?? selftestLastLine($log) : selftestLastLine($log));
    if (!$ok) {
        fwrite(STDERR, implode("\n", array_slice(array_values(preg_grep('/ERROR|^FAIL:/', preg_split('/\R/', $log))), 0, 8))."\n");
    }

    return $ok;
}

function verifyFuryToolchain(string $root, string $hellcats, string $temporary, bool $ghidra): bool
{
    $media = "$hellcats/sources/mac-os-9";
    makeDirectory("$temporary/originals");
    foreach (['Hellcats_1_0_3.dsk', 'Hellcats_Over_the_Pacific.SIT'] as $name) {
        copyGameAsset("$media/$name", "$temporary/originals/$name");
    }
    [$status, $log] = runProcess([PHP_BINARY, "$root/tools/ingest.php", '--originals', "$temporary/originals", '--out', $temporary]);
    $application = "$temporary/unpacked/Hellcats_1_0_3.dsk/Hellcats/Hellcats/Hellcats.rsrc";
    $archive = "$temporary/unpacked/Hellcats_Over_the_Pacific.SIT/Hellcats/Hellcats";
    $ok = $status === 0 && is_file($application) && file_exists($archive);
    selftestReport('1 ingest', $ok, selftestLastLine($log));
    if (!$ok) {
        return false;
    }

    $source = "$temporary/x1";
    $repeat = "$temporary/x2";
    [$first, $firstLog] = runProcess([PHP_BINARY, "$root/tools/extract.php", $application, '--edition', 'selftest', '--out', $source]);
    [$second, $secondLog] = runProcess([PHP_BINARY, "$root/tools/extract.php", $application, '--edition', 'selftest', '--out', $repeat]);
    if ($first !== 0 || $second !== 0) {
        selftestReport('2 extract', false, selftestLastLine($first !== 0 ? $firstLog : $secondLog));
        return false;
    }
    $same = selftestTree($source) === selftestTree($repeat);
    $types = ['icl4' => 'icI4', 'icl8' => 'icI8', 'snd ' => 'snds'];
    $records = readResourceJson("$source/resources.json");
    $equal = $different = 0;
    foreach ($records as $record) {
        $type = $types[$record['type']] ?? $record['type'];
        $reference = "$hellcats/sources/resedit-1-0-3/$type/{$record['id']}.bin";
        if (is_file($reference)) {
            if (hash_file('sha256', $reference) === $record['sha256']) {
                ++$equal;
            } else {
                ++$different;
            }
        }
    }
    $ok = $same && $different === 0 && $equal > 100;
    selftestReport('2 extract', $ok, sprintf('%d resources, %d equal to the Hellcats corpus, %d different, deterministic: %s',
        count($records), $equal, $different, $same ? 'True' : 'False'));

    if (!function_exists('imagecreatefrompng')) {
        throw new RuntimeException('PHP GD is required for the PICT pixel comparison. Run inside the Fury Nix shell.');
    }
    $pngs = glob("$source/PICT/*.png") ?: [];
    $exact = 0;
    foreach ($pngs as $png) {
        if (selftestSamePixels($png, "$hellcats/godot/assets/pict/".basename($png))) {
            ++$exact;
        }
    }
    $pixels = $exact === count($pngs) && $pngs !== [];
    selftestReport('3 PICT pixels', $pixels, sprintf('%d/%d pixel-exact', $exact, count($pngs)));
    $exports = !$ghidra || selftestExports($root, $hellcats, $source, "$temporary/ghidra");
    $game = selftestGodot($root, $temporary, $source);

    return $ok && $pixels && $exports && $game;
}

try {
    $flags = options(array_slice($argv, 1), ['ghidra'], []);
    if (isset($flags['help'])) {
        echo "Usage: php tools/qa/selftest.php [--ghidra]\n";
        exit(0);
    }
    $root = dirname(__DIR__, 2);
    $hellcats = getenv('HELLCATS_ROOT') ?: dirname($root).'/hellcats-over-the-pacific';
    if (!is_dir("$hellcats/sources/mac-os-9")) {
        throw new RuntimeException("Hellcats media not found at $hellcats/sources/mac-os-9 (set HELLCATS_ROOT)");
    }
    $temporary = temporaryDirectory(sys_get_temp_dir(), 'fury-selftest-');
    try {
        $ok = verifyFuryToolchain($root, $hellcats, $temporary, isset($flags['ghidra']));
    } finally {
        removeDirectory($temporary);
    }
    echo $ok ? "SELFTEST: PASS\n" : "SELFTEST: FAIL\n";
    exit((int) !$ok);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    echo "SELFTEST: FAIL\n";
    exit(1);
}
