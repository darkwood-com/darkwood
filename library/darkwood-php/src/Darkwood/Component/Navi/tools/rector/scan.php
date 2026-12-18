<?php

declare(strict_types=1);

use Rector\CodingStyle\Rector\ArrowFunction\ArrowFunctionDelegatingCallToFirstClassCallableRector;
use Rector\CodingStyle\Rector\FuncCall\FunctionFirstClassCallableRector;
use Rector\Doctrine\Bundle230\Rector\Class_\AddAnnotationToRepositoryRector;
use Rector\Doctrine\Orm36\Rector\MethodCall\ArbitraryJoinWithToOnRector;
use Rector\Doctrine\Orm37\Rector\Attribute\DoctrineOrderByAttributeSortDirectionRector;
use Rector\Doctrine\Orm37\Rector\MethodCall\DoctrineQueryBuilderSortDirectionRector;
use Rector\Php54\Rector\Array_\LongArrayToShortArrayRector;
use Rector\Php55\Rector\String_\StringClassNameToClassConstantRector;
use Rector\Php70\Rector\FuncCall\MultiDirnameRector;
use Rector\Php70\Rector\MethodCall\ThisCallOnStaticMethodToStaticCallRector;
use Rector\Php70\Rector\StmtsAwareInterface\IfIssetToCoalescingRector;
use Rector\Php71\Rector\TryCatch\MultiExceptionCatchRector;
use Rector\Php74\Rector\Assign\NullCoalescingOperatorRector;
use Rector\Php74\Rector\If_\IfToNullCoalescingAssignRector;
use Rector\Php74\Rector\Property\RestoreDefaultNullToNullableTypePropertyRector;
use Rector\Php80\Rector\Catch_\RemoveUnusedVariableInCatchRector;
use Rector\Php80\Rector\Class_\AnnotationToAttributeRector;
use Rector\Php80\Rector\Class_\ClassPropertyAssignToConstructorPromotionRector;
use Rector\Php80\Rector\Class_\StringableForToStringRector;
use Rector\Php80\Rector\FuncCall\ClassOnObjectRector;
use Rector\Php80\Rector\NotIdentical\StrContainsRector;
use Rector\Php80\Rector\Ternary\TernaryToNullsafeCoalesceRector;
use Rector\Php81\Rector\Property\ReadOnlyPropertyRector;
use Rector\Php82\Rector\Class_\ReadOnlyClassRector;
use Rector\Php83\Rector\ClassConst\AddTypeToConstRector;
use Rector\Php83\Rector\Class_\ReadOnlyAnonymousClassRector;
use Rector\Php84\Rector\Foreach_\ForeachToArrayAllRector;
use Rector\Php84\Rector\Foreach_\ForeachToArrayAnyRector;
use Rector\Php84\Rector\Foreach_\ForeachToArrayFindRector;
use Rector\Php84\Rector\FuncCall\AddEscapeArgumentRector;
use Rector\Php85\Rector\ArrayDimFetch\ArrayFirstLastRector;
use Rector\Php85\Rector\FuncCall\OrdSingleByteRector;
use Rector\Php85\Rector\Property\AddOverrideAttributeToOverriddenPropertiesRector;
use Rector\Php86\Rector\FuncCall\MinMaxToClampRector;
use Rector\Removing\Rector\FuncCall\RemoveFuncCallRector;
use Rector\Symfony\Symfony44\Rector\ClassMethod\ConsoleExecuteReturnIntRector;
use Rector\Symfony\Symfony51\Rector\ClassMethod\CommandConstantReturnCodeRector;
use Rector\Symfony\Symfony52\Rector\Attribute\EmailModeToConstantRector;
use Rector\Symfony\Symfony61\Rector\Attribute\RouteRequirementStringToConstantRector;
use Rector\Symfony\Symfony61\Rector\Class_\CommandConfigureToAttributeRector;
use Rector\Symfony\Symfony63\Rector\Class_\ParamAndEnvAttributeRector;
use Rector\Symfony\Symfony73\Rector\Class_\CommandHelpToAttributeRector;
use Rector\Symfony\Symfony80\Rector\Class_\NarrowRateLimiterFactoryAutowiringTypeRector;
use Rector\Symfony\Symfony80\Rector\Class_\RemoveEraseCredentialsRector;
use Rector\Symfony\Symfony82\Rector\Class_\RouteLoaderInterfaceToAttributeRector;
use Rector\TypeDeclaration\Rector\ClassMethod\AddParamTypeDeclarationRector;
use Rector\TypeDeclaration\Rector\ClassMethod\ReturnNeverTypeRector;
use Rector\Visibility\Rector\ClassMethod\ExplicitPublicClassMethodRector;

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

