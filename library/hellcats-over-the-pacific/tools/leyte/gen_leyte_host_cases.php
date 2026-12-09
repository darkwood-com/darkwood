<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use Hellcats\Original\Unicorn68k;

use function Hellcats\Original\applyFixtureWrites;
use function Hellcats\Original\fixtureMemoryChanges;
use function Hellcats\Original\fixtureSegmentLogs;
use function Hellcats\Original\segmentHandlers;
use function Hellcats\Original\segmentValue;
use function Hellcats\Original\writeOverlayFixture;

require_once dirname(__DIR__).'/original/segment_fixtures.php';

const HOST_SUITES = [
    'ID05' => ['protection', 'dialog'],
    'ID02' => ['trapfree', 'crt', 'glue', 'memory', 'draw', 'palette', 'toolbox', 'dialog'],
    'ID03' => ['helpers', 'boxes', 'downsample', 'gauges', 'glyph', 'panel', 'supersample'],
    'ID04' => ['about', 'dialog', 'draw', 'filter', 'scroll'],
];

function hostRead(string $path): string
{
    $contents = file_get_contents($path);
    if ($contents === false) {
        throw new \RuntimeException("Could not read $path.");
    }

    return $contents;
}

function hostRemap(array $a5Map, int $a5, array $extents): array
{
    $remap = [];
    foreach ($a5Map as $from => $to) {
        $remap[intval($from, 0)] = intval($to, 0);
    }
    $globals = array_filter(array_keys($remap), static fn (int $offset): bool => $offset < 0);
    rsort($globals, SORT_NUMERIC);
    $translateOffset = static function (int $offset) use ($remap, $globals, $extents): int {
        if (isset($remap[$offset])) {
            return $remap[$offset];
        }
        foreach ($globals as $base) {
            if ($base <= $offset && $offset < $base + ($extents[$base] ?? 0x40)) {
                return $offset + $remap[$base] - $base;
            }
        }

        return $offset;
    };
    $translateAddress = static fn (int $address): int => $a5 - 0x2400 <= $address && $address < $a5 + 0x600
        ? $a5 + $translateOffset($address - $a5) : $address;

    return [$translateOffset, $translateAddress];
}

function hostInputs(string $segment, string $suite, string $name): array
{
    $original = dirname(__DIR__).'/original';
    $arguments = $segment === 'ID03' ? ["$original/gen_id03_cases.php", '--inputs', $suite] : ["$original/gen_{$name}_cases.php", '--inputs'];
    $process = proc_open([PHP_BINARY, ...$arguments], [1 => ['pipe', 'w'], 2 => STDERR], $pipes);
    if ($process === false) {
        throw new \RuntimeException("Could not start the generator for $name.");
    }
    $output = stream_get_contents($pipes[1]);
    fclose($pipes[1]);
    if (proc_close($process) !== 0 || $output === false) {
        throw new \RuntimeException("Could not export the inputs for $name.");
    }

    return json_decode($output, true, flags: JSON_THROW_ON_ERROR);
}

