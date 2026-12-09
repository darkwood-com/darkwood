#!/usr/bin/env php
<?php

declare(strict_types=1);

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\writeFile;

require_once __DIR__.'/c_source.php';

const FUNCTION_PATTERN = '~^(?P<ret>[A-Za-z_][\w\s*]*?)\b(?P<name>[A-Za-z_]\w*)\s*\([^;{}]*\)\s*\{~m';
const ORIGINAL_LABEL = '~Original:\s*(FUN_[0-9A-Fa-f]+)\b~';
const ORIGINAL_COMMENT = '~^\s*/?\*\s*Original:\s*(FUN_[0-9A-Fa-f]+)\b~m';
const FAILED_DECOMPILE = "~Unable to decompile '(FUN_[0-9A-Fa-f]+)'~";
const STATUSES = ['ANNOTATED', 'BLOCKED', 'INVESTIGATING', 'NOT_STARTED', 'RENAMED', 'VERIFIED'];

function relative(string $path, string $root): string
{
    $absolute = realpath($path) ?: (realpath(dirname($path)) ?: dirname($path)).'/'.basename($path);

    return str_starts_with($absolute, $root.'/') ? substr($absolute, strlen($root) + 1) : $absolute;
}

function sourceLine(string $text, int $offset): int
{
    return substr_count($text, "\n", 0, $offset) + 1;
}

function confidenceFromHeader(string $comment, string $name): ?string
{
    preg_match_all('~Recovered name(?: \(comment only\))?: ([A-Za-z_][A-Za-z0-9_]*) \[([^\]]+)\]~', $comment, $matches, PREG_SET_ORDER);
    foreach ($matches as [$_, $recovered, $level]) {
        if ($recovered === $name) {
            return trim($level);
        }
    }
    preg_match_all('~(?:Proposed|Recovered) name: ([A-Za-z_][A-Za-z0-9_]*)[^\n]*\n[ \t]*\*[ \t]*Confidence:[ \t]*([^\n]+)~', $comment, $matches, PREG_SET_ORDER);
    foreach ($matches as [$_, $recovered, $level]) {
        if ($recovered === $name) {
            return trim(preg_replace('/\s+/', ' ', str_replace(['[', ']'], '', $level)));
        }
    }

    return preg_match('~false (?:entry|mid-label)|not a callable (?:entry|function)~i', $comment)
        ? 'FALSE ENTRY: a fragment of another function, its original identifier kept' : null;
}

function definitions(string $text, bool $includeBody = false): array
{
    // Match comments on bytes so the masked text has the same offsets as the source.
    $code = preg_replace_callback('~/\*.*?\*/|//[^\n]*~s', static fn (array $comment): string => preg_replace('/[^\n]/', ' ', $comment[0]), $text);
    if ($code === null || preg_match_all(FUNCTION_PATTERN, $code, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) === false) {
        throw new RuntimeException('Cannot scan C definitions: '.preg_last_error_msg());
    }
    $rows = [];
    $previousEnd = 0;
    foreach ($matches as $match) {
        [$signature, $start] = $match[0];
        $opening = $start + strlen($signature) - 1;
        $closing = matchBrace($code, $opening);
        $header = substr($text, $previousEnd, $start - $previousEnd);
        preg_match_all(ORIGINAL_LABEL, substr($text, $start, $opening - $start), $ids);
        if ($ids[1] === []) {
            preg_match_all(ORIGINAL_COMMENT, mb_substr($header, -1800, encoding: 'UTF-8'), $ids);
        }
        $body = substr($text, $start, $closing - $start + 1);
        $name = $match['name'][0];
        $row = [
            'name' => $name, 'return' => trim(preg_replace('/\s+/', ' ', $match['ret'][0])),
            'line_start' => sourceLine($text, $start), 'line_end' => sourceLine($text, $closing),
            'original_ids' => array_values(array_unique(array_slice($ids[1], -2))),
            'body_sha256' => hash('sha256', $body),
            'name_confidence' => confidenceFromHeader($header, $name),
            'whole_function_verified' => (bool) preg_match('~\bVERIFIED\b.*?independent.*?disassembly.*?identical~is', $header),
        ];
        if ($includeBody) {
            $row['body'] = $body;
        }
        $rows[] = $row;
        $previousEnd = $closing + 1;
    }

    return $rows;
}

