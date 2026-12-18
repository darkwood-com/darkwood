<?php

declare(strict_types=1);

use Rector\Config\Level\CodeQualityLevel;
use Rector\Config\Level\DeadCodeLevel;
use Rector\Config\Level\TypeDeclarationLevel;
use Rector\DeadCode\Rector\ClassMethod\RemoveEmptyClassMethodRector;
use Rector\DeadCode\Rector\ClassMethod\RemoveUnusedPublicMethodParameterRector;
use Rector\DeadCode\Rector\Switch_\RemoveDuplicatedCaseInSwitchRector;
use Rector\Removing\Rector\FuncCall\RemoveFuncCallRector;

// Run from the installed project, keeping the tool's Composer graph isolated.
function analyse(array $command): array
{
    $process = proc_open([PHP_BINARY, ...$command], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    if (!is_resource($process)) {
        throw new RuntimeException('Cannot start analyser');
    }
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    $exit = proc_close($process);
    $report = json_decode($output, true, flags: JSON_THROW_ON_ERROR);
    // A proposed diff exits 2 in Rector. PHPStan reports findings with exit 1.
    $expected = !empty($report['file_diffs']) ? 2 : (!empty($report['files']) ? 1 : 0);
    if ($exit !== $expected || !isset($report['totals']['errors']) || $report['totals']['errors'] || !empty($report['errors'])) {
        throw new RuntimeException('Analysis failed: ' . json_encode($report['fatal_errors'] ?? $report['errors'] ?? $exit));
    }

    return $report;
}

$args = array_slice($argv, 1);
$apply = ['--apply-safe'] === $args || ['--apply'] === $args;
$profile = $apply ? 'safe' : 'standard';
$profiles = require __DIR__ . '/profiles.php';
$enforced = array_merge($profiles['safe'], $profiles['reviewed'], ...array_values($profiles['groups']));
if (!$profiles['safe'] || count($enforced) !== count(array_unique($enforced))) {
    throw new LogicException('Expected distinct rules across all enforced lists');
}
// Use the same rule lists as the locked Rector prepared sets.
require_once __DIR__ . '/vendor/autoload.php';
$prepared = array_merge(CodeQualityLevel::RULES, array_keys(CodeQualityLevel::RULES_WITH_CONFIGURATION), DeadCodeLevel::RULES, TypeDeclarationLevel::RULES);
$manual = [
    RemoveUnusedPublicMethodParameterRector::class, // Named arguments and external callbacks.
    RemoveDuplicatedCaseInSwitchRector::class, // Moving a label can change fall-through.
];
$enforced = array_unique(array_merge($enforced, array_diff($prepared, $manual)));
if (array_diff($profiles['safe'], $prepared) || array_diff(array_merge(...array_values($profiles['groups'])), $prepared)) {
    throw new LogicException('Rector prepared sets no longer cover the named profiles. Review the tool lock.');
}
if (!$apply) {
    $selected = false;
    foreach ($args as $arg) {
        if (in_array($arg, ['--json', '--strict'], true)) {
            continue;
        }
        if ($selected || !str_starts_with($arg, '--profile=') || !in_array(substr($arg, 10), ['standard', 'upgrade', 'reviewed', 'safe', 'experimental', 'combined', ...array_keys($profiles['groups']), ...array_keys($profiles['sets'])], true)) {
            throw new InvalidArgumentException('Choose one read-only --profile or use --apply-safe alone');
        }
        $profile = substr($arg, 10);
        $selected = true;
    }
}
// Set the child configuration explicitly, even when the parent environment is untrusted.
putenv('NAVI_RECTOR_PROFILE=' . $profile);
$advisory = isset($profiles['sets'][$profile]) || in_array($profile, ['experimental', 'combined'], true);
if (!is_file('vendor/autoload.php') || !is_file('composer.json')) {
    throw new RuntimeException('Install project dependencies before analysis');
}

// Reflection against a stale vendor tree can suggest deleting valid calls.
$drift = [];
if (is_file('composer.lock')) {
    $lock = json_decode(file_get_contents('composer.lock'), true, flags: JSON_THROW_ON_ERROR);
    $installed = json_decode(file_get_contents('vendor/composer/installed.json'), true, flags: JSON_THROW_ON_ERROR);
    $packages = array_column($installed['packages'], null, 'name');
    foreach ($lock['packages'] as $package) {
        $current = $packages[$package['name']] ?? null;
        if (($current['version'] ?? null) !== $package['version']
            || ($current['source']['reference'] ?? null) !== ($package['source']['reference'] ?? null)) {
            $drift[] = $package['name'];
        }
    }
}
if ($drift && ($apply || getenv('CI'))) {
    throw new RuntimeException('Runtime dependencies differ from composer.lock. Run composer install before analysis.');
}

$sources = array_filter(['src', 'app'], 'is_dir');
if (!$sources) {
    $sources = array_diff(glob('*.php'), ['castor.php']);
    $sources = array_merge($sources, array_filter(['Output', 'jev'], 'is_dir'));
}
if (!$sources) {
    throw new RuntimeException('No application sources found');
}

if ($apply) {
    if (getenv('CI') || getenv('GITHUB_ACTIONS') || getenv('CIRCLECI')) {
        throw new RuntimeException('Automatic writing is disabled in CI');
    }
    if (['--apply'] === $args) {
        fwrite(STDERR, "--apply is restricted to safe rules. Prefer --apply-safe.\n");
    }
    $only = array_map(static fn (string $rule): string => '--only=' . $rule, $profiles['safe']);
    $process = proc_open([PHP_BINARY, __DIR__ . '/vendor/bin/rector', 'process', '--config', __DIR__ . '/rector.php', ...$only, ...$sources], [STDIN, STDOUT, STDERR], $pipes);
    exit(proc_close($process));
}

$rector = analyse([__DIR__ . '/vendor/bin/rector', 'process', '--config', __DIR__ . '/rector.php', '--dry-run', '--output-format=json', '--no-progress-bar', ...$sources]);
$stan = analyse([__DIR__ . '/vendor/bin/phpstan', 'analyse', '-c', __DIR__ . '/deprecations.neon', '--no-progress', '--error-format=json', '--memory-limit=1G', ...$sources]);
// Rector selects applicable rules from each project's PHP and framework versions.
$blocking = $changes = $deprecated = [];
foreach ($rector['file_diffs'] ?? [] as $diff) {
    if ('reviewed' === $profile) {
        $diff['applied_rectors'] = array_values(array_intersect($profiles['reviewed'], $diff['applied_rectors']));
        if (!$diff['applied_rectors']) {
            continue;
        }
    }
    $changes[$diff['file']] = $diff['applied_rectors'];
    $matches = array_intersect($enforced, $diff['applied_rectors']);
    // Uniflow replaces Sylius username generation with a deliberate no-op.
    if ('src/EventListener/DefaultUsernameORMListener.php' === $diff['file']) {
        $matches = array_diff($matches, [RemoveEmptyClassMethodRector::class]);
    }
    if ($matches) {
        $blocking[$diff['file']] = true;
    }
    if (in_array(RemoveFuncCallRector::class, $diff['applied_rectors'], true)
        && preg_match('/^-\s*(?:curl_close|imagedestroy|finfo_close)\(\$\w+\);/m', $diff['diff'])) {
        $blocking[$diff['file']] = true;
    }
}
$interactions = $advisory ? array_keys($blocking) : [];
// Advisory profiles relax Rector only. Application deprecations still block.
$blocking = $advisory ? [] : $blocking;
// Pending Mollie 4 migration. Match only these two trait consumers in Uniflow.
$pendingMollie = basename(getcwd()) === 'uniflow' ? [
    'src/Entity/Order/Order.php' => 'Usage of deprecated trait Sylius\MolliePlugin\Entity\RecurringOrderTrait in class App\Entity\Order\Order:',
    'src/Entity/Product/ProductVariant.php' => 'Usage of deprecated trait Sylius\MolliePlugin\Entity\RecurringProductVariantTrait in class App\Entity\Product\ProductVariant:',
] : [];
foreach ($stan['files'] as $file => $info) {
    foreach ($info['messages'] as $message) {
        if (str_contains(strtolower($message['identifier'] ?? ''), 'deprecated')) {
            $path = substr($file, strlen(getcwd()) + 1);
            $deprecated[] = [$path, $message['line'], $message['message']];
            if (isset($pendingMollie[$path]) && $pendingMollie[$path] === explode("\n", $message['message'], 2)[0]) {
                unset($pendingMollie[$path]);
            } else {
                $blocking[$path] = true;
            }
        } elseif (!$message['ignorable']) {
            throw new RuntimeException($message['message']);
        }
    }
}
$blocking = array_keys($blocking);
if (in_array('--json', $argv, true)) {
    echo json_encode(compact('profile', 'interactions', 'blocking', 'changes', 'deprecated', 'drift'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
} else {
    printf("Profile: %s (%d advisory interactions)\n", $profile, count($interactions));
    if ($drift) {
        printf("Warning: %d dependencies differ from composer.lock. Findings are provisional.\n", count($drift));
    }
    printf("Rector: %d files, PHPStan: %d deprecations\n", count($changes), count($deprecated));
    foreach ($changes as $file => $rules) {
        printf("  %s %s\n", $file, implode(', ', $rules));
    }
    foreach ($deprecated as [$file, $line, $message]) {
        printf("  %s:%d %s\n", $file, $line, str_replace(["\r", "\n"], ' ', $message));
    }
}
if ($blocking && !in_array('--json', $argv, true)) {
    fwrite(STDERR, 'Blocking modernization findings in ' . implode(', ', $blocking) . PHP_EOL);
}
exit($blocking || (in_array('--strict', $argv, true) && ($changes || $deprecated || $drift)) ? 1 : 0);
