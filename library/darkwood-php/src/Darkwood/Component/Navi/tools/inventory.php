<?php

declare(strict_types=1);

// Read tracked paths and a previously generated CI matrix, never execute a target card.
if ($argc < 3 || $argc > 4 || (isset($argv[3]) && '--json' !== $argv[3])) {
    fwrite(STDERR, "Usage: php inventory.php REPOSITORY MATRIX.json [--json]\n");
    exit(2);
}

function readInventoryJson(string $path): array
{
    return json_decode(file_get_contents($path), true, flags: JSON_THROW_ON_ERROR);
}

$matrix = readInventoryJson($argv[2])['include'] ?? throw new RuntimeException('Invalid CI matrix');
if (!chdir($argv[1])) {
    exit(1);
}
$cards = [];
foreach (readInventoryJson('tags.json')['projects'] as $project) {
    $cards[$project['path']] = [
        'id' => $project['id'],
        'status' => $project['status'],
        'tools' => [],
        'composer' => [],
        'runtimes' => [],
        'ci' => [],
    ];
}
$tracked = shell_exec('git ls-files -z -- library');
if (!$tracked) {
    throw new RuntimeException('Cannot enumerate tracked files');
}
function cardPath(string $path, array $cards): ?string
{
    while ('.' !== $path && '/' !== $path) {
        if (isset($cards[$path])) {
            return $path;
        }
        $path = dirname($path);
    }

    return null;
}
foreach (explode("\0", $tracked) as $file) {
    if ('' === $file || preg_match('~/(vendor|node_modules|var|cache|dist|build|fixtures)/~', $file)) {
        continue;
    }
    $path = cardPath(dirname($file), $cards);
    if (null === $path) {
        continue;
    }
    $relative = substr($file, strlen($path) + 1);
    if (preg_match('~(?:^|/)tools/([^/]+)~', $relative, $match)) {
        $cards[$path]['tools'][$match[1]] = true;
        if ('composer.json' === basename($file)) {
            $cards[$path]['composer'][] = dirname($relative);
        }
    } elseif (in_array(basename($file), ['composer.json', 'package.json', 'project.godot', 'flake.nix', 'castor.php', 'Makefile', 'Cargo.toml', 'pyproject.toml'], true)) {
        $cards[$path]['runtimes'][basename($file)] = true;
    }
}
foreach ($matrix as $job) {
    $dir = $job['directory'];
    $path = cardPath($dir, $cards) ?? throw new RuntimeException("Uncatalogued CI directory {$dir}");
    $checks = ['composer'];
    foreach (['php-cs-fixer', 'phpstan', 'phpunit', 'symfony-lsp', 'rector', 'deprecations', 'twig-cs-fixer', 'doctrine-schema'] as $tool) {
        if ($job[$tool] ?? false) {
            $checks[] = $tool;
        }
    }
    $cards[$path]['ci'][$dir] = $checks;
}
ksort($cards);
foreach ($cards as $path => $row) {
    foreach (['tools', 'runtimes'] as $key) {
        $cards[$path][$key] = array_keys($row[$key]);
        sort($cards[$path][$key]);
    }
    if (!isset($argv[3])) {
        printf("%s [%s] tools=%s isolated=%d\n", $path, $row['status'], implode(',', $cards[$path]['tools']) ?: '-', count($row['composer']));
        foreach ($row['ci'] as $dir => $checks) {
            printf("  %s  %s\n", $dir, implode(' ', $checks));
        }
    }
}
if (isset($argv[3])) {
    echo json_encode($cards, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), "\n";
}
