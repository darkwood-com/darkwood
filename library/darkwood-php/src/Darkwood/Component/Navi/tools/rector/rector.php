<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

$composer = json_decode(file_get_contents('composer.json'), true, flags: JSON_THROW_ON_ERROR);
$config = RectorConfig::configure()
    ->withCache(cacheDirectory: sys_get_temp_dir() . '/navi-rector-' . hash('sha256', getcwd()))
    ->withSkip(['*/vendor/*', '*/fixtures/*'])
    ->withComposerBased(symfony: true, doctrine: true, twig: true)
    ->withoutParallel()
;

// Legacy tools without a declared minimum use the monorepo CI target.
return isset($composer['require']['php']) ? $config->withPhpSets() : $config->withPhpSets(php86: true);
