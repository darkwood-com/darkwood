<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id03_fixture_cases.php';

const ID03_SUITES = ['helpers', 'glyph', 'panel', 'boxes', 'supersample', 'gauges', 'downsample', 'remap', 'prepare'];

function id03Cases(string $suite): iterable
{
    return match ($suite) {
        'helpers' => id03HelpersCases(), 'glyph' => id03GlyphCases(), 'panel' => id03PanelCases(),
        'boxes' => id03BoxesCases(), 'supersample' => id03SupersampleCases(), 'gauges' => id03GaugesCases(),
        'downsample' => id03DownsampleCases(), 'remap' => id03RemapCases(), 'prepare' => id03PrepareCases(),
    };
}

function id03CaseLogs(array $logs, array $overrides): array
{
    foreach ($logs as &$log) {
        [$kind, $key] = $log;
        if (isset($overrides[$kind][$key])) {
            $log[7] = $overrides[$kind][$key];
        }
    }
    unset($log);

    return $logs;
}

function id03GenerateFixture(string $suite): array
{
    [$base, $logs] = id03FixtureSetup($suite);
    $image = segmentBinary('ID03');
    $support = [ID03_ID02 => segmentBinary('ID02'), ID03_ID01 => segmentBinary('ID01')];
    $entries = [];
    foreach (id03Cases($suite) as $case) {
        [$name, $method, $routine, $frame, $args, $writes] = $case;
        $writes = id03MaskedWrites($writes);
        $overrides = $case[7] ?? [];
        $caseLogs = id03CaseLogs($logs, $overrides);
        [$changes, $d0, $a7] = runSegmentCase($image, $routine, $frame, [...$base, ...$writes], $caseLogs, $support, ID03_MEMORY);
        $entry = [
            'name' => $name, 'method' => $method, 'args' => array_map(static fn (int $arg): int => $arg & 0xffffffff, $args),
            'writes' => $writes, 'changes' => $changes,
        ];
        if ($suite === 'prepare') {
            $entry['call_logs'] = fixtureSegmentLogs($caseLogs);
        }
        $entry['a7'] = $a7;
        if ($case[6] ?? false) {
            $entry['d0'] = $d0 & 0xffffffff;
        }
        if ($suite !== 'prepare' && $overrides !== []) {
            $entry['call_logs'] = fixtureSegmentLogs($caseLogs);
        }
        $entries[] = $entry;
    }

    return [
        'memory_size' => ID03_MEMORY, 'a5' => SEGMENT_A5, 'stack_top' => SEGMENT_STACK_TOP,
        'stack_guard' => SEGMENT_STACK_GUARD, 'common_writes' => $base,
        'call_logs' => fixtureSegmentLogs($logs), 'cases' => $entries,
    ];
}

/** Supply inputs to the Leyte host runner while it still uses the Python interpreter. */
function id03ExportInputs(string $suite): array
{
    [$writes, $logs] = id03FixtureSetup($suite);
    $cases = [];
    foreach (id03Cases($suite) as $case) {
        [$name, $method, $routine, $frame, $args, $caseWrites] = $case;
        $fields = [];
        if ($suite === 'prepare') {
            $fields['call_logs'] = id03CaseLogs($logs, $case[7]);
        }
        $fields['a7'] = true;
        if ($case[6] ?? false) {
            $fields['d0'] = 0xffffffff;
        }
        if ($suite !== 'prepare' && !empty($case[7])) {
            $fields['call_logs'] = id03CaseLogs($logs, $case[7]);
        }
        $entry = [
            'name' => $name, 'method' => $method, 'routine' => $routine, 'frame' => $frame,
            'args' => array_map(static fn (int $arg): int => $arg & 0xffffffff, $args),
            'writes' => id03MaskedWrites($caseWrites), 'fields' => (object) $fields,
        ];
        $cases[] = $entry;
    }

    return ['memory_size' => ID03_MEMORY, 'a5' => SEGMENT_A5, 'stack_top' => SEGMENT_STACK_TOP,
        'stack_guard' => SEGMENT_STACK_GUARD, 'common_writes' => $writes, 'call_logs' => $logs, 'cases' => $cases];
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true) || in_array($argv[2] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_id03_cases.php [SUITE [OUTPUT]]\n";
        echo 'Suites: '.implode(', ', ID03_SUITES).". Omit SUITE to generate all.\n";
        exit(0);
    }
    if ($argc === 3 && $argv[1] === '--inputs' && in_array($argv[2], ID03_SUITES, true)) {
        echo json_encode(id03ExportInputs($argv[2]), JSON_THROW_ON_ERROR)."\n";
        exit(0);
    }
    $suite = $argv[1] ?? null;
    if ($argc > 3 || ($suite !== null && !in_array($suite, ID03_SUITES, true))) {
        throw new \InvalidArgumentException('Choose a known ID03 suite and at most one output file.');
    }
    foreach ($suite === null ? ID03_SUITES : [$suite] as $name) {
        $output = overlayFixtureOutput([$argv[0], ...array_slice($argv, 2)], 'id03_'.$name);
        $fixture = id03GenerateFixture($name);
        writeOverlayFixture($fixture, $output);
        printf("%s: %d cases\n", $name, count($fixture['cases']));
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
