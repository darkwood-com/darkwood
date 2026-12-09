<?php

declare(strict_types=1);

namespace Fury\Tools;

use function Fury\Formats\extractedEdition;
use function Fury\Formats\graphicsSet;
use function Fury\Formats\levelBitmap;
use function Fury\Formats\loadQmap;
use function Fury\Formats\readResource;
use function Fury\Formats\readResourceJson;
use function Fury\Formats\rgbImage;
use function Fury\Formats\saveLevelImage;

require_once __DIR__.'/../cli.php';

function writeLevelFile(string $path, string $contents): void
{
    if (file_put_contents($path, $contents) !== strlen($contents)) {
        throw new \RuntimeException("Could not write $path.");
    }
}

function pngChunk(string $type, string $data): string
{
    return pack('N', strlen($data)).$type.$data.pack('N', crc32($type.$data));
}

function saveLevelIndices(string $path, string $bitmap, int $width, int $height): void
{
    $rows = '';
    for ($y = 0; $y < $height; ++$y) {
        $rows .= "\0".substr($bitmap, $y * $width, $width);
    }
    $compressed = gzcompress($rows);
    if ($compressed === false) {
        throw new \RuntimeException('Could not compress the level indices.');
    }
    // The shader reads the grayscale samples as the original palette indices.
    writeLevelFile($path, "\x89PNG\r\n\x1a\n"
        .pngChunk('IHDR', pack('NNCCCCC', $width, $height, 8, 0, 0, 0, 0))
        .pngChunk('IDAT', $compressed)
        .pngChunk('IEND', ''));
}

function runImageTool(array $command): void
{
    [$status, $log] = runProcess($command);
    if ($status !== 0) {
        throw new \RuntimeException($command[0]." exited with status $status: ".trim($log));
    }
}

function saveUsedColors(string $path, string $bitmap, array $palette): void
{
    $used = count_chars($bitmap, 3);
    saveLevelImage(rgbImage($used, strlen($used), 1, $palette), $path);
}

function remapLevel(string $source, string $destination, string $palette, ?string $geometry = null): void
{
    $arguments = ['magick', $source, '-alpha', 'off'];
    if ($geometry !== null) {
        array_push($arguments, '-filter', 'Lanczos', '-resize', $geometry.'!');
    }
    array_push($arguments, '+dither', '-remap', $palette, '-define', 'png:exclude-chunk=date,time', 'PNG8:'.$destination);
    runImageTool($arguments);
}

function installLevelFile(string $stage, string $out, string $file): void
{
    if (!rename($stage.'/'.$file, $out.'/'.$file)) {
        throw new \RuntimeException("Could not install $out/$file.");
    }
}

function buildEnhancedLevel(
    string $extracted,
    string $out,
    int $mapId,
    array $options,
    int $scale,
    int $quality,
): bool {
    $cache = is_file("$out/$mapId.json") && !isset($options['force']);
    $cachedPng = $cache && is_file("$out/$mapId.png");
    if ($cache && !$cachedPng && is_file("$out/$mapId.webp")) {
        return false;
    }
    $variants = [3, 2];
    if ($cachedPng) {
        $variants = array_filter($variants, static fn (int $factor): bool => !is_file("$out/{$mapId}_x$factor.png"));
        if ($variants === []) {
            return false;
        }
    }

    $map = loadQmap($extracted, $mapId);
    $sky = readResourceJson("$extracted/sky/$mapId.json");
    $sheet = readResource($extracted.'/unpacked/QBRT/'.(20 + graphicsSet($map)).'.bin');
    [$width, $height, $bitmap] = levelBitmap($map, $sheet, pack('C*', ...$sky['sky_rows']));
    $palette = $sky['palette_rgb8'];
    $stage = temporaryDirectory($out, '.upscale-');
    try {
        $paletteFile = "$stage/palette.png";
        $png = "$stage/$mapId.png";
        $noPalette = isset($options['no-palette']);
        $files = [];
        if ($cachedPng) {
            saveUsedColors($paletteFile, $bitmap, $palette);
            $png = "$out/$mapId.png";
        } else {
            $model = $options['model'] ?? 'realesrgan-x4plus-anime';
            $source = "$stage/input.png";
            $result = "$stage/model.png";
            saveLevelImage(rgbImage($bitmap, $width, $height, $palette), $source);
            runImageTool(['realesrgan-ncnn-vulkan', '-i', $source, '-o', $result, '-n', $model, '-s', (string) $scale, '-j', '1:1:1']);
            $size = @getimagesize($result);
            if ($size === false || $size[0] !== $width * $scale || $size[1] !== $height * $scale) {
                throw new \RuntimeException("Unexpected dimensions for map $mapId (expected $width x $height at scale $scale).");
            }
            $index = "{$mapId}_index.png";
            saveLevelIndices("$stage/$index", $bitmap, $width, $height);
            $files[] = $index;
            if ($noPalette) {
                runImageTool(['magick', $result, '-alpha', 'off', '-quality', (string) $quality, '-define', 'webp:method=4', "$stage/$mapId.webp"]);
                $files[] = "$mapId.webp";
                $variants = [];
            } else {
                saveUsedColors($paletteFile, $bitmap, $palette);
                remapLevel($result, $png, $paletteFile);
                $files[] = "$mapId.png";
            }
            $meta = ['map' => $mapId, 'width' => $width, 'height' => $height, 'scale' => $scale, 'model' => $model, 'palette_rgb8' => $palette];
            writeLevelFile("$stage/$mapId.json", json_encode($meta, JSON_THROW_ON_ERROR)."\n");
        }
        foreach ($variants as $factor) {
            $file = "{$mapId}_x$factor.png";
            remapLevel($png, "$stage/$file", $paletteFile, ($width * $factor).'x'.($height * $factor));
            $files[] = $file;
        }
        foreach ($files as $file) {
            installLevelFile($stage, $out, $file);
        }
        if (!$cachedPng) {
            $obsolete = $noPalette ? ["$mapId.png", "{$mapId}_x3.png", "{$mapId}_x2.png"] : ["$mapId.webp"];
            foreach ($obsolete as $file) {
                if (is_file("$out/$file") && !unlink("$out/$file")) {
                    throw new \RuntimeException("Could not remove obsolete asset $out/$file.");
                }
            }
            installLevelFile($stage, $out, "$mapId.json");
        }
    } finally {
        removeDirectory($stage);
    }

    return !$cachedPng;
}

