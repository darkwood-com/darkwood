#!/usr/bin/env php
<?php

declare(strict_types=1);

use function Hellcats\MacResources\readFile;

require_once dirname(__DIR__).'/decomp/c_source.php';

const SYNC_STATUSES = ['BLOCKED', 'NOT_PORTED', 'PORTED_UNVERIFIED', 'PORTING', 'SOURCE_CHANGED', 'VERIFIED'];

function extractFunction(string $source, string $name): string
{
    $prefix = '^[^\n]*\b'.preg_quote($name, '~').'\b';
    // The order of these matches is part of the stored source hash format.
    $patterns = [
        '~'.$prefix.'[^\n]*\([^;\n]*\)[^\n]*$~m',
        '~'.$prefix.'[^\n]*\([^;{}]*?\)[^\n;{}]*$(?=\s*\{)~m',
        '~'.$prefix.'[^\n]*\((?:/\*.*?\*/|[^;{}/])*?\)[^\n;{}]*$(?=\s*\{)~ms',
        '~'.$prefix.'[^\n(]*\n\s*\([^;{}]*?\)[^\n;{}]*$(?=\s*\{)~m',
    ];
    foreach ($patterns as $pattern) {
        if (preg_match_all($pattern, $source, $matches, PREG_OFFSET_CAPTURE) === false) {
            throw new RuntimeException('Cannot scan function definitions: '.preg_last_error_msg());
        }
        foreach ($matches[0] as [$signature, $start]) {
            if (preg_match('~^\s*(?:\*|/\*|//)~', $signature)) {
                continue;
            }
            $after = $start + strlen($signature);
            $brace = strpos($source, '{', $after);
            if ($brace === false || trim(substr($source, $after, $brace - $after)) !== '') {
                continue;
            }
            try {
                $end = matchBrace($source, $brace);
            } catch (RuntimeException) {
                continue;
            }

            return str_replace("\r\n", "\n", substr($source, $start, $end + 1 - $start));
        }
    }

    throw new InvalidArgumentException("function definition not found: $name");
}

function syncJson(string $path): array
{
    return json_decode(readFile($path), associative: true, flags: JSON_THROW_ON_ERROR);
}

/** @return array{array, array}|null */
function runtimeMethodMaps(string $root): ?array
{
    $data = $root.'/godot/original/mac/data';
    $segment = $data.'/segment_methods.json';
    $overlay = $data.'/overlay_methods.json';
    if (!is_file($segment) || !is_file($overlay)) {
        return null;
    }

    $byAddress = [];
    foreach (syncJson($overlay) as $address => $method) {
        $byAddress[hexdec((string) $address)] = $method;
    }

    return [syncJson($segment), $byAddress];
}

function runtimeDispatches(array $maps, array $row): bool
{
    $address = hexdec($row['source_address']);
    if (preg_match('~/ID0(\d)\.gd$~', $row['target_file'], $segment)) {
        $method = $maps[0][$segment[1]]['0x'.dechex($address)] ?? null;
    } else {
        $method = $maps[1][$address - 0x20] ?? null;
    }

    return $method === $row['target_function'];
}

function flagMismatch(string $identity, string $field, bool $recorded, bool $observed, string $evidence): string
{
    return sprintf('%s: %s is %s, %s %s', $identity, $field, $recorded ? 'True' : 'False', $evidence, $observed ? 'True' : 'False');
}

