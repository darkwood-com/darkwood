#!/usr/bin/env php
<?php

declare(strict_types=1);

namespace Hellcats\Query;

use InvalidArgumentException;
use Throwable;

require_once __DIR__.'/decomp/query_source.php';

const COMMANDS = ['function', 'correspondence', 'excerpt', 'callers', 'callees', 'globals', 'status', 'symbol', 'source-map', 'tests', 'evidence'];

function queryHelp(?string $command = null): void
{
    $options = match ($command) {
        'function', 'correspondence', 'status' => 'QUERY [--segment SEGMENT] [--detail]',
        'excerpt' => 'QUERY [--segment SEGMENT] (--lines START:END | --address HEX | --block NAME) [--limit N]',
        'callers' => 'QUERY [--segment SEGMENT] [--limit N]',
        'callees', 'source-map' => 'QUERY [--segment SEGMENT]',
        'globals' => 'QUERY [--segment SEGMENT] [--access all|reads|writes|unknown]',
        'symbol' => 'QUERY [--context N] [--limit N]',
        'tests' => 'QUERY --case NAME',
        'evidence' => 'QUERY [--segment SEGMENT] [--address HEX] [--to HEX] [--max-tokens N] [--callers N] [--bytes] [--semantic auto|full|diff] [--json]',
        default => 'COMMAND [ARGUMENTS]',
    };
    echo 'Usage: php tools/re_query.php ', $command !== null ? "$command " : '', $options, "\n";
    if ($command === null) {
        echo 'Commands: ', implode(', ', COMMANDS), "\n";
    }
}

function queryOptions(string $command, array $args): array
{
    $defaults = match ($command) {
        'function', 'correspondence', 'status' => ['segment' => null, 'detail' => false],
        'excerpt' => ['segment' => null, 'lines' => null, 'address' => null, 'block' => null, 'limit' => 40],
        'callers' => ['segment' => null, 'limit' => 40],
        'globals' => ['segment' => null, 'access' => 'all'],
        'symbol' => ['context' => 1, 'limit' => 10],
        'tests' => ['case' => null],
        'evidence' => ['segment' => null, 'address' => null, 'to' => null, 'max-tokens' => 4000,
            'callers' => 12, 'bytes' => false, 'semantic' => 'auto', 'json' => false],
        default => ['segment' => null],
    };
    $query = null;
    $positional = false;
    for ($i = 0; $i < count($args); $i++) {
        $argument = $args[$i];
        if (!$positional && $argument === '--') {
            $positional = true;
        } elseif (!$positional && ($argument === '--help' || $argument === '-h')) {
            return [null, $defaults];
        } elseif (!$positional && str_starts_with($argument, '--')) {
            [$key, $value] = array_pad(explode('=', substr($argument, 2), 2), 2, null);
            if (!array_key_exists($key, $defaults)) {
                throw new InvalidArgumentException("unrecognized argument: $argument");
            }
            if (is_bool($defaults[$key])) {
                if ($value !== null) {
                    throw new InvalidArgumentException("argument --$key does not accept a value");
                }
                $defaults[$key] = true;
                continue;
            }

            $value ??= $args[++$i] ?? null;
            if ($value === null || str_starts_with($value, '--')) {
                throw new InvalidArgumentException("argument --$key expects a value");
            }
            if (is_int($defaults[$key])) {
                if (!preg_match('/^[+-]?\d+$/D', $value)) {
                    throw new InvalidArgumentException("argument --$key expects an integer");
                }
                $value = (int) $value;
            }
            $defaults[$key] = $value;
        } elseif ($query === null && ($positional || !str_starts_with($argument, '-'))) {
            $query = $argument;
        } else {
            throw new InvalidArgumentException("unrecognized argument: $argument");
        }
    }
    if ($query === null) {
        throw new InvalidArgumentException('a query is required');
    }
    if ($command === 'tests' && $defaults['case'] === null) {
        throw new InvalidArgumentException('tests requires --case');
    }
    if ($command === 'excerpt' && count(array_filter([$defaults['lines'], $defaults['address'], $defaults['block']],
        static fn (?string $value): bool => $value !== null)) !== 1) {
        throw new InvalidArgumentException('excerpt requires exactly one of --lines, --address or --block');
    }
    if ($command === 'globals' && !in_array($defaults['access'], ['all', 'reads', 'writes', 'unknown'], true)) {
        throw new InvalidArgumentException('invalid access filter; use all, reads, writes or unknown');
    }

    if ($command === 'evidence' && !in_array($defaults['semantic'], ['auto', 'full', 'diff'], true)) {
        throw new InvalidArgumentException('invalid semantic format; use auto, full or diff');
    }

    return [$query, $defaults];
}

function runQuery(string $root, array $args): int
{
    $command = array_shift($args);
    if (in_array($command, ['-h', '--help'], true)) {
        queryHelp();
        return 0;
    }
    if (!in_array($command, COMMANDS, true)) {
        fwrite(STDERR, "ERROR: choose a query command. Use --help for usage.\n");
        return 2;
    }
    try {
        [$query, $options] = queryOptions($command, $args);
    } catch (InvalidArgumentException $error) {
        fwrite(STDERR, 'ERROR: '.$error->getMessage()."\n");
        return 2;
    }
    if ($query === null) {
        queryHelp($command);
        return 0;
    }
    if ($command === 'symbol') {
        showSymbol($root, $query, $options['context'], $options['limit']);
        return 0;
    }
    if ($command === 'tests') {
        showTest($root, $query, $options['case']);
        return 0;
    }

    $registry = new Registry($root);
    $row = $registry->resolve($query, $options['segment']);
    switch ($command) {
        case 'evidence':
            require_once __DIR__.'/decomp/query_evidence.php';

            return runEvidence($registry, $row, $options);
        case 'function':
            if ($options['detail']) {
                echo queryJson(correspondence($row, true)), "\n";
            }
            [$path, $lines, $start, $end] = $registry->sourceLines($row);
            echo sliceText(relative($path, $root), $lines, $start, $end, $row['identity']);
            break;
        case 'correspondence':
        case 'status':
            echo queryJson(correspondence($row, $options['detail'])), "\n";
            break;
        case 'excerpt':
            echo excerpt($registry, $row, $options);
            break;
        case 'callers':
            $hits = textualCallers($registry, $row);
            foreach (array_slice($hits, 0, $options['limit']) as $hit) {
                echo $hit, "\n";
            }
            if (count($hits) > $options['limit']) {
                echo '... ', count($hits) - $options['limit'], ' more; rerun with --limit ', count($hits), "\n";
            }
            break;
        case 'callees':
            $path = $row['semantic_source']->path;
            foreach (textualCallees($registry, $row) as [$line, $target, $source]) {
                echo "$path:$line:DIRECT_TEXTUAL_CALL:$target: $source\n";
            }
            break;
        case 'globals':
            [$path, $body, $start] = $registry->sourceLines($row);
            echo queryJson(['identity' => $row['identity'], 'source' => relative($path, $root),
                'globals' => textualGlobals($registry, $path, $body, $start, $options['access'])], unicode: false), "\n";
            break;
        case 'source-map':
            $mapping = $row['strict_port'] ?? null;
            if (!$mapping) {
                echo "{$row['identity']}: no strict-port translation\n";
                return 1;
            }
            echo queryJson(sortObjectKeys($mapping), unicode: false), "\n";
            break;
    }

    return 0;
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        exit(runQuery(dirname(__DIR__), array_slice($argv, 1)));
    } catch (Throwable $error) {
        fwrite(STDERR, 'ERROR: '.$error->getMessage()."\n");
        exit(1);
    }
}
