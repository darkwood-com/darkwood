<?php

declare(strict_types=1);

use function Hellcats\MacResources\readFile;

require_once dirname(__DIR__).'/decomp/c_source.php';

// Computed and label calls retain their evidence exemptions from the strict port.
const COMPUTED_CALLS = [
    'pacific_conflict.gd:collect_far_objects' => '_far_collision computes the address of one of handle_player_contact, test_object_collision, test_player_vs_type0e_proximity and test_proximity_collision',
];
const LABEL_CALLS = [
    'pacific_conflict.gd:turn_camera_toward_point' => [
        'fold_angle_pm_0x2000' => "the header's call to file 0xe40c (LAB_0000e3e8_4 in the Ghidra C)",
    ],
    'pacific_conflict.gd:build_attitude_matrix_from_dir_roll' => [
        'isqrt_floor' => 'LEA $e352 = isqrt_floor (file 0xe372), called through LAB_0000e350_2',
    ],
];

function calleeJson(string $path): array
{
    return json_decode(readFile($path), true, flags: JSON_THROW_ON_ERROR);
}

function semanticBody(string $source, string $name): ?string
{
    $pattern = '~^(?:[A-Za-z_][^\n;=]*?\b)?'.preg_quote($name, '~').'\s*\([^;{]*\)\s*\{~m';
    if (!preg_match($pattern, $source, $match, PREG_OFFSET_CAPTURE)) {
        return null;
    }
    $opening = $match[0][1] + strlen($match[0][0]) - 1;
    $closing = matchBrace($source, $opening);

    return substr($source, $opening, $closing - $opening + 1);
}

function portFunctionBodies(string $source): array
{
    preg_match_all('/^(?:static )?func /m', $source, $starts, PREG_OFFSET_CAPTURE);
    $lines = $starts[0];
    $functions = [];
    foreach ($lines as $index => [$start, $offset]) {
        $end = $lines[$index + 1][1] ?? strlen($source);
        $body = substr($source, $offset, $end - $offset);
        if (preg_match('/^(?:static )?func (\w+)\(/u', $body, $match)) {
            $functions[$match[1]] ??= $body;
        }
    }

    return $functions;
}

function callsInBody(string $body): array
{
    preg_match_all('/\b(\w+)\s*\(/u', $body, $matches);

    return $matches[1];
}

function withPortHelpers(string $body, array $functions): string
{
    $stack = [$body];
    $seen = $blocks = [];
    while ($stack !== []) {
        $part = array_pop($stack);
        $blocks[] = $part;
        preg_match_all('/\b(_\w+)\s*\(/u', $part, $matches);
        foreach ($matches[1] as $helper) {
            if (!isset($seen[$helper]) && isset($functions[$helper])) {
                $seen[$helper] = true;
                $stack[] = $functions[$helper];
            }
        }
    }

    return implode("\n", $blocks);
}

function reachedPortMethods(string $body, array $constants, ?int $segment, array $jump, array $segments, array $overlay): array
{
    $names = array_fill_keys(callsInBody($body), true);
    preg_match_all('/\b(_jt|_jsr|_bsr_file|_local)\(\s*(\w+)/u', $body, $calls, PREG_SET_ORDER);
    foreach ($calls as [, $kind, $arg]) {
        $value = $constants[$arg] ?? $arg;
        if (!preg_match('/\A(?:0x[0-9a-f]+|\d+)\z/', $value)) {
            continue;
        }
        $address = str_starts_with($value, '0x') ? hexdec(substr($value, 2)) : (int) $value;
        $method = match ($kind) {
            '_jt' => $jump[$address] ?? null,
            '_jsr' => $overlay[$address] ?? null,
            '_bsr_file' => $overlay[$address - 0x20] ?? null,
            '_local' => $segments[$segment]['0x'.dechex($address)] ?? null,
        };
        if ($method !== null) {
            $names[$method] = true;
        }
    }

    return $names;
}

