#!/usr/bin/env php
<?php

declare(strict_types=1);

$arguments = array_slice($argv, 1);
if (in_array('--help', $arguments, true) || in_array('-h', $arguments, true)) {
    echo 'Usage: php tools/progress_stats.php [--json] [--check]', PHP_EOL;
    exit(0);
}
if (array_diff($arguments, ['--json', '--check']) !== []) {
    fwrite(STDERR, 'Usage: php tools/progress_stats.php [--json] [--check]' . PHP_EOL);
    exit(2);
}

$root = dirname(__DIR__);
$load = static function (string $file) use ($root): array {
    $content = file_get_contents("$root/$file");
    if ($content === false) {
        throw new RuntimeException("Cannot read $file.");
    }

    return json_decode($content, true, flags: JSON_THROW_ON_ERROR);
};
$inventory = $load('docs/DECOMPILATION_INVENTORY.json');
$strict = $load('godot/original/mappings/functions.json');
$resources = $load('sources/resedit-1-0-3/inventory.json');
$rows = $inventory['functions'] ?? [];
$mappings = $strict['functions'] ?? [];
$identities = [];
$expectedIdentities = [];
$statusCounts = array_fill_keys(['ANNOTATED', 'BLOCKED', 'INVESTIGATING', 'NOT_STARTED', 'RENAMED', 'VERIFIED'], 0);
foreach ($rows as $row) {
    $identities[] = $row['identity'] ?? null;
    $expectedIdentities[] = ($row['segment'] ?? 'None') . '::' . ($row['original_function'] ?? 'None');
    $status = $row['reconstruction_status'] ?? null;
    if (isset($statusCounts[$status])) {
        ++$statusCounts[$status];
    }
}
$reportedCounts = $inventory['status_counts'] ?? [];
ksort($reportedCounts);

$errors = [];
foreach ([
    [($inventory['schema_version'] ?? null) !== 3, 'decompilation inventory schema_version must be 3'],
    [count($rows) !== ($inventory['total'] ?? null), 'decompilation inventory total does not match function records'],
    [$identities !== $expectedIdentities, 'one or more canonical identities do not match segment::original_function'],
    [count($identities) !== count(array_unique($identities)), 'duplicate segment-qualified function identity'],
    [!empty($inventory['conflicts']), 'canonical registry has unresolved conflicts'],
    [$reportedCounts !== $statusCounts, 'canonical registry status_counts are stale'],
] as [$invalid, $message]) {
    if ($invalid) {
        $errors[] = $message;
    }
}

$countFlag = static fn (array $entries, string $flag): int =>
    count(array_filter($entries, static fn (array $entry): bool => !empty($entry[$flag])));
$statistics = [
    'reconstruction' => [
        'total_original_functions' => count($rows),
        'renamed_functions' => $statusCounts['RENAMED'],
        'name_verified_functions' => $countFlag($rows, 'name_verified'),
        'semantically_verified_functions' => $countFlag($rows, 'semantically_verified'),
        'blocked_functions' => $statusCounts['BLOCKED'],
    ],
    'strict_port' => [
        'ported_gdscript_functions' => count(array_filter(
            $mappings, static fn (array $entry): bool => ($entry['translation_status'] ?? null) !== 'NOT_PORTED'
        )),
        'behaviorally_verified_translations' => $countFlag($mappings, 'behaviorally_verified'),
        'integrated_translations' => $countFlag($mappings, 'integrated'),
        'runtime_verified_translations' => $countFlag($mappings, 'runtime_verified'),
    ],
    'resources' => [
        'identified_resources' => (int) ($resources['resource_count'] ?? 0),
        'parsed_resources' => (int) ($resources['decoded_resource_count'] ?? 0),
        'unresolved_resource_formats' => (int) ($resources['unidentified_structure_count'] ?? 0),
    ],
];

if (in_array('--json', $arguments, true)) {
    echo json_encode(['statistics' => $statistics, 'errors' => $errors], JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT), PHP_EOL;
} else {
    $labels = [
        'total_original_functions' => 'original functions',
        'renamed_functions' => 'renamed (awaiting semantic verification)',
        'name_verified_functions' => 'name verified',
        'semantically_verified_functions' => 'semantically verified',
        'blocked_functions' => 'blocked',
        'ported_gdscript_functions' => 'ported to GDScript',
        'behaviorally_verified_translations' => 'behaviorally verified translations',
        'integrated_translations' => 'integrated translations',
        'runtime_verified_translations' => "run in the runtime's sessions (runtime verified)",
        'identified_resources' => 'identified resources',
        'parsed_resources' => 'parsed resources',
        'unresolved_resource_formats' => 'unresolved resource formats',
    ];
    foreach ($statistics as $section => $values) {
        echo "$section:", PHP_EOL;
        foreach ($values as $key => $value) {
            echo "  $labels[$key]: $value", PHP_EOL;
        }
    }
    if ($errors !== []) {
        fwrite(STDERR, "validation errors:\n - " . implode("\n - ", $errors) . PHP_EOL);
    }
}
if (in_array('--check', $arguments, true)) {
    if ($errors !== []) {
        exit(1);
    }
    echo 'PASS progress authorities are internally consistent', PHP_EOL;
}
