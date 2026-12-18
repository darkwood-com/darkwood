<?php

declare(strict_types=1);

use Rector\Config\RectorConfig;
use Rector\DeadCode\Rector\Property\RemoveDefaultValueFromAssignedPropertyRector;
use Rector\Php71\Rector\FuncCall\RemoveExtraParametersRector;
use Rector\TypeDeclaration\Rector\StmtsAwareInterface\SafeDeclareStrictTypesRector;

$composer = json_decode(file_get_contents('composer.json'), true, flags: JSON_THROW_ON_ERROR);
$profiles = require __DIR__ . '/profiles.php';
$profile = getenv('NAVI_RECTOR_PROFILE') ?: 'standard';
$skip = ['*/vendor/*', '*/fixtures/*'];
if ('darkwood/ai-jev-platform' === ($composer['name'] ?? null)) {
    // The bridge follows Symfony AI's enforced non-strict coding standard.
    $skip[] = SafeDeclareStrictTypesRector::class;
}
if ('darkwood/flow' === ($composer['name'] ?? null)) {
    // OpenSwoole requires the timer ID, even when extension reflection reports zero arguments.
    $skip[RemoveExtraParametersRector::class] = ['*/src/Driver/SwooleDriver.php'];
}
// Doctrine can hydrate entities without calling their constructors.
$skip[RemoveDefaultValueFromAssignedPropertyRector::class] = ['*/src/Entity/*'];
$config = RectorConfig::configure()
    ->withCache(cacheDirectory: sys_get_temp_dir() . '/navi-rector-' . hash('sha256', $profile . ':' . getcwd()))
    ->withSkip($skip)
    ->withoutParallel()
;

if (isset($profiles['sets'][$profile])) {
    return $config->withPreparedSets(...[$profiles['sets'][$profile] => true]);
}
if (isset($profiles['groups'][$profile])) {
    return $config->withRules($profiles['groups'][$profile]);
}
if ('safe' === $profile) {
    return $config->withRules($profiles['safe']);
}
if (in_array($profile, ['experimental', 'combined'], true)) {
    $config->withPreparedSets(...array_fill_keys($profiles['sets'], true));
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
