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
