<?php

declare(strict_types=1);

// Project-specific checks always win over the common defaults.
function naviDefaults(string $directory, array $checks): array
{
    for ($path = $directory; '.' !== $path; $path = dirname($path)) {
        if (is_file($path . '/ARCHIVE.md')) {
            return [];
        }
    }

    $defaults = [];
    if (is_dir($directory . '/src') || is_dir($directory . '/app') || glob($directory . '/*.php')) {
        foreach (['phpstan', 'php-cs-fixer', 'phpunit'] as $tool) {
            if (empty($checks[$tool])) {
                $defaults[] = $tool;
            }
        }
    }
    $symfony = (is_file($directory . '/bin/console') && is_file($directory . '/config/bundles.php'))
        || 'symfony-bundle' === (json_decode(file_get_contents($directory . '/composer.json'), true, flags: JSON_THROW_ON_ERROR)['type'] ?? null);
    if ($symfony && empty($checks['symfony-lsp'])) {
        $defaults[] = 'symfony-lsp';
    }

    return $defaults;
}

function naviHasTwig(string $directory): bool
{
    static $owners = null;
    if (null === $owners) {
        require_once __DIR__ . '/../twig-cs-fixer/files.php';
        $owners = [];
        foreach (naviTwigFiles(true) as $file) {
            for ($dir = dirname($file); '.' !== $dir; $dir = dirname($dir)) {
                if (is_file($dir . '/composer.json')) {
                    $owners[$dir] = true;

                    break;
                }
            }
        }
    }

    return isset($owners[$directory]);
}

function naviHasSchema(string $directory): bool
{
    $entities = $directory . '/src/Entity';
    if (!is_dir($entities) || !is_file($directory . '/config/packages/doctrine.yaml')
        || !is_file($directory . '/bin/console') || is_file($directory . '/ARCHIVE.md')) {
        return false;
    }

    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($entities, FilesystemIterator::SKIP_DOTS)) as $file) {
        if ('php' === $file->getExtension()) {
            return true;
        }
    }

    return false;
}