function hostCases(string $root, string $segment, string $suite, array $manifest, array $correspondence): array
{
    $name = strtolower($segment).'_'.$suite;
    $source = hostInputs($segment, $suite, $name);
    $a5 = $source['a5'];
    $stack = $source['stack_top'];
    $guard = $source['stack_guard'];
    $isCrt = $name === 'id02_crt';
    $codeAddress = $isCrt ? 0 : 0x30000;
    $code = "$root/sources/leyte-gulf-1-0/CODE";
    $images = [$codeAddress => hostRead("$code/$segment.bin")];
    if ($segment === 'ID03') {
        $images[0x40000] = hostRead("$code/ID02.bin");
        $images[0x46000] = substr(hostRead("$code/ID01.bin"), 0, 0x22e);
    }
    if ($isCrt || ($source['includes_id01'] ?? false)) {
        $images[$isCrt ? 0x6000 : $source['id01_address']] = substr(hostRead("$root/sources/resedit-1-0-3/CODE/ID01.bin"), 0, 0x22e);
    }
    [$offset, $address] = hostRemap($manifest['a5'], $a5, $isCrt ? [-0x1608 => 0x100] : []);
    $translateWrites = static fn (array $writes): array => array_map(
        static fn (array $write): array => [$address($write[0]), $write[1], $write[2]], $writes);
    $translateLogs = static fn (array $logs): array => array_map(static function (array $log) use ($offset): array {
        if ($log[0] === 'jt') {
            $log[1] = $offset($log[1]);
        }

        return $log;
    }, $logs);
    $base = $translateWrites($source['common_writes']);
    $logs = $translateLogs($source['call_logs'] ?? []);
    $verified = ($manifest['mode'] ?? null) === 'partial' ? array_fill_keys($manifest['functions'], true) : null;
    $fixture = ['memory_size' => $source['memory_size'], 'a5' => $a5];
    if ($source['record_stack_top'] ?? !$isCrt) {
        $fixture['stack_top'] = $stack;
    }
    $fixture += ['stack_guard' => $guard, 'common_writes' => $base];
    if (isset($source['call_logs'])) {
        $fixture['call_logs'] = fixtureSegmentLogs($logs);
    }
    $cases = $failures = [];
    $skipped = 0;
    foreach ($source['cases'] as $case) {
        $method = $case['method'];
        if ($verified !== null && !isset($verified[$method])) {
            ++$skipped;
            continue;
        }
        $fields = $case['fields'];
        $writes = $translateWrites($case['writes']);
        $caseLogs = isset($fields['call_logs']) ? $translateLogs($fields['call_logs']) : $logs;
        $machine = new Unicorn68k('', $source['memory_size']);
        foreach ($images as $start => $bytes) {
            $machine->write($start, $bytes);
        }
        applyFixtureWrites($machine, $base);
        applyFixtureWrites($machine, $writes);
        $machine->setRegister(Unicorn68k::A5, $a5);
        [$stubs, $traps] = segmentHandlers($caseLogs, $a5, $codeAddress);
        $a7 = $stack;
        foreach (array_reverse($case['frame']) as [$width, $value]) {
            $a7 -= $width;
            segmentValue($machine, $a7, $width, $value);
        }
        $before = $machine->snapshot();
        $target = $manifest['relocated'][$method] ?? $correspondence[$method] ?? null;
        $routine = $target !== null ? intval($target, 16) : $case['routine'];
        try {
            $d0 = $machine->call($codeAddress + $routine, [], $a7, $stubs, $traps);
        } catch (\RuntimeException $error) {
            $failures[$case['name']] = $error->getMessage();
            continue;
        }
        $entry = ['name' => $case['name'], 'method' => $method, 'args' => $case['args'], 'writes' => $writes,
            'changes' => fixtureMemoryChanges($before, $machine->snapshot(), $guard)];
        foreach ($fields as $field => $value) {
            $entry[$field] = match ($field) {
                'a7' => $a7 - 4,
                'd0' => $d0 & $value,
                'call_logs' => fixtureSegmentLogs($caseLogs),
                'd0_mask' => $value,
            };
        }
        $cases[] = $entry;
    }
    $fixture['cases'] = $cases;
    if ($verified !== null || $failures !== []) {
        ksort($failures);
        $fixture['not_run'] = (object) $failures;
    }
    printf("%s (Leyte): %d cases (%d unverified, %d not run)\n", $name, count($cases), $skipped, count($failures));

    return $fixture;
}

try {
    $root = dirname(__DIR__, 2);
    $output = "$root/godot/tests/leyte/port/fixtures";
    $segments = [];
    for ($index = 1; $index < $argc; ++$index) {
        $argument = $argv[$index];
        if ($argument === '--help' || $argument === '-h') {
            echo "Usage: php tools/leyte/gen_leyte_host_cases.php [--output DIRECTORY] [IDnn ...]\n";
            exit(0);
        }
        if ($argument === '--output') {
            $output = $argv[++$index] ?? throw new \InvalidArgumentException('Specify an output directory.');
        } elseif (isset(HOST_SUITES[$argument])) {
            $segments[$argument] = true;
        } else {
            throw new \InvalidArgumentException("Unknown segment or option: $argument.");
        }
    }
    $manifest = json_decode(hostRead("$root/sources/leyte-gulf-1-0/host_ports.json"), true, flags: JSON_THROW_ON_ERROR)['segments'];
    $records = json_decode(hostRead("$root/sources/leyte-gulf-1-0/correspondence.json"), true, flags: JSON_THROW_ON_ERROR)['functions'];
    $correspondence = [];
    foreach ($records as $record) {
        if (!empty($record['leyte'])) {
            $correspondence[$record['segment']][$record['name']] = $record['leyte'];
        }
    }
    if (!is_dir($output) && !mkdir($output, 0777, true) && !is_dir($output)) {
        throw new \RuntimeException("Could not create $output.");
    }
    foreach (HOST_SUITES as $segment => $suites) {
        if ($segments !== [] && !isset($segments[$segment])) {
            continue;
        }
        foreach ($suites as $suite) {
            $fixture = hostCases($root, $segment, $suite, $manifest[$segment], $correspondence[$segment] ?? []);
            $prefix = strtolower($segment);
            writeOverlayFixture($fixture, "$output/{$prefix}_{$suite}_cases.json");
        }
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
