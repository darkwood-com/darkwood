<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;

$composer = json_decode(file_get_contents('composer.json'), true, flags: JSON_THROW_ON_ERROR);
$profiles = require __DIR__ . '/profiles.php';
$profile = getenv('NAVI_RECTOR_PROFILE') ?: 'standard';
$config = RectorConfig::configure()
    ->withCache(cacheDirectory: sys_get_temp_dir() . '/navi-rector-' . hash('sha256', $profile . ':' . getcwd()))
    ->withSkip(['*/vendor/*', '*/fixtures/*'])
    ->withoutParallel()
;

if (isset($profiles['groups'][$profile])) {
    return $config->withRules($profiles['groups'][$profile]);
}
if ('safe' === $profile) {
    return $config->withRules($profiles['safe']);
}
if (in_array($profile, ['experimental', 'combined'], true)) {
    $config->withPreparedSets(...$profiles['experimental']);
    if ('experimental' === $profile) {
        return $config;
    }
}
// The combined prepared sets already include the explicit lists on this lock.
if ('standard' === $profile) {
    $config->withRules(array_merge($profiles['safe'], ...array_values($profiles['groups'])));
}
$config->withComposerBased(symfony: true, doctrine: true, twig: true);

// Legacy tools without a declared minimum use the monorepo CI target.
return isset($composer['require']['php']) ? $config->withPhpSets() : $config->withPhpSets(php86: true);
