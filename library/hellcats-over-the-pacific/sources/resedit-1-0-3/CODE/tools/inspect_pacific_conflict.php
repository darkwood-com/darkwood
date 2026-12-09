<?php

declare(strict_types=1);

namespace Hellcats\PacificConflict;

require_once __DIR__.'/pacific_conflict.php';

function sectionTables(string $data, array $header): array
{
    $candidates = [];
    $fileSize = strlen($data);
    foreach ($header as $index => $start) {
        if ($start < HEADER_SIZE || $start >= $fileSize) {
            continue;
        }
        $table = [];
        $monotonic = true;
        for ($offset = $start; $offset + 4 <= $fileSize && count($table) < 2048; $offset += 4) {
            $value = readBigEndian($data, $offset, 4);
            if ($value < HEADER_SIZE || $value >= $fileSize) {
                if (count($table) >= 3) {
                    $candidates[] = ['header_index' => $index, 'table_start' => $start,
                        'entries' => $table, 'note' => 'break on out-of-range'];
                }
                break;
            }
            if ($table !== [] && $value < $table[array_key_last($table)]) {
                $monotonic = false;
            }
            $table[] = $value;
        }
        if (count($table) >= 3) {
            $candidates[] = ['header_index' => $index, 'table_start' => $start, 'entry_count' => count($table),
                'monotonic' => $monotonic, 'first' => $table[0], 'last' => $table[array_key_last($table)]];
        }
    }

    return $candidates;
}

function inspectSection(string $data, string $name, int $start, int $size, array $signatures, string $source): array
{
    $sample = min(1024, $size, strlen($data) - $start);
    $words = intdiv($sample, 2);
    $score = $words > 0 ? round(opcodeHits($data, $start, $sample, $signatures) / $words, 4, PHP_ROUND_HALF_EVEN) : 0;

    return ['name' => $name, 'offset' => $start, 'size' => $size,
        'entropy' => round(byteEntropy(substr($data, $start, min($size, 65536))), 4, PHP_ROUND_HALF_EVEN),
        'code_score' => $score, 'source' => $source];
}

function inspectSections(string $data, array $header, array $signatures): array
{
    $sections = [];
    $fileSize = strlen($data);
    $firstEnd = $header[1];
    if ($firstEnd > HEADER_SIZE && $firstEnd <= $fileSize) {
        $size = $firstEnd - HEADER_SIZE;
        $sections[HEADER_SIZE.':'.$size] = inspectSection(
            $data, 'segment_1_after_header', HEADER_SIZE, $size, $signatures, 'u32[1]=length, start=0x20',
        );
    }
    $starts = array_slice($header, 1, 3, true);
    $sorted = $starts;
    sort($sorted);
    foreach ($starts as $index => $start) {
        if ($start < HEADER_SIZE || $start >= $fileSize) {
            continue;
        }
        $next = $fileSize;
        foreach ($sorted as $candidate) {
            if ($candidate > $start) {
                $next = $candidate;
                break;
            }
        }
        $size = $next - $start;
        $sections[$start.':'.$size] ??= inspectSection(
            $data, "at_offset_u32[$index]", $start, $size, $signatures, 'header offset 0x'.dechex($start),
        );
    }
    usort($sections, static fn (array $a, array $b): int => $a['offset'] <=> $b['offset']);

    return $sections;
}

function inspectReport(string $path, string $data): array
{
    $fileSize = strlen($data);
    $signatures = array_fill_keys(BASIC_SIGNATURES, true);
    $header32 = $header16 = [];
    for ($index = 0; $index < 4; ++$index) {
        $header32[] = readBigEndian($data, $index * 4, 4) ?? 0;
    }
    for ($index = 0; $index < 16; ++$index) {
        $header16[] = readBigEndian($data, $index * 2, 2) ?? 0;
    }
    $regions = [];
    $total = 0;
    $window = 64;
    for ($offset = HEADER_SIZE; $offset + $window <= $fileSize; $offset += 32) {
        $hits = opcodeHits($data, $offset, $window, $signatures);
        $density = $hits / 32;
        if ($density >= 0.08) {
            ++$total;
            if (count($regions) < 50) {
                $regions[] = ['offset' => $offset, 'window' => $window, 'hits' => $hits,
                    'density' => round($density, 4, PHP_ROUND_HALF_EVEN)];
            }
        }
    }
    $hex = static fn (int $value): string => '0x'.dechex($value);

    return [
        'file' => realpath($path), 'file_size' => $fileSize, 'header_u32' => array_map($hex, $header32),
        'header_u32_dec' => $header32, 'header_u16_first_16' => array_map($hex, $header16),
        'table_candidates' => sectionTables($data, $header32), 'code_like_region_count' => $total,
        'code_like_regions_sample' => $regions, 'sections' => inspectSections($data, $header32, $signatures),
    ];
}

try {
    $options = parsePacificArguments($argv, ['-o' => 'output', '--output' => 'output', '--sections-json' => 'sections']);
    if (isset($options['help'])) {
        echo "Usage: php inspect_pacific_conflict.php [INPUT] [-o FILE] [--sections-json FILE]\n";
        exit(0);
    }
    $path = pacificInput($options);
    $data = readBinary($path);
    if (strlen($data) !== FILE_SIZE) {
        fprintf(STDERR, "Note: file size %d (expected %d)\n", strlen($data), FILE_SIZE);
    }
    $report = inspectReport($path, $data);
    $json = reportJson($report);
    if (isset($options['output'])) {
        writeReport($options['output'], $json);
    } else {
        echo $json."\n";
    }
    if (isset($options['sections'])) {
        writeReport($options['sections'], reportJson(['sections' => $report['sections'], 'file_size' => $report['file_size']]));
    }
} catch (\InvalidArgumentException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(2);
} catch (\RuntimeException | \JsonException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
