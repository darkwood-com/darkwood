<?php

declare(strict_types=1);

use function Hellcats\MacResources\readFile;

require_once dirname(__DIR__).'/mac_resources/hfs.php';

const COVERAGE_FUNCTION = '/^([ \t]*)(?:static\s+)?func\s+(\w+)\s*\(/u';

function coverageMarker(string $indent, string $file, string $function): string
{
    return $indent.'Engine.get_meta("strict_coverage")["'.$file.':'.$function.'"] = true';
}

/** @return array{string, int} */
function instrumentCoverage(string $source, string $file): array
{
    $lines = explode("\n", str_replace(["\r\n", "\r"], "\n", $source));
    $output = [];
    $functions = 0;

    for ($index = 0; $index < count($lines); ++$index) {
        $line = $lines[$index];
        if (str_starts_with($line, 'class_name ')) {
            continue;
        }
        if (!preg_match(COVERAGE_FUNCTION, $line, $match, PREG_OFFSET_CAPTURE)) {
            $output[] = $line;
            continue;
        }

        $indent = $match[1][0]."\t";
        $marker = coverageMarker($indent, $file, $match[2][0]);
        $opening = strlen($match[0][0]) - 1;
        $depth = 0;
        $closing = null;
        while ($index < count($lines)) {
            $line = $lines[$index];
            for ($offset = $opening; $offset < strlen($line); ++$offset) {
                if ($line[$offset] === '(') {
                    ++$depth;
                } elseif ($line[$offset] === ')' && --$depth === 0) {
                    $closing = $offset;
                    break;
                }
            }
            if ($closing !== null) {
                break;
            }
            $output[] = $line;
            ++$index;
            $opening = 0;
        }

        $colon = $closing === null ? false : strpos($line, ':', $closing + 1);
        if ($colon === false) {
            throw new RuntimeException("Cannot locate the body of {$match[2][0]} in $file.");
        }
        $body = trim(substr($line, $colon + 1));
        if ($body !== '' && !str_starts_with($body, '#')) {
            $output[] = substr($line, 0, $colon + 1);
            $output[] = $marker;
            $output[] = $indent.$body;
        } else {
            $output[] = $line;
            $output[] = $marker;
        }
        ++$functions;
    }

    return [implode("\n", $output), $functions];
}

function checkCoverageMarkers(string $source, string $file): array
{
    $current = null;
    $declared = $marked = $problems = [];
    foreach (explode("\n", $source) as $line) {
        if (preg_match(COVERAGE_FUNCTION, $line, $match)) {
            $current = $match[2];
            $declared[$current] = true;
        }
        if (preg_match('/^\s*Engine\.get_meta\("strict_coverage"\)\["([^"]+):(\w+)"\] = true$/u', $line, $marker)) {
            if ($marker[1] !== $file || $marker[2] !== $current) {
                $problems[] = "$file: {$marker[2]}'s line is in $current";
            }
            $marked[$marker[2]] = true;
        }
    }
    $missing = array_keys(array_diff_key($declared, $marked));
    sort($missing, SORT_STRING);
    foreach ($missing as $function) {
        $problems[] = "$file: $function has no recording line";
    }

    return $problems;
}

function coverageCopies(string $sourceDir, string $outputDir, bool $check): int
{
    $copies = $problems = [];
    $total = 0;
    foreach (glob($sourceDir.'/*.gd') ?: [] as $source) {
        $name = basename($source);
        [$text, $functions] = instrumentCoverage(readFile($source), $name);
        $problems = array_merge($problems, checkCoverageMarkers($text, $name));
        $copies[$name] = $text;
        $total += $functions;
    }
    if ($problems !== []) {
        foreach ($problems as $problem) {
            echo "FAIL $problem\n";
        }

        return 1;
    }
    if ($check) {
        echo "PASS every function records itself\n";

        return 0;
    }

    if (!is_dir($outputDir) && !mkdir($outputDir) && !is_dir($outputDir)) {
        throw new RuntimeException('Cannot initialize coverage directory.');
    }
    $copies['.gdignore'] = '';
    $copies['.gitignore'] = "*\n";
    foreach ($copies as $name => $text) {
        $destination = $outputDir.'/'.$name;
        if (file_put_contents($destination, $text) !== strlen($text)) {
            throw new RuntimeException("Cannot write coverage file $name.");
        }
    }
    foreach (glob($outputDir.'/*.gd') ?: [] as $path) {
        if (!array_key_exists(basename($path), $copies) && !unlink($path)) {
            throw new RuntimeException('Cannot remove a stale coverage copy.');
        }
    }

    printf("wrote %d instrumented copies (%d functions) to godot/.coverage\n", count($copies) - 2, $total);

    return 0;
}

if (realpath($_SERVER['SCRIPT_FILENAME'] ?? '') === __FILE__) {
    $root = dirname(__DIR__, 2);
    try {
        exit(coverageCopies($root.'/godot/original/port', $root.'/godot/.coverage', in_array('--check', $argv, true)));
    } catch (RuntimeException $exception) {
        fwrite(STDERR, $exception->getMessage().PHP_EOL);
        exit(1);
    }
}