function originalInventory(string $path): array
{
    $text = sourceText($path);
    $rows = $known = [];
    foreach (definitions($text) as $row) {
        $rows[] = [
            'original_function' => $row['name'], 'return_type' => $row['return'],
            'original_line' => $row['line_start'],
        ];
        $known[$row['name']] = true;
    }
    preg_match_all(FAILED_DECOMPILE, $text, $failed, PREG_SET_ORDER | PREG_OFFSET_CAPTURE);
    foreach ($failed as [[$_, $offset], [$name]]) {
        if (!isset($known[$name])) {
            $rows[] = ['original_function' => $name, 'return_type' => 'unrecovered', 'original_line' => sourceLine($text, $offset)];
        }
    }
    usort($rows, static fn (array $left, array $right): int => $left['original_line'] <=> $right['original_line']);

    return $rows;
}

function stableTechnicalText(string $text): string
{
    return trim(preg_replace([
        '~\b(?:iterations?|iters?\.?)\s*-?\s*\d+(?:\s*(?:-|/|–|—|and)\s*\d+)*\b[:,]?[ ]*~iu',
        '~\b20\d{2}-\d{2}-\d{2}\b[:,]?[ ]*~',
        '~\(\s*\)~u', '~\s+([,;:.])~u', '~\s+~u',
    ], ['', '', '', '$1', ' '], $text), ' ;,:');
}

function strictRows(string $root): array
{
    $source = json_decode(readFile($root.'/godot/original/mappings/functions.json'), flags: JSON_THROW_ON_ERROR);
    $rows = [];
    foreach ($source->functions ?? [] as $row) {
        $segment = substr(basename($row->source_file), 0, -strlen('.decomp.c'));
        $key = $segment.'::'.$row->original_function;
        if (isset($rows[$key])) {
            throw new RuntimeException("duplicate strict-port identity: $key");
        }
        $rows[$key] = $row;
    }

    return $rows;
}

function buildRegistry(string $codeDirectory, object $previous, string $root): array
{
    $strict = strictRows($root);
    $prior = [];
    foreach ($previous->functions ?? [] as $row) {
        if (!empty($row->segment) && !empty($row->original_function)) {
            $prior[$row->segment.'::'.$row->original_function] = $row;
        }
    }
    $functions = $conflicts = $fileCounts = $identities = [];
    $statusCounts = array_fill_keys(STATUSES, 0);
    $segments = array_map(static fn (int $number): string => sprintf('ID%02d', $number), range(1, 9));
    foreach ([...$segments, 'Pacific Conflict'] as $segment) {
        $original = $codeDirectory.'/'.$segment.'.c';
        $reconstructed = $codeDirectory.'/'.$segment.'.decomp.c';
        $originalRelative = relative($original, $root);
        $semanticRelative = relative($reconstructed, $root);
        $originals = originalInventory($original);
        $byId = $byName = [];
        foreach (definitions(sourceText($reconstructed)) as $definition) {
            $byName[$definition['name']] = $definition;
            foreach ($definition['original_ids'] as $id) {
                $byId[$id][] = $definition;
            }
        }
        $fileCounts[basename($original)] = count($originals);
        foreach ($originals as $record) {
            $id = $record['original_function'];
            $key = "$segment::$id";
            if (isset($identities[$key])) {
                throw new RuntimeException('duplicate segment-qualified identities in generated inventory');
            }
            $identities[$key] = true;
            $candidates = $byId[$id] ?? (isset($byName[$id]) ? [$byName[$id]] : []);
            $semantic = count($candidates) === 1 ? $candidates[0] : null;
            if ($semantic === null) {
                $conflicts[] = [
                    'key' => $key,
                    'reason' => $candidates !== [] ? 'semantic_definition_ambiguity' : 'semantic_definition_missing',
                    'candidates' => array_column($candidates, 'name'),
                ];
            }
            $old = $prior[$key] ?? null;
            $status = $old === null && $semantic !== null && $semantic['name'] !== $id ? 'RENAMED' : ($old->reconstruction_status ?? 'ANNOTATED');
            $confidence = stableTechnicalText($old->renaming_confidence ?? 'UNRECORDED');
            if (!isset($statusCounts[$status])) {
                $conflicts[] = ['key' => $key, 'reason' => 'unknown_status', 'value' => $status];
                $status = 'ANNOTATED';
            }
            if ($semantic['whole_function_verified'] ?? false) {
                $status = 'VERIFIED';
            }
            if ($semantic['name_confidence'] ?? false) {
                $confidence = stableTechnicalText($semantic['name_confidence']);
            }
            $strictRow = $strict[$key] ?? null;
            $evidence = [$originalRelative.':'.$record['original_line']];
            if ($semantic !== null) {
                $evidence[] = $semanticRelative.':'.$semantic['line_start'].'-'.$semantic['line_end'];
            }
            foreach ($old->evidence_references ?? [] as $reference) {
                if (!str_starts_with($reference, 'docs/reference/DECOMPILATION_SYMBOLS.md:')
                    && !str_starts_with($reference, $originalRelative.':')
                    && !str_starts_with($reference, $semanticRelative.':')) {
                    $evidence[] = $reference;
                }
            }
            $technical = (object) array_map(stableTechnicalText(...), (array) ($old->technical_evidence ?? []));
            $confidenceUpper = strtoupper($confidence);
            $verified = (bool) ($old->name_verified ?? (str_contains($confidenceUpper, 'PROVEN') || $status === 'VERIFIED'));
            $verified = $verified || (str_starts_with($confidenceUpper, 'PROVEN')
                && !str_contains($confidenceUpper, 'INFERENCE') && !str_contains($confidenceUpper, 'HYPOTHESIS'));
            $row = [
                'identity' => $key, 'segment' => $segment, 'original_function' => $id,
                'original_address' => '0x'.ltrim(strtolower(substr($id, 4)), '0'),
                'original_source' => [
                    'path' => $originalRelative, 'line_start' => $record['original_line'], 'return_type' => $record['return_type'],
                ],
                'semantic_name' => $semantic['name'] ?? $old->semantic_name ?? null,
                'semantic_source' => [
                    'path' => $semanticRelative, 'line_start' => $semantic['line_start'] ?? null,
                    'line_end' => $semantic['line_end'] ?? null, 'function_sha256' => $semantic['body_sha256'] ?? null,
                ],
                'renaming_confidence' => $confidence, 'reconstruction_status' => $status, 'name_verified' => $verified,
                'semantically_verified' => $status === 'VERIFIED',
                'behavioral_verification_status' => !empty($strictRow->behaviorally_verified) ? 'VERIFIED' : ($strictRow->translation_status ?? 'NOT_PORTED'),
                'evidence_references' => array_values(array_unique($evidence)),
                'known_blockers' => array_values(array_map(stableTechnicalText(...), array_unique($old->known_blockers ?? []))),
                'technical_evidence' => $technical, 'source_revision' => $semantic['body_sha256'] ?? null,
                'strict_port' => $strictRow,
            ];
            if ($row['original_address'] === '0x') {
                $row['original_address'] = '0x0';
            }
            foreach (['notes', 'review'] as $annotation) {
                if ($old !== null && property_exists($old, $annotation)) {
                    $row[$annotation] = $old->{$annotation};
                }
            }
            $functions[] = $row;
            $statusCounts[$status]++;
        }
    }

    return [
        'schema_version' => 3, 'identity' => 'segment::original_function', 'total' => count($functions),
        'file_counts' => $fileCounts, 'status_counts' => $statusCounts, 'conflicts' => $conflicts, 'functions' => $functions,
    ];
}