function upscaleLevelsCommand(array $arguments): void
{
    if (array_intersect(['--help', '-h'], $arguments) !== []) {
        echo "Usage: php tools/enhanced/upscale_levels.php EDITION MAP...|--all [--model NAME] [--scale N] [--quality N] [--no-palette] [--force]\n";
        return;
    }

    $positionals = [];
    $flags = [];
    $values = ['model', 'scale', 'quality'];
    while ($arguments !== []) {
        $argument = array_shift($arguments);
        if (!str_starts_with($argument, '--')) {
            $positionals[] = $argument;
            continue;
        }
        $flags[] = $argument;
        if (in_array(substr($argument, 2), $values, true) && $arguments !== []) {
            $flags[] = array_shift($arguments);
        }
    }
    $options = options($flags, ['all', 'no-palette', 'force'], $values);
    $edition = array_shift($positionals) ?? '';
    if (!preg_match('/\A[a-z0-9][a-z0-9._-]*\z/i', $edition)) {
        throw new \InvalidArgumentException('A valid edition name is required.');
    }
    $scale = filter_var($options['scale'] ?? 4, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
    $quality = filter_var($options['quality'] ?? 90, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0, 'max_range' => 100]]);
    if ($scale === false || $quality === false) {
        throw new \InvalidArgumentException('A positive scale and a quality from 0 to 100 are required.');
    }
    foreach ($positionals as $id) {
        if (!ctype_digit($id)) {
            throw new \InvalidArgumentException("Invalid map id: $id");
        }
    }

    $root = dirname(__DIR__, 2);
    $module = $root.'/tools/formats/qmap.php';
    if (!is_file($module)) {
        throw new \RuntimeException('Restore the private Fury format tools before upscaling levels.');
    }
    require_once $module;
    $extracted = extractedEdition($edition);
    $ids = array_map('intval', $positionals);
    if (isset($options['all'])) {
        $ids = [];
        foreach (glob($extracted.'/sky/*.json') ?: [] as $path) {
            $id = basename($path, '.json');
            if (ctype_digit($id)) {
                $ids[] = (int) $id;
            }
        }
        sort($ids, SORT_NUMERIC);
    }
    if ($ids === []) {
        throw new \InvalidArgumentException('Supply map ids, or --all with an edition containing sky records.');
    }
    $out = "$root/godot/assets/$edition/enhanced/levels";
    makeDirectory($out);
    $lock = fopen("$out/.upscale.lock", 'c');
    if ($lock === false || !flock($lock, LOCK_EX)) {
        throw new \RuntimeException("Could not lock $out.");
    }
    try {
        foreach ($ids as $offset => $id) {
            $start = microtime(true);
            if (buildEnhancedLevel($extracted, $out, $id, $options, $scale, $quality)) {
                printf("[%d/%d] level %d: x%d in %.0f s\n", $offset + 1, count($ids), $id, $scale, microtime(true) - $start);
            }
        }
    } finally {
        fclose($lock);
    }
}

try {
    upscaleLevelsCommand(array_slice($argv, 1));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