function checkPortCallees(string $root): int
{
    $data = $root.'/godot/original/mac/data';
    $rows = calleeJson($root.'/godot/original/mappings/functions.json')['functions'];
    $jump = $overlay = [];
    foreach (calleeJson($data.'/jump_table.json')['entries'] as $entry) {
        if ($entry['method']) {
            $jump[$entry['a5_offset']] = $entry['method'];
        }
    }
    $segments = calleeJson($data.'/segment_methods.json');
    foreach (calleeJson($data.'/overlay_methods.json') as $address => $method) {
        $overlay[hexdec((string) $address)] = $method;
    }

    $targets = $byAddress = $byTarget = [];
    foreach ($rows as $row) {
        $targets[$row['source_function']] = $row['target_function'];
        $byAddress[$row['source_file']][hexdec($row['source_address'])] = $row['source_function'];
        $byTarget[basename($row['target_file'])][$row['target_function']][$row['source_function']] = true;
    }

    $semantic = $ports = $groups = $failures = [];
    $unlocated = 0;
    foreach ($rows as $row) {
        $source = $row['source_file'];
        $port = $row['target_file'];
        $name = $row['target_function'];
        $file = basename($port);
        $key = $file.':'.$name;
        $semantic[$source] ??= preg_replace('~/\*.*?\*/~s', '', sourceText($root.'/'.$source));
        if (!isset($ports[$port])) {
            $text = preg_replace('/#[^\n]*/', '', sourceText($root.'/'.$port));
            preg_match_all('/^const (\w+): int = (0x[0-9a-f]+|\d+)/mu', $text, $constants);
            $ports[$port] = [portFunctionBodies($text), array_combine($constants[1], $constants[2])];
        }
        [$functions, $constants] = $ports[$port];
        $c = semanticBody($semantic[$source], $row['source_function']);
        if ($c === null || !isset($functions[$name])) {
            ++$unlocated;
            continue;
        }

        $segment = str_starts_with($file, 'ID') ? (int) substr($file, 2, -3) : null;
        $body = $functions[$name];
        $reached = reachedPortMethods(withPortHelpers($body, $functions), $constants, $segment, $jump, $segments, $overlay);
        $groups[$key] ??= [
            'file' => $file,
            'name' => $name,
            'calls' => [],
            'sources' => [],
            'own' => reachedPortMethods($body, $constants, $segment, $jump, $segments, $overlay),
        ];
        $groups[$key]['sources'][$row['source_function']] = true;
        $missing = [];
        foreach (array_unique(callsInBody($c)) as $called) {
            if (preg_match('/\AFUN_([0-9a-f]{8})\z/', $called, $address)) {
                $called = $byAddress[$source][hexdec($address[1])] ?? $called;
            }
            $groups[$key]['calls'][$called] = true;
            if ($called !== $row['source_function'] && isset($targets[$called]) && !isset($reached[$targets[$called]])) {
                $missing[$called] = true;
            }
        }
        if ($missing !== [] && !isset(COMPUTED_CALLS[$key])) {
            $names = array_keys($missing);
            sort($names, SORT_STRING);
            $failures[] = "$key never reaches ".implode(', ', $names);
        }
    }

    // Reject calls to same-file functions absent from all C bodies mapped to this port.
    foreach ($groups as $key => $group) {
        $known = $group['calls'] + $group['sources'];
        foreach ($byTarget[$group['file']] as $name => $sources) {
            if ($name !== $group['name'] && isset($group['own'][$name]) && !isset(LABEL_CALLS[$key][$name])
                && array_intersect_key($sources, $known) === []) {
                $failures[] = "$key calls $name, which its semantic C does not";
            }
        }
    }
    foreach ($failures as $failure) {
        echo "FAIL $failure\n";
    }
    printf(
        "%s %d ports checked against their semantic C's callees, both ways (%d computed and %d label calls allowed; %d bodies not located)\n",
        $failures === [] ? 'PASS' : 'FAIL',
        count($rows) - $unlocated,
        count(COMPUTED_CALLS),
        array_sum(array_map('count', LABEL_CALLS)),
        $unlocated,
    );

    return (int) ($failures !== []);
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    try {
        exit(checkPortCallees(dirname(__DIR__, 2)));
    } catch (RuntimeException $exception) {
        fwrite(STDERR, $exception->getMessage().PHP_EOL);
        exit(1);
    }
}