function formatJson(array $contents): string
{
    $json = json_encode($contents, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
        | JSON_UNESCAPED_LINE_TERMINATORS | JSON_THROW_ON_ERROR);

    return preg_replace_callback('/^ +/m', static fn (array $match): string => str_repeat(' ', intdiv(strlen($match[0]), 2)), $json)."\n";
}

try {
    $options = getopt('o:', ['code-dir:', 'output:', 'check', 'definitions:', 'help'], $argument);
    if (isset($options['help'])) {
        echo "Usage: php tools/decomp/inventory_functions.php [--code-dir DIR] [--output JSON] [--check]\n";
        exit(0);
    }
    if ($argument !== $argc || array_filter($options, 'is_array') !== []) {
        throw new InvalidArgumentException('unexpected or repeated argument');
    }
    if (isset($options['definitions'])) {
        echo formatJson(definitions(sourceText($options['definitions']), includeBody: true));
        exit(0);
    }
    $root = dirname(__DIR__, 2);
    $code = $options['code-dir'] ?? $root.'/sources/resedit-1-0-3/CODE';
    $output = $options['output'] ?? $options['o'] ?? $root.'/docs/DECOMPILATION_INVENTORY.json';
    $previous = is_file($output) ? json_decode(readFile($output), flags: JSON_THROW_ON_ERROR) : new stdClass();
    $registry = buildRegistry($code, $previous, $root);
    $rendered = formatJson($registry);
    if (isset($options['check'])) {
        if (!is_file($output) || readFile($output) !== $rendered) {
            fwrite(STDERR, 'FAIL stale registry: '.relative($output, $root)."; rerun without --check\n");
            exit(1);
        }
        printf("PASS registry coverage=%d conflicts=%d\n", $registry['total'], count($registry['conflicts']));
    } else {
        writeFile($output, $rendered);
        printf("wrote %s functions=%d conflicts=%d\n", relative($output, $root), $registry['total'], count($registry['conflicts']));
    }
} catch (RuntimeException|InvalidArgumentException|JsonException|TypeError $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(2);
}