$apply = ['--apply'] === array_slice($argv, 1);
if (!$apply && array_diff(array_slice($argv, 1), ['--json', '--strict'])) {
    throw new InvalidArgumentException('Expected --json or --strict');
}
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
    if (getenv('CI')) {
        throw new RuntimeException('Automatic writing is disabled in CI');
    }
    $process = proc_open([PHP_BINARY, __DIR__ . '/vendor/bin/rector', 'process', '--config', __DIR__ . '/rector.php', ...$sources], [STDIN, STDOUT, STDERR], $pipes);
    exit(proc_close($process));
}

$rector = analyse([__DIR__ . '/vendor/bin/rector', 'process', '--config', __DIR__ . '/rector.php', '--dry-run', '--output-format=json', '--no-progress-bar', ...$sources]);
$stan = analyse([__DIR__ . '/vendor/bin/phpstan', 'analyse', '-c', __DIR__ . '/deprecations.neon', '--no-progress', '--error-format=json', '--memory-limit=1G', ...$sources]);
// Rector selects applicable rules from each project's PHP and framework versions.
$enforced = [
    ArrowFunctionDelegatingCallToFirstClassCallableRector::class,
    FunctionFirstClassCallableRector::class,
    AddAnnotationToRepositoryRector::class,
    ArbitraryJoinWithToOnRector::class,
    DoctrineOrderByAttributeSortDirectionRector::class,
    DoctrineQueryBuilderSortDirectionRector::class,
    LongArrayToShortArrayRector::class,
    StringClassNameToClassConstantRector::class,
    MultiDirnameRector::class,
    ThisCallOnStaticMethodToStaticCallRector::class,
    IfIssetToCoalescingRector::class,
    MultiExceptionCatchRector::class,
    NullCoalescingOperatorRector::class,
    IfToNullCoalescingAssignRector::class,
    RestoreDefaultNullToNullableTypePropertyRector::class,
    RemoveUnusedVariableInCatchRector::class,
    AnnotationToAttributeRector::class,
    ClassPropertyAssignToConstructorPromotionRector::class,
    StringableForToStringRector::class,
    ClassOnObjectRector::class,
    StrContainsRector::class,
    TernaryToNullsafeCoalesceRector::class,
    ReadOnlyPropertyRector::class,
    ReadOnlyClassRector::class,
    AddTypeToConstRector::class,
    ReadOnlyAnonymousClassRector::class,
    ForeachToArrayAllRector::class,
    ForeachToArrayAnyRector::class,
    ForeachToArrayFindRector::class,
    AddEscapeArgumentRector::class,
    ArrayFirstLastRector::class,
    OrdSingleByteRector::class,
    AddOverrideAttributeToOverriddenPropertiesRector::class,
    MinMaxToClampRector::class,
    ConsoleExecuteReturnIntRector::class,
    CommandConstantReturnCodeRector::class,
    EmailModeToConstantRector::class,
    RouteRequirementStringToConstantRector::class,
    CommandConfigureToAttributeRector::class,
    ParamAndEnvAttributeRector::class,
    CommandHelpToAttributeRector::class,
    NarrowRateLimiterFactoryAutowiringTypeRector::class,
    RemoveEraseCredentialsRector::class,
    RouteLoaderInterfaceToAttributeRector::class,
    AddParamTypeDeclarationRector::class,
    ReturnNeverTypeRector::class,
    ExplicitPublicClassMethodRector::class,
];
$blocking = $changes = $deprecated = [];
foreach ($rector['file_diffs'] ?? [] as $diff) {
    $changes[$diff['file']] = $diff['applied_rectors'];
    if (array_intersect($enforced, $diff['applied_rectors'])) {
        $blocking[$diff['file']] = true;
    }
    if (in_array(RemoveFuncCallRector::class, $diff['applied_rectors'], true)
        && preg_match('/^-\s*(?:curl_close|imagedestroy|finfo_close)\(\$\w+\);/m', $diff['diff'])) {
        $blocking[$diff['file']] = true;
    }
}
foreach ($stan['files'] as $file => $info) {
    foreach ($info['messages'] as $message) {
        if (str_contains(strtolower($message['identifier'] ?? ''), 'deprecated')) {
            if (preg_match('/^Call to deprecated function (curl_close|imagedestroy|finfo_close)\(/', $message['message'])) {
                $blocking[substr($file, strlen(getcwd()) + 1)] = true;
            }
            $deprecated[] = [substr($file, strlen(getcwd()) + 1), $message['line'], $message['message']];
        } elseif (!$message['ignorable']) {
            throw new RuntimeException($message['message']);
        }
    }
}
$blocking = array_keys($blocking);
if (in_array('--json', $argv, true)) {
    echo json_encode(compact('blocking', 'changes', 'deprecated', 'drift'), JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES), PHP_EOL;
} else {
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
