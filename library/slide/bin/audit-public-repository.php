#!/usr/bin/env php
<?php

declare(strict_types=1);

use Symfony\Component\Process\Exception\ExceptionInterface as ProcessException;
use Symfony\Component\Process\Process;

require dirname(__DIR__).'/vendor/autoload.php';

$options = getopt('', ['scanner:', 'public-summary:', 'help'], $argumentIndex);
if (isset($options['help'])) {
    echo "Usage: php bin/audit-public-repository.php [--scanner PATH] [--public-summary PATH]\n";
    exit(0);
}
if ($argumentIndex !== $argc) {
    fwrite(STDERR, "Unexpected argument. See --help.\n");
    exit(2);
}
$scanner = $options['scanner'] ?? 'gitleaks';
$root = dirname(__DIR__);

function process(array $command, string $cwd): Process
{
    return (new Process($command, $cwd))->setTimeout(null);
}

function git(string $root, string ...$arguments): string
{
    return process(['git', ...$arguments], $root)->mustRun()->getOutput();
}

function gitPaths(string $root, string ...$arguments): array
{
    return array_values(array_filter(explode("\0", git($root, 'ls-files', '-z', ...$arguments)), 'strlen'));
}

function privateDirectory(string $path): void
{
    if (!is_dir($path) && !mkdir($path, 0700, true) && !is_dir($path)) {
        throw new RuntimeException('Cannot create private audit directory.');
    }
    if (!chmod($path, 0700)) {
        throw new RuntimeException('Cannot set private audit directory permissions.');
    }
}

function forbidden(string $path): bool
{
    $privateReports = [
        'publication-report.json', 'publication-report.html', 'publication-static-exports.json',
        'publication-static-validation.json', 'publication-download-cache.json', 'publication-manual-actions.json',
        'publication-provider-blockers.json', 'publication-verification.json', 'speakerdeck-account-audit.json',
        'slideshare-account-audit.json',
    ];
    $name = basename($path);

    return (str_starts_with($name, '.env') && $path !== '.env.example')
        || $path === 'database/publication-registry.json'
        || (dirname($path) === 'docs' && in_array($name, $privateReports, true))
        || (str_starts_with($path, 'storage/') && $name !== '.gitignore')
        || in_array($name, ['id_rsa', 'id_ed25519', 'id_ecdsa', 'id_dsa', 'auth.json'], true)
        || in_array('.ssh', explode('/', $path), true)
        || str_ends_with($name, '.sql.gz')
        || str_ends_with($name, '.dump.gz')
        || str_contains($name, '.sqlite')
        || str_contains($name, '.log.')
        || in_array(strtolower(pathinfo($name, PATHINFO_EXTENSION)), [
            'pem', 'key', 'p12', 'pfx', 'sqlite', 'sql', 'dump', 'log', 'ppk', 'jks', 'keystore',
        ], true);
}

function removeSnapshot(string $snapshot): void
{
    if (!is_dir($snapshot)) {
        return;
    }
    $entries = new RecursiveIteratorIterator(
        new RecursiveDirectoryIterator($snapshot, FilesystemIterator::SKIP_DOTS),
        RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($entries as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($snapshot);
}

umask(0077);
$private = $root.'/storage/app/private/security';
$reportDirectory = $private.'/audit-'.bin2hex(random_bytes(12));
privateDirectory($private);
privateDirectory($reportDirectory);

$indexed = gitPaths($root, '--cached');
$working = array_values(array_unique([...$indexed, ...gitPaths($root, '--others', '--exclude-standard')]));
$violations = array_values(array_filter($working, 'forbidden'));
sort($violations, SORT_STRING);
$summary = [
    'checked_at' => gmdate(DATE_ATOM),
    'head' => trim(git($root, 'rev-parse', 'HEAD')),
    'reachable_commits' => (int) git($root, 'rev-list', '--all', '--count'),
    'indexed_files' => count(array_unique($indexed)),
    'working_files' => count($working),
    'boundary_violations' => $violations,
    'scans' => [],
];

$snapshot = $reportDirectory.'/working-snapshot';
try {
    $summary['scanner'] = 'gitleaks '.trim(process([$scanner, 'version'], $root)->mustRun()->getOutput());
    privateDirectory($snapshot);
    foreach ($working as $name) {
        $source = $root.'/'.$name;
        if (is_link($source) || !is_file($source)) {
            continue;
        }
        $target = $snapshot.'/'.$name;
        privateDirectory(dirname($target));
        if (!copy($source, $target) || !chmod($target, 0600)) {
            throw new RuntimeException('Cannot create private worktree snapshot.');
        }
    }

    $scopes = [
        'history' => ['git', '--log-opts=--all --full-history', $root],
        'index' => ['git', '--pre-commit', '--staged', $root],
        'worktree' => ['dir', $snapshot],
    ];
    foreach ($scopes as $scope => $arguments) {
        $report = $reportDirectory.'/'.$scope.'.json';
        $code = process([
            $scanner, ...$arguments, '--redact=100', '--no-banner', '--no-color',
            '--log-level=error', '--report-format=json', '--report-path='.$report,
        ], $root)->run();
        $findings = [];
        if (is_file($report)) {
            chmod($report, 0600);
            $findings = json_decode(file_get_contents($report), true, flags: JSON_THROW_ON_ERROR) ?? [];
            if (!is_array($findings) || !array_is_list($findings)) {
                throw new RuntimeException('Scanner report is not a findings list.');
            }
        }
        $summary['scans'][] = ['scope' => $scope, 'exit_code' => $code, 'finding_count' => count($findings)];
    }
} catch (ProcessException|RuntimeException|JsonException) {
    $summary['scanner_error'] = 'scanner_unavailable_or_failed';
} finally {
    removeSnapshot($snapshot);
}

$summary['passed'] = $violations === []
    && !isset($summary['scanner_error'])
    && count($summary['scans']) === 3;
foreach ($summary['scans'] as $scan) {
    $summary['passed'] = $summary['passed'] && $scan['exit_code'] === 0 && $scan['finding_count'] === 0;
}

$json = json_encode($summary, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR)."\n";
if (file_put_contents($reportDirectory.'/summary.json', $json) === false
    || (isset($options['public-summary']) && file_put_contents($options['public-summary'], $json) === false)) {
    fwrite(STDERR, "Cannot write audit summary.\n");
    exit(1);
}
echo $json;
exit($summary['passed'] ? 0 : 1);
