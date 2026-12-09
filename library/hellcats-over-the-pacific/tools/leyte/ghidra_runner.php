<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use RuntimeException;

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\writeFile;

require_once dirname(__DIR__).'/mac_resources/hfs.php';

const GHIDRA_ROOT = __DIR__.'/../..';
const GHIDRA_LEYTE = GHIDRA_ROOT.'/sources/leyte-gulf-1-0';
const GHIDRA_EVIDENCE_DIRECTORY = GHIDRA_LEYTE.'/CODE';

function ghidraArguments(array $arguments): array
{
    $output = GHIDRA_EVIDENCE_DIRECTORY;
    if (($arguments[0] ?? null) === '--output') {
        if (!isset($arguments[1]) || $arguments[1] === '') {
            throw new \InvalidArgumentException('Specify a directory after --output.');
        }
        $output = $arguments[1];
        $arguments = array_slice($arguments, 2);
    }

    return [$output, $arguments];
}

function ghidraSeeds(callable $accept): array
{
    $correspondence = json_decode(readFile(GHIDRA_LEYTE.'/correspondence.json'), true, flags: JSON_THROW_ON_ERROR);
    $seeds = [];
    foreach ($correspondence['functions'] as $entry) {
        if ($entry['leyte'] && in_array($entry['match'], ['identical', 'moved'], true) && $accept($entry['segment'])) {
            $seeds[] = hexdec($entry['leyte']);
        }
    }

    return $seeds;
}

function removeGhidraWorkspace(string $root): void
{
    $entries = new \RecursiveIteratorIterator(
        new \RecursiveDirectoryIterator($root, \FilesystemIterator::SKIP_DOTS),
        \RecursiveIteratorIterator::CHILD_FIRST,
    );
    foreach ($entries as $entry) {
        if ($entry->isDir() && !$entry->isLink()) {
            rmdir($entry->getPathname());
        } else {
            unlink($entry->getPathname());
        }
    }
    rmdir($root);
}

/** Run the same Java seed and export scripts used to produce the reconstruction evidence. */
function exportWithGhidra(
    string $project,
    string $name,
    string $inputFilename,
    string $binary,
    array $seeds,
    int $end,
    string $outputDirectory,
    array $exportOptions = [],
    bool $showLog = false,
): array {
    $headless = (getenv('GHIDRA_INSTALL_DIR') ?: '/Applications/Ghidra').'/support/analyzeHeadless';
    if (!is_executable($headless)) {
        throw new RuntimeException("Ghidra's analyzeHeadless is unavailable at $headless. Set GHIDRA_INSTALL_DIR to its installation.");
    }
    $temporary = sys_get_temp_dir().'/leyte-ghidra-'.bin2hex(random_bytes(8));
    if (!mkdir($temporary, 0700)) {
        throw new RuntimeException('Cannot create a temporary Ghidra project.');
    }

    try {
        $targets = [$name.'.c', $name.'.functions.json'];
        [$cOutput, $indexOutput] = array_map(static fn (string $file): string => "$temporary/$file", $targets);
        $input = "$temporary/$inputFilename";
        $seedFile = "$temporary/seeds.txt";
        $seeds = array_unique($seeds);
        sort($seeds, SORT_NUMERIC);
        writeFile($input, $binary);
        writeFile($seedFile, implode('', array_map(static fn (int $offset): string => sprintf("0x%x\n", $offset), $seeds)));

        $command = [
            $headless, $temporary, $project, '-import', $input,
            '-processor', '68000:BE:32:default', '-loader', 'BinaryLoader', '-loader-baseAddr', '0x0',
            '-scriptPath', __DIR__.'/ghidra', '-preScript', 'SeedLeyteOverlay.java', $seedFile,
            '-postScript', 'ExportLeyteC.java', $cOutput, $indexOutput, sprintf('0x%x', $end), ...$exportOptions,
        ];
        $log = "$temporary/analysis.log";
        $process = proc_open($command, [0 => ['file', '/dev/null', 'r'], 1 => ['file', $log, 'w'], 2 => ['redirect', 1]], $pipes);
        if (!is_resource($process)) {
            throw new RuntimeException('Could not launch the Ghidra analyzer.');
        }
        $status = proc_close($process);
        if ($showLog || $status !== 0) {
            foreach (explode("\n", readFile($log)) as $line) {
                if ($status !== 0 || preg_match('/seeded|exported|ERROR/', $line)) {
                    if (trim($line) !== '') {
                        echo trim($line)."\n";
                    }
                }
            }
        }
        if ($status !== 0) {
            throw new RuntimeException("Ghidra exited with status $status for $name.");
        }
        $index = json_decode(readFile($indexOutput), true, flags: JSON_THROW_ON_ERROR);
        $completed = count(array_filter($index, static fn (array $function): bool => $function['decompiled'] === true));
        $artifacts = [$targets[0] => readFile($cOutput), $targets[1] => readFile($indexOutput)];
        if (!is_dir($outputDirectory) && !mkdir($outputDirectory, 0777, true) && !is_dir($outputDirectory)) {
            throw new RuntimeException("Cannot create output directory $outputDirectory.");
        }
        $evidenceDirectory = realpath(GHIDRA_EVIDENCE_DIRECTORY);
        $protected = realpath($outputDirectory) === $evidenceDirectory;
        foreach ($artifacts as $file => $contents) {
            $path = "$outputDirectory/$file";
            if (($protected || dirname(realpath($path) ?: '') === $evidenceDirectory)
                && is_file($path) && readFile($path) !== $contents) {
                throw new RuntimeException("New export differs from the protected $file. Use --output with a separate directory.");
            }
        }
        foreach ($artifacts as $file => $contents) {
            $path = "$outputDirectory/$file";
            if (!is_file($path) || readFile($path) !== $contents) {
                writeFile($path, $contents);
            }
        }

        return [count($seeds), count($index), $completed];
    } finally {
        removeGhidraWorkspace($temporary);
    }
}
