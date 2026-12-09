#!/usr/bin/env php
<?php

declare(strict_types=1);

use function Hellcats\MacResources\readFile;

require_once dirname(__DIR__).'/original/check_sync.php';

function expectEqual(mixed $actual, mixed $expected, string $description): void
{
    if ($actual !== $expected) {
        throw new RuntimeException($description."\nExpected: ".var_export($expected, true)."\nActual: ".var_export($actual, true));
    }
}

function checkSourceExtraction(): void
{
    $oneLine = "int one_line(int a) /* c */\n{\n  return a;\n}";
    $wrapped = "void wrapped(int a,\n             int b) /* Original: FUN_x */\n{\n  if (a) {\n    b = 1;\n  }\n}";
    $noted = "void noted /* c */ (int a /* (one) */,\n           int b /* two */)\n{\n  return;\n}";
    $semi = "int semi /* x */ (int a /* one; two */,int b)\n{\n  return a;\n}";
    $source = implode("\n", [$oneLine, $wrapped, $noted, $semi])."\n";
    foreach (['one_line' => $oneLine, 'wrapped' => $wrapped, 'noted' => $noted, 'semi' => $semi] as $name => $definition) {
        expectEqual(extractFunction($source, $name), $definition, "Extract $name");
    }

    $target = "void target_routine /* Original: FUN_2 */\n   (short b)\n{\n  b = 1;\n}";
    $decoy = <<<'C'
        /* see also
         * the gauge (target_routine flags 0x0f), drawn after (other_helper, x)
         */
        void decoy /* Original: FUN_1 */
           (short a)
        {
          return;
        }
        C;
    expectEqual(extractFunction($decoy."\n".$target."\n", 'target_routine'), $target, 'Ignore a function name in a comment');
}

function checkChangedSource(string $root, string $manifest, array $rows): void
{
    $before = readFile($manifest);
    $fixture = sys_get_temp_dir().'/hellcats-sync-'.bin2hex(random_bytes(6));
    if (!mkdir($fixture, 0700)) {
        throw new RuntimeException('Cannot create source-drift fixture');
    }
    try {
        $paths = ['docs/DECOMPILATION_INVENTORY.json' => true];
        foreach ($rows as $row) {
            foreach (['source_file', 'target_file', 'deterministic_test'] as $field) {
                if (!empty($row[$field])) {
                    $paths[$row[$field]] = true;
                }
            }
        }
        $changed = $rows[0]['source_file'];
        foreach (array_keys($paths) as $path) {
            $destination = $fixture.'/'.$path;
            $parent = dirname($destination);
            if (!is_dir($parent) && !mkdir($parent, 0700, true)) {
                throw new RuntimeException("Cannot create fixture directory $parent");
            }
            $contents = readFile($root.'/'.$path);
            if ($path === $changed) {
                $contents = preg_replace('/return param_1 \^ param_2 << 2;/', 'return param_1 ^ param_2 << 3;', $contents, 1, $changes);
                expectEqual($changes, 1, 'Change one mapped function in the fixture');
            }
            if (file_put_contents($destination, $contents) !== strlen($contents)) {
                throw new RuntimeException("Cannot write fixture file $destination");
            }
        }
        [$report, $errors] = checkSync($manifest, $fixture);
        expectEqual($report['source_changed'], 1, 'Detect one changed function');
        expectEqual(count($errors), 1, 'Report one error');
        expectEqual(str_contains($errors[0], 'SOURCE_CHANGED'), true, 'Identify source drift');
        expectEqual(readFile($manifest), $before, 'Preserve the manifest bytes');
    } finally {
        $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($fixture, FilesystemIterator::SKIP_DOTS), RecursiveIteratorIterator::CHILD_FIRST);
        foreach ($files as $file) {
            $file->isDir() ? rmdir($file->getPathname()) : unlink($file->getPathname());
        }
        rmdir($fixture);
    }
}

try {
    $root = dirname(__DIR__, 2);
    $manifest = $root.'/godot/original/mappings/functions.json';
    $rows = syncJson($manifest)['functions'];
    [$report, $errors] = checkSync($manifest, $root);
    expectEqual($errors, [], 'Current source is synchronized');
    expectEqual($report['decompiled_functions'], 740, 'Count decompiled functions');
    expectEqual($report['mapped_functions'], count($rows), 'Count mapped functions');
    expectEqual($report['not_ported_functions'], 740 - count($rows), 'Count unmapped functions');
    expectEqual(
        $report['behaviorally_verified'],
        count(array_filter($rows, static fn (array $row): bool => $row['behaviorally_verified'])),
        'Count behaviorally verified mappings',
    );
    expectEqual(count($rows) >= 3, true, 'Manifest has enough mappings to exercise the verifier');
    checkSourceExtraction();
    checkChangedSource($root, $manifest, $rows);
    echo "PASS strict-port synchronization, source extraction and drift detection\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