/** @return array{array, list<string>} */
function checkSync(string $manifestPath, string $root): array
{
    $rows = syncJson($manifestPath)['functions'] ?? [];
    $methods = runtimeMethodMaps($root);
    $coveragePath = $root.'/godot/tests/original/mac/fixtures/smoke_coverage.json';
    $covered = is_file($coveragePath) ? array_fill_keys(syncJson($coveragePath), true) : null;
    $inventoryPath = $root.'/docs/DECOMPILATION_INVENTORY.json';
    $total = is_file($inventoryPath) ? (int) (syncJson($inventoryPath)['total'] ?? 0) : 0;
    $report = [
        'decompiled_functions' => $total,
        'mapped_functions' => count($rows),
        'not_ported_functions' => max(0, $total - count($rows)),
        'status_counts' => array_fill_keys(SYNC_STATUSES, 0),
        'with_deterministic_tests' => 0,
        'structurally_verified' => 0,
        'behaviorally_verified' => 0,
        'integrated' => 0,
        'runtime_verified' => 0,
        'source_changed' => 0,
    ];
    $errors = [];
    $sourceContents = [];
    $targetContents = [];
    foreach ($rows as $row) {
        $identity = ($row['source_file'] ?? 'None').'::'.($row['source_function'] ?? 'None');
        $status = $row['translation_status'] ?? null;
        if (!is_string($status) || !isset($report['status_counts'][$status])) {
            $value = is_string($status) ? "'$status'" : ($status === null ? 'None' : var_export($status, true));
            $errors[] = "$identity: invalid translation_status $value";
            continue;
        }
        ++$report['status_counts'][$status];

        $source = $root.'/'.$row['source_file'];
        $target = $root.'/'.$row['target_file'];
        if (!is_file($source)) {
            $errors[] = "$identity: missing source file";
            continue;
        }
        try {
            $sourceContents[$source] ??= sourceText($source);
            $body = extractFunction($sourceContents[$source], $row['source_function']);
        } catch (InvalidArgumentException $exception) {
            $errors[] = "$identity: ".$exception->getMessage();
            continue;
        }
        $hash = hash('sha256', $body);
        $expectedHash = $row['source_sha256'] ?? 'None';
        if ($hash !== $expectedHash) {
            $errors[] = "$identity: SOURCE_CHANGED expected=$expectedHash actual=$hash";
            ++$report['source_changed'];
        }

        if (!is_file($target)) {
            $errors[] = "$identity: missing target file";
        } else {
            $name = preg_quote($row['target_function'], '~');
            $targetContents[$target] ??= readFile($target);
            if (!preg_match('~^\s*(?:static\s+)?func\s+'.$name.'\s*\(~m', $targetContents[$target])) {
                $errors[] = "$identity: target function not found";
            }
        }
        if (!empty($row['deterministic_test'])) {
            if (is_file($root.'/'.$row['deterministic_test'])) {
                ++$report['with_deterministic_tests'];
            } else {
                $errors[] = "$identity: missing deterministic test";
            }
        }
        foreach (['structurally_verified', 'behaviorally_verified', 'integrated', 'runtime_verified'] as $field) {
            $report[$field] += (int) !empty($row[$field]);
        }

        if ($methods !== null) {
            $dispatched = runtimeDispatches($methods, $row);
            if ($dispatched !== !empty($row['integrated'])) {
                $errors[] = flagMismatch($identity, 'integrated', !empty($row['integrated']), $dispatched, "the runtime's method maps say");
            }
        }
        if ($covered !== null) {
            $key = basename($row['target_file']).':'.$row['target_function'];
            $ran = isset($covered[$key]);
            if ($ran !== !empty($row['runtime_verified'])) {
                $errors[] = flagMismatch($identity, 'runtime_verified', !empty($row['runtime_verified']), $ran, "the smoke session's coverage says");
            }
        }
    }

    return [$report, $errors];
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') !== __FILE__) {
    return;
}

try {
    $options = getopt('', ['manifest:', 'source-root:', 'json', 'help'], $argument);
    if (isset($options['help'])) {
        echo "Usage: php tools/original/check_sync.php [--manifest PATH] [--source-root DIR] [--json]\n";
        exit(0);
    }
    if ($argument !== $argc || array_filter($options, 'is_array') !== []) {
        throw new InvalidArgumentException('unexpected or repeated argument');
    }
    $root = dirname(__DIR__, 2);
    [$report, $errors] = checkSync($options['manifest'] ?? $root.'/godot/original/mappings/functions.json', $options['source-root'] ?? $root);
    if (isset($options['json'])) {
        $json = json_encode(['report' => $report, 'errors' => $errors], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
        echo preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json)."\n";
    } else {
        ksort($report);
        echo json_encode($report, JSON_THROW_ON_ERROR)."\n";
        foreach ($errors as $error) {
            echo "ERROR $error\n";
        }
        echo $errors === [] ? "PASS strict-port mappings are synchronized\n" : "FAIL strict-port synchronization\n";
    }
    exit($errors === [] ? 0 : 1);
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(2);
}
