<?php

declare(strict_types=1);

namespace Fury\Tools;

use RuntimeException;
use Throwable;

require_once __DIR__.'/cli.php';

function copyGameAsset(string $source, string $destination): void
{
    makeDirectory(dirname($destination));
    if (!copy($source, $destination)) {
        throw new RuntimeException("Cannot copy $source.");
    }
}

function buildLevelReferences(string $root, string $source, string $destination): void
{
    $module = $root.'/tools/formats/tiny.php';
    if (!is_file($module)) {
        throw new RuntimeException('Restore the private Fury format tools before building level references.');
    }
    require_once $module;
    $refs = (object) [];
    $paths = glob($source.'/sky/*.json') ?: [];
    usort($paths, static fn (string $a, string $b): int => (int) basename($a, '.json') <=> (int) basename($b, '.json'));
    $tables = new \Fury\Formats\SkyTables(basename($source), $source);
    foreach ($paths as $path) {
        $sky = \Fury\Formats\readResourceJson($path);
        $refs->{(string) $sky['level']} = \Fury\Formats\levelReference($source, $sky, $tables);
    }
    // Keys and values contain only identifiers, hex hashes and integers.
    $reference = strtr(json_encode($refs, JSON_THROW_ON_ERROR), [',' => ', ', ':' => ': '])."\n";
    if (file_put_contents($destination.'/level_reference.json', $reference) !== strlen($reference)) {
        throw new RuntimeException('Cannot write the level reference table.');
    }
}

function buildGameAssets(string $root, string $source, string $name): void
{
    if (!preg_match('/\A[a-z0-9][a-z0-9._-]*\z/i', $name)) {
        throw new RuntimeException('Invalid corpus name.');
    }
    $source = realpath($source);
    if ($source === false || !is_file($source.'/forks.json')) {
        throw new RuntimeException('An extracted edition (tools/extract.php) is needed.');
    }
    $forks = json_decode(file_get_contents($source.'/forks.json'), true, flags: JSON_THROW_ON_ERROR);
    $parent = $root.'/godot/assets';
    makeDirectory($parent);
    $destination = $parent.'/'.$name;
    if (is_link($destination) || (file_exists($destination) && !is_dir($destination))) {
        throw new RuntimeException("Unsafe asset destination $destination.");
    }

    $stage = temporaryDirectory($parent, '.asset-build-');
    $backup = null;
    try {
        foreach (['resource_fork.bin', 'data_fork.bin', 'resources.json', 'forks.json'] as $nameToCopy) {
            if (is_file($source.'/'.$nameToCopy)) {
                copyGameAsset($source.'/'.$nameToCopy, $stage.'/'.$nameToCopy);
            }
        }
        foreach (['resource_fork.bin' => 'resource_fork', 'data_fork.bin' => 'data_fork'] as $nameToCheck => $key) {
            $asset = $stage.'/'.$nameToCheck;
            if (is_file($asset) && hash_file('sha256', $asset) !== ($forks[$key]['sha256'] ?? null)) {
                throw new RuntimeException("$nameToCheck: SHA-256 differs from forks.json.");
            }
        }
        if (is_file($source.'/unpacked/index.json')) {
            copyGameAsset($source.'/unpacked/index.json', $stage.'/q_unpack_reference.json');
        }
        if (is_dir($source.'/sky')) {
            buildLevelReferences($root, $source, $stage);
        }
        $images = glob($source.'/*/*.png') ?: [];
        foreach ($images as $image) {
            copyGameAsset($image, $stage.'/'.basename(dirname($image)).'/'.basename($image));
        }

        if (is_dir($destination)) {
            $backup = $parent.'/.asset-previous-'.bin2hex(random_bytes(6));
            if (!rename($destination, $backup)) {
                $backup = null;
                throw new RuntimeException('Cannot stage the previous asset directory.');
            }
        }
        if (!rename($stage, $destination)) {
            throw new RuntimeException('Cannot install the verified assets.');
        }
    } catch (Throwable $exception) {
        if ($backup !== null && !file_exists($destination) && !rename($backup, $destination)) {
            throw new RuntimeException("Could not restore the previous asset directory at $backup.", previous: $exception);
        }
        throw $exception;
    } finally {
        if (is_dir($stage)) {
            removeDirectory($stage);
        }
    }
    if ($backup !== null) {
        removeDirectory($backup);
    }

    printf("godot/assets/%s: forks verified, %d PNG\n", $name, count($images));
}

function buildAssetsCommand(array $args): void
{
    $root = dirname(__DIR__);
    if (in_array('--help', $args, true) || in_array('-h', $args, true)) {
        echo "Usage: php tools/build_assets.php [EDITION] [--from DIRECTORY] [--name CORPUS]\n";
        return;
    }
    $edition = null;
    $flags = [];
    for ($i = 0; $i < count($args); ++$i) {
        $arg = $args[$i];
        if (!str_starts_with($arg, '--') && $edition === null) {
            $edition = $arg;
            continue;
        }
        [$name, $value] = array_pad(explode('=', $arg, 2), 2, null);
        if (!in_array($name, ['--from', '--name'], true)) {
            throw new RuntimeException("Unknown asset option $name.");
        }
        $flags[$name] = $value ?? $args[++$i] ?? throw new RuntimeException("Missing value for $name.");
    }
    $source = $flags['--from'] ?? ($edition !== null ? $root.'/sources/extracted/'.$edition : null);
    $name = $flags['--name'] ?? $edition;
    if ($source === null || $name === null) {
        throw new RuntimeException('Specify an edition or supply both --from and --name.');
    }
    buildGameAssets($root, $source, $name);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        buildAssetsCommand(array_slice($argv, 1));
    } catch (Throwable $exception) {
        fwrite(STDERR, $exception->getMessage().PHP_EOL);
        exit(1);
    }
}
