#!/usr/bin/env php
<?php

declare(strict_types=1);

/** @param resource $stream */
function readBytes($stream, int $length): string
{
    if ($length === 0) {
        return '';
    }
    $bytes = fread($stream, $length);
    if ($bytes === false || strlen($bytes) !== $length) {
        throw new RuntimeException('Unexpected end of PSD data.');
    }

    return $bytes;
}

function decodePackBits(string $encoded, int $width): string
{
    $row = '';
    $length = strlen($encoded);
    for ($position = 0; $position < $length;) {
        $command = ord($encoded[$position++]);
        if ($command < 128) {
            $count = $command + 1;
            if ($position + $count > $length) {
                throw new RuntimeException('Truncated PSD literal run.');
            }
            $row .= substr($encoded, $position, $count);
            $position += $count;
        } elseif ($command > 128) {
            if ($position >= $length) {
                throw new RuntimeException('Truncated PSD repeated run.');
            }
            $row .= str_repeat($encoded[$position++], 257 - $command);
        }
        if (strlen($row) > $width) {
            throw new RuntimeException('PSD row exceeds its declared width.');
        }
    }
    if (strlen($row) !== $width) {
        throw new RuntimeException('PSD row does not match its declared width.');
    }

    return $row;
}

function pngChunk(string $type, string $data): string
{
    $payload = $type.$data;

    return pack('N', strlen($data)).$payload.hash('crc32b', $payload, true);
}

function extractAtlas(string $source, string $target): void
{
    $stream = fopen($source, 'rb');
    if ($stream === false) {
        throw new RuntimeException('Cannot open PSD source.');
    }
    try {
        $header = unpack('a4magic/nversion/x6/nchannels/Nheight/Nwidth/ndepth/nmode', readBytes($stream, 26));
        ['width' => $width, 'height' => $height, 'channels' => $channels] = $header;
        if ($header['magic'] !== '8BPS' || $header['version'] !== 1 || $header['depth'] !== 8
            || $header['mode'] !== 3 || $channels < 4 || $channels > 56
            || $height < 1 || $width < 1 || $width * $height > 16_000_000) {
            throw new RuntimeException('Expected an 8-bit RGB PSD atlas with merged transparency.');
        }

        // Skip color data and image resources. The design masters are authored in sRGB.
        for ($section = 0; $section < 2; $section++) {
            $length = unpack('N', readBytes($stream, 4))[1];
            if (fseek($stream, $length, SEEK_CUR) !== 0) {
                throw new RuntimeException('Cannot seek to PSD layer data.');
            }
        }
        $layerBytes = unpack('N', readBytes($stream, 4))[1];
        $endOfLayers = ftell($stream) + $layerBytes;
        if ($layerBytes < 6 || unpack('N', readBytes($stream, 4))[1] < 2
            || (unpack('n', readBytes($stream, 2))[1] & 0x8000) === 0
            || fseek($stream, $endOfLayers) !== 0) {
            throw new RuntimeException('The first extra channel must carry the merged alpha.');
        }

        $compression = unpack('n', readBytes($stream, 2))[1];
        $planes = [];
        if ($compression === 0) {
            for ($channel = 0; $channel < 4; $channel++) {
                $planes[] = readBytes($stream, $width * $height);
            }
        } elseif ($compression === 1) {
            $rowLengths = array_values(unpack('n*', readBytes($stream, $channels * $height * 2)));
            for ($channel = 0; $channel < 4; $channel++) {
                $plane = '';
                for ($row = 0; $row < $height; $row++) {
                    $plane .= decodePackBits(readBytes($stream, $rowLengths[$channel * $height + $row]), $width);
                }
                $planes[] = $plane;
            }
        } else {
            throw new RuntimeException('Expected raw or PackBits-compressed PSD image data.');
        }
    } finally {
        fclose($stream);
    }

    [$red, $green, $blue, $alpha] = $planes;
    $lines = '';
    for ($y = 0; $y < $height; $y++) {
        $line = "\0";
        for ($x = 0; $x < $width; $x++) {
            $index = $y * $width + $x;
            $opacity = ord($alpha[$index]);
            // The merged PSD RGB channels are stored over white. Undo the matte.
            if ($opacity > 0 && $opacity < 255) {
                foreach ([$red[$index], $green[$index], $blue[$index]] as $component) {
                    $value = intdiv((ord($component) + $opacity - 255) * 255, $opacity);
                    $line .= chr(max(0, $value));
                }
            } else {
                $line .= $red[$index].$green[$index].$blue[$index];
            }
            $line .= $alpha[$index];
        }
        $lines .= $line;
    }

    $compressed = gzcompress($lines, 6);
    if ($compressed === false) {
        throw new RuntimeException('Cannot compress PNG pixel data.');
    }
    $png = "\x89PNG\r\n\x1a\n".pngChunk('IHDR', pack('NNCCCCC', $width, $height, 8, 6, 0, 0, 0))
        .pngChunk('IDAT', $compressed).pngChunk('IEND', '');
    $directory = dirname($target);
    if (!is_dir($directory) && !mkdir($directory, 0755, true) && !is_dir($directory)) {
        throw new RuntimeException('Cannot create atlas output directory.');
    }
    $temporary = tempnam($directory, '.atlas-');
    if ($temporary === false) {
        throw new RuntimeException('Cannot create a temporary PNG.');
    }
    try {
        $mode = is_file($target) ? fileperms($target) & 0777 : 0666 & ~umask();
        if (file_put_contents($temporary, $png) !== strlen($png) || !chmod($temporary, $mode) || !rename($temporary, $target)) {
            throw new RuntimeException('Cannot replace atlas PNG.');
        }
    } finally {
        if (is_file($temporary)) {
            unlink($temporary);
        }
    }
}

$options = getopt('', ['output:', 'help'], $argumentIndex);
if (isset($options['help'])) {
    echo "Usage: php Godot/tools/extract_assets.php [--output DIRECTORY]\n";
    exit(0);
}
if ($argumentIndex !== $argc) {
    fwrite(STDERR, "Unexpected argument. See --help.\n");
    exit(2);
}

$sourceRoot = dirname(__DIR__, 2).'/Design/960x640';
$targetRoot = $options['output'] ?? dirname(__DIR__).'/assets';
$atlases = [
    'ui', 'themes/chinese', 'themes/classic', 'themes/polkadots', 'themes/seamless', 'themes/shullshearts',
    'themes/splash', 'themes/spring', 'themes/stripes', 'themes/vivid',
];
foreach ($atlases as $atlas) {
    try {
        extractAtlas($sourceRoot.'/'.$atlas.'.psd', $targetRoot.'/'.$atlas.'.png');
    } catch (RuntimeException $error) {
        fwrite(STDERR, "$atlas: {$error->getMessage()}\n");
        exit(1);
    }
}
echo "done\n";
