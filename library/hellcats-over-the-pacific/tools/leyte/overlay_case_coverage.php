<?php

declare(strict_types=1);

namespace Hellcats\Leyte;

use Hellcats\Decomp\Capstone68k;
use Hellcats\Original\Unicorn68k;
use RuntimeException;
use Throwable;

use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u32;
use function Hellcats\Original\applyFixtureWrites;
use function Hellcats\Original\fixtureCallLog;

require_once __DIR__.'/evidence.php';
require_once __DIR__.'/leyte-runtime-map.php';
require_once dirname(__DIR__).'/original/overlay_fixtures.php';

// From the Hellcats Nix shell:
// php tools/leyte/overlay_case_coverage.php             reconstructed routines
// php tools/leyte/overlay_case_coverage.php --all       include generated routines
// php tools/leyte/overlay_case_coverage.php ROUTINE     list its unexecuted instructions

/** Execute the fixture inputs on the overlay and collect the union of instruction addresses. */
function traceOverlayFixtures(string $root, string $image, array $addresses): array
{
    $executed = $counts = [];
    $directory = "$root/godot/tests/leyte/port/fixtures";
    foreach (['overlay_cases.json', 'overlay_reconstructed_cases.json'] as $name) {
        $fixture = leyteDocument("$directory/$name");
        foreach ($fixture['cases'] as $case) {
            $method = $case['method'];
            $emulator = new Unicorn68k($image, $fixture['memory_size']);
            foreach ($case['zero'] ?? [] as [$start, $end]) {
                $emulator->write($start, str_repeat("\0", $end - $start));
            }
            applyFixtureWrites($emulator, $case['writes']);
            // The interpreter starts with clear flags, including for routines that test a bit before any arithmetic.
            $emulator->setRegister(Unicorn68k::SR, 0);
            $emulator->setRegister(Unicorn68k::D5, $case['d5_in'] ?? 0);
            $emulator->setRegister(Unicorn68k::A5, $case['a5_in'] ?? 0);
            $stubs = [];
            foreach ($case['call_logs'] ?? [] as $log) {
                $stubs[array_shift($log)] = fixtureCallLog(...$log);
            }
            // Logging stubs intercept an entry without executing any of its instructions.
            $trace = static function (int $pc) use (&$executed, $stubs): void {
                if (!isset($stubs[$pc])) {
                    $executed[$pc] = true;
                }
            };
            try {
                $emulator->call($addresses[$method], $case['args'], $fixture['stack_top'], $stubs, trace: $trace);
            } catch (RuntimeException $error) {
                throw new RuntimeException($name.' / '.$case['name'].': '.$error->getMessage(), previous: $error);
            }
            $counts[$method] = ($counts[$method] ?? 0) + 1;
        }
        unset($fixture);
    }

    return [$executed, $counts];
}

/** Print the coverage of the emulator cases without modifying the fixtures. */
function reportOverlayCoverage(string $root, array $names, bool $all): void
{
    $fork = leyteApplication($root)['data'];
    $textSize = u32($fork, 4);
    $image = substr($fork, OVERLAY_HEADER_SIZE, $textSize + u32($fork, 8));
    $manifest = leyteDocument("$root/sources/leyte-gulf-1-0/overlay_port.json");
    $addresses = array_replace(
        array_map(static fn (string $address): int => (int) hexdec($address) - OVERLAY_HEADER_SIZE, $manifest['functions']),
        array_map(hexdec(...), leyteDocument(__DIR__.'/reconstructed-routines.json')),
    );
    preg_match_all('/^(?:static )?func (\w+)\(/m',
        readFile("$root/godot/original/leyte/port/pacific_conflict_reconstructed.gd"), $reconstructed);
    [$executed, $counts] = traceOverlayFixtures($root, $image, $addresses);
    $selection = $names !== [] ? $names : ($all ? array_keys($addresses) : $reconstructed[1]);
    $disassembler = new Capstone68k(skipData: true);
    $rows = [];
    $complete = 0;
    foreach (array_intersect_key($addresses, array_fill_keys($selection, true)) as $method => $address) {
        $instructions = overlayRoutineBody($disassembler, $image, $textSize, $address);
        $missed = array_filter($instructions, static fn (array $instruction): bool => !isset($executed[$instruction['address']]));
        $rows[] = ['name' => $method, 'total' => count($instructions), 'missed' => $missed];
        $complete += (int) ($missed === []);
    }
    usort($rows, static fn (array $left, array $right): int =>
        [-count($left['missed']), $left['name']] <=> [-count($right['missed']), $right['name']]);
    printf("%d routines, %d fully executed; instructions not executed by any case:\n", count($rows), $complete);
    foreach ($rows as ['name' => $method, 'total' => $total, 'missed' => $missed]) {
        if ($missed === [] && $names === []) {
            continue;
        }
        printf("  %-40s %4d of %4d not executed, %3d cases of its own, routine 0x%x\n",
            $method, count($missed), $total, $counts[$method] ?? 0, $addresses[$method]);
        if ($names !== []) {
            foreach ($missed as ['address' => $address, 'mnemonic' => $mnemonic, 'operands' => $operands]) {
                printf("        0x%x %s %s\n", $address, $mnemonic, $operands);
            }
        }
    }
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        // The largest checked-in fixture expands beyond the standard CLI limit when decoded.
        $memoryLimit = ini_parse_quantity((string) ini_get('memory_limit'));
        if ($memoryLimit >= 0 && $memoryLimit < 512 * 1024 * 1024) {
            ini_set('memory_limit', '512M');
        }
        $names = array_filter(array_slice($argv, 1), static fn (string $arg): bool => !str_starts_with($arg, '--'));
        reportOverlayCoverage(dirname(__DIR__, 2), $names, in_array('--all', $argv, true));
    } catch (Throwable $error) {
        fwrite(STDERR, $error->getMessage()."\n");
        exit(1);
    }
}
