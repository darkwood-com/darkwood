#!/usr/bin/env php
<?php

declare(strict_types=1);

/*
The mappings the smoke session never ran (runtime_verified false), split by whether the
original program can reach them at all.

A function is unreachable when every reference to it in the original bytes (tools/decomp/xrefs.php:
branches, PC-relative addresses, jump-table uses, relocated pointers) lies inside functions that are
themselves unreachable; one with no reference at all is the base case. Its missing coverage is
expected. The rest are reachable gaps the session could close.

Conservative: a reference counts as live when it lies in a function that ran, in a routine the
runtime writes outside the 740 (docs/architecture/GAME_RUNTIME.md's table), in the overlay's data (definition
records and other tables past its code), or anywhere no known function encloses. One exception:
install_overlay_service_table (ID02 0x1b42) only stores slot addresses in the overlay's host table
(its pairs as the runtime's id02_1b42 writes them), so its LEA of a slot is live only when the
overlay uses that host entry: in its bytes, an operand $off(aN) once aN holds the host pointer
($1b5a0), or in its semantic C, host_world + off. Two more kinds of reference are dead: an
overlay MOVE.L #routine, $slot.l into a slot no instruction ever reads (configure_renderer_for_display
fills span_filler_2 / _3, which nothing calls), and one inside a block DEAD_BLOCKS proves never
entered.

Some reachable gaps need what the runtime's sessions do not stage: NEEDS names them with what
each needs: a failure (an error path; a session stages one only through the program's own saved
files, as smoke_session.gd --missing-scenery does), another machine than the runtime's (a Mac short
of memory, a device colour table of its own), another scenery file (a definition whose key no object
of Pacific Conflict's world tree carries: checked against the tree, placed_keys), or longer or flown
play (a landing, a kill, a fire, an AI out of ammunition: the scripted sessions steer only roughly
and last minutes, and the original's random damage decides the rest). The
document lists them apart.

Writes docs/generated/RUNTIME_COVERAGE.md with --write; --check fails when that document is stale.

Usage: php tools/original/coverage_gaps.php [--list | --write | --check]
*/

use Hellcats\Decomp\Capstone68k;
use const Hellcats\Decomp\OVERLAY_DELTA;
use function Hellcats\Decomp\overlayXrefs;
use function Hellcats\Decomp\segmentXrefs;
use function Hellcats\Decomp\signed;
use function Hellcats\MacResources\bytesAt;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u16;
use function Hellcats\MacResources\u32;
use function Hellcats\MacResources\writeFile;

require dirname(__DIR__).'/decomp/xrefs.php';
require dirname(__DIR__).'/decomp/capstone.php';

const OVERLAY = 'Pacific Conflict';
const WORLD_ROOT = 0x22994;
const HOST_POINTER = '$1b5a0.l';
const HOST_BASE = 0x1388;
const INSTALLER = 0x1B42;
const UNUSED_HOST = 'unused host entry';
const DEAD_BLOCKS = [
    // The depth-4 branch is unreachable after the depth-8 gate at 0xc328.
    [0xC444, 0xC486],
];
const UNPLACED = [
    'create_spinner_controller' => 0x6,
    'spin_object_heading' => 0x6,
    'create_singleton_type10_controller' => 0x10,
    'create_sinking_controller' => 0x16,
    'tick_sinking_controller' => 0x16,
];
const NEEDS = [
    'fatal_memory_error_exit' => ['only on a failure', 'the Memory Manager refusing a block (out of memory)'],
    'overlay_printf' => ['only on a failure', 'an overlay diagnostic: a carrier without a deck tag (0x15154), a fractal block still in use when its owner is released (release_fractal_reference)'],
    'widen_printf_format' => ['only on a failure', 'an overlay diagnostic (overlay_printf\'s format)'],
    'show_caution_alert_with_number' => ['only on a failure', 'a failed start-up check (system, display) or a failed load'],
    'show_sound_error_dialog_once' => ['only on a failure', 'a sound resource that cannot be loaded'],
    'show_resource_file_error_box' => ['only on a failure', 'MENU 2 missing from the application\'s resources'],
    'realloc_and_clear_handle_a5safe' => ['only on another machine', 'a purgeable handle the Memory Manager has purged (a Mac short of memory; ensure_handle_allocated, overlay 0xdb0)'],
    'clear_ctab_size_callback' => ['only on another machine', 'a device colour table mapping two of the first 200 palette entries to one index (build_palette_index_map then picks service $46a)'],
    'create_spinner_controller' => ['only with another scenery', 'an object of definition key 0x6, which Pacific Conflict\'s world tree never places (its controllers are made only through a descriptor\'s key byte, _call_class_factory)'],
    'spin_object_heading' => ['only with another scenery', 'an object of definition key 0x6, which Pacific Conflict\'s world tree never places (its controllers are made only through a descriptor\'s key byte, _call_class_factory)'],
    'create_singleton_type10_controller' => ['only with another scenery', 'an object of definition key 0x10, which Pacific Conflict\'s world tree never places (its controllers are made only through a descriptor\'s key byte, _call_class_factory)'],
    'create_sinking_controller' => ['only with another scenery', 'an object of definition key 0x16, which Pacific Conflict\'s world tree never places (its controllers are made only through a descriptor\'s key byte, _call_class_factory)'],
    'tick_sinking_controller' => ['only with another scenery', 'an object of definition key 0x16, which Pacific Conflict\'s world tree never places (its controllers are made only through a descriptor\'s key byte, _call_class_factory)'],
    'ai_fly' => ['only in longer or flown play', 'an AI aircraft left with two rounds or fewer (+0x682) after a dive or bombing run: its out-of-ammunition state 0x11162'],
    'ai_script_try_fire_burst' => ['only in longer or flown play', 'a route AI reaching its firing phase (tick_ai_1b310_approach_fire phase 2, or the B-17\'s waypoint 4 in Flying Fortress, which --mission 5 --seconds 900 with the player parked does not reach)'],
    'destroy_flak_controller' => ['only in longer or flown play', 'the player destroying a flak battery (definition key 0x1a)'],
    'refuel_dialog_filter_proc' => ['only in longer or flown play', 'a touchdown and stop on a friendly deck or runway (outcome 9: run_flight_session\'s refuel)'],
    'any_mission_kills_recorded' => ['only in longer or flown play', 'a touchdown and stop on a friendly deck or runway (outcome 9: run_flight_session\'s refuel)'],
    'respawn_player_at_anchor' => ['only in longer or flown play', 'a touchdown and stop on a friendly deck or runway (outcome 9: run_flight_session\'s refuel), then the next sortie'],
    'fill_pose_history_flags' => ['only in longer or flown play', 'a touchdown and stop on a friendly deck or runway (outcome 9: run_flight_session\'s refuel), then the next sortie'],
    'load_player_fuel_and_bombs' => ['only in longer or flown play', 'a touchdown and stop on a friendly deck or runway (outcome 9: run_flight_session\'s refuel), then the next sortie'],
    'tally_destroyed_entity' => ['only in longer or flown play', 'the player destroying a target (a kill tallied)'],
    'create_ground_fire_controller' => ['only in longer or flown play', 'an aircraft set burning by its damage (+0x684 bit 0x10, update_aircraft_damage_state)'],
    'spawn_ground_fire_object' => ['only in longer or flown play', 'an aircraft set burning by its damage (+0x684 bit 0x10, update_aircraft_damage_state)'],
    'attach_ground_fire' => ['only in longer or flown play', 'an aircraft set burning by its damage (+0x684 bit 0x10, update_aircraft_damage_state)'],
    'destroy_ground_fire_controller' => ['only in longer or flown play', 'an aircraft set burning by its damage (+0x684 bit 0x10, update_aircraft_damage_state)'],
    'animate_ground_fire' => ['only in longer or flown play', 'an aircraft set burning by its damage (+0x684 bit 0x10, update_aircraft_damage_state)'],
    'tick_ground_fire' => ['only in longer or flown play', 'an aircraft set burning by its damage (+0x684 bit 0x10, update_aircraft_damage_state)'],
];

function atOrBefore(array $addresses, int $address): ?int
{
    $low = 0;
    $high = count($addresses);
    while ($low < $high) {
        $middle = intdiv($low + $high, 2);
        if ($addresses[$middle] <= $address) {
            $low = $middle + 1;
        } else {
            $high = $middle;
        }
    }

    return $addresses[$low - 1] ?? null;
}

function placedKeys(string $image): array
{
    $keys = $visited = [];
    $pending = [WORLD_ROOT];
    while ($pending !== []) {
        $node = array_pop($pending);
        if (isset($visited[$node])) {
            continue;
        }
        $visited[$node] = true;
        if (ord(bytesAt($image, $node, 1)) !== 3) {
            $keys[ord(bytesAt($image, $node + 1, 1))] = true;
            continue;
        }
        $count = signed(u16($image, $node + 0x18), 16);
        for ($index = 0; $index < $count; $index++) {
            $pending[] = WORLD_ROOT + u32($image, $node + 0x1A + 0x18 * $index + 0x14);
        }
    }

    return $keys;
}

function deadStoreSites(array $instructions): array
{
    $writes = $reads = [];
    foreach ($instructions as ['mnemonic' => $mnemonic, 'operands' => $operands, 'address' => $address]) {
        if ($mnemonic === 'move.l' && preg_match('~^#\$[0-9a-f]+, \$([0-9a-f]+)\.l$~D', $operands, $matches)) {
            $writes[hexdec($matches[1])][] = $address;
            continue;
        }
        preg_match_all('~\$([0-9a-f]+)\.l~', $operands, $matches);
        foreach ($matches[1] as $location) {
            $reads[hexdec($location)] = true;
        }
    }

    return array_fill_keys(array_merge([], ...array_values(array_diff_key($writes, $reads))), true);
}

function hostSlots(string $path): array
{
    $text = readFile($path);
    if (!preg_match('~^func id02_1b42\b[\s\S]*?(?=\nfunc |\z)~m', $text, $function)) {
        throw new RuntimeException('Cannot find id02_1b42 in the runtime');
    }
    $slots = [];
    preg_match_all('~\[(-0x[0-9a-f]+), (0x[0-9a-f]+)\]~', $function[0], $matches, PREG_SET_ORDER);
    foreach ($matches as [$_, $a5, $slot]) {
        $slots[hexdec($slot)] = HOST_BASE - hexdec(substr($a5, 1));
    }

    return $slots;
}

function usedHostEntries(array $instructions, string $decompilation): array
{
    $holders = $used = [];
    foreach ($instructions as $index => $instruction) {
        $operands = $instruction['operands'];
        if (str_starts_with($operands, HOST_POINTER.', a')) {
            $holders[substr($operands, -2)] = $index;
        }
        foreach ($holders as $register => $receivedAt) {
            if ($index - $receivedAt > 12) {
                unset($holders[$register]);
                continue;
            }
            preg_match_all('~\$([0-9a-f]+)\('.preg_quote($register, '~').'\)~', $operands, $matches);
            foreach ($matches[1] as $offset) {
                $used[hexdec($offset)] = true;
            }
        }
    }
    preg_match_all('~host_world \+ 0x([0-9a-f]+)\)~', $decompilation, $matches);
    foreach ($matches[1] as $offset) {
        $used[hexdec($offset)] = true;
    }

    return $used;
}

function identity(string $segment, int $address): string
{
    return $segment.':'.$address;
}

function references(string $root, string $segment, int $address): array
{
    $found = $segment === OVERLAY ? overlayXrefs($root, $address) : segmentXrefs($root, $segment, $address);
    $references = [];
    foreach ($found as $reference) {
        if (!preg_match('~^(ID0\d|overlay): .* at (?:file )?(0x[0-9a-f]+)~', $reference, $match)) {
            continue;
        }
        $slot = preg_match('~\$([0-9a-f]+)\(A5\)~', $reference, $operand) ? hexdec($operand[1]) : -1;
        $references[] = [$match[1] === 'overlay' ? OVERLAY : $match[1], hexdec($match[2]), $slot];
    }

    return $references;
}

function coverage(string $root): array
{
    $base = $root.'/godot/original/';
    $rows = json_decode(readFile($base.'mappings/functions.json'), true, flags: JSON_THROW_ON_ERROR)['functions'];
    $inventory = json_decode(readFile($root.'/docs/DECOMPILATION_INVENTORY.json'), true, flags: JSON_THROW_ON_ERROR);
    $starts = $names = [];
    foreach ($inventory['functions'] ?? $inventory as $row) {
        $address = hexdec($row['original_address']);
        $starts[$row['segment']][$address] = 'inventory';
        $names[identity($row['segment'], $address)] = $row['semantic_name'];
    }
    $runtime = readFile($root.'/docs/architecture/GAME_RUNTIME.md');
    preg_match_all('~^\| (ID0\d|Pacific Conflict) \| (0x[0-9a-f]+) \|~m', $runtime, $matches, PREG_SET_ORDER);
    foreach ($matches as [$_, $segment, $offset]) {
        $address = hexdec($offset) + ($segment === OVERLAY ? OVERLAY_DELTA : 0);
        $starts[$segment][$address] = 'written';
    }
    $sortedStarts = [];
    foreach ($starts as $segment => $entries) {
        $offsets = array_keys($entries);
        sort($offsets, SORT_NUMERIC);
        $sortedStarts[$segment] = $offsets;
    }
    $image = readFile($base.'mac/data/scenery/Pacific Conflict');
    $codeLength = u32($image, 4);
    $overlayEnd = OVERLAY_DELTA + $codeLength;
    $placed = placedKeys($image);
    foreach (UNPLACED as $handler => $key) {
        if (isset($placed[$key])) {
            throw new RuntimeException("UNPLACED names keys the world tree places: $handler ($key)");
        }
    }
    $decoder = new Capstone68k(skipData: true);
    $instructions = $decoder->disassemble(bytesAt($image, OVERLAY_DELTA, $codeLength), OVERLAY_DELTA);
    $instructionAddresses = array_column($instructions, 'address');
    $unusedStores = deadStoreSites($instructions);
    $slots = hostSlots($base.'mac/machine/unexported.gd');
    $usedHosts = usedHostEntries($instructions, readFile($root.'/sources/resedit-1-0-3/CODE/Pacific Conflict.decomp.c'));

    $byKey = $unrun = $refs = [];
    foreach ($rows as $row) {
        $segment = str_contains($row['source_file'], OVERLAY) ? OVERLAY : substr(basename($row['source_file']), 0, 4);
        $address = hexdec($row['source_address']);
        $key = identity($segment, $address);
        $byKey[$key] = $row;
        if (empty($row['runtime_verified'])) {
            $unrun[$key] = true;
            $refs[$key] = references($root, $segment, $address);
        }
    }
    $container = static function (string $segment, int $at, int $slot) use (
        $overlayEnd, $unusedStores, $instructionAddresses, $sortedStarts, $slots, $usedHosts, $starts,
    ): ?string {
        if ($segment === OVERLAY) {
            if ($at >= $overlayEnd) {
                return null;
            }
            $instruction = atOrBefore($instructionAddresses, $at);
            if ($instruction !== null && isset($unusedStores[$instruction])) {
                return UNUSED_HOST;
            }
            foreach (DEAD_BLOCKS as [$start, $end]) {
                if ($at >= $start && $at < $end) {
                    return UNUSED_HOST;
                }
            }
        }
        $start = atOrBefore($sortedStarts[$segment] ?? [], $at);
        if ($segment === 'ID02' && $start === INSTALLER && isset($slots[$slot]) && !isset($usedHosts[$slots[$slot]])) {
            return UNUSED_HOST;
        }
        if ($start === null || $starts[$segment][$start] === 'written') {
            return null;
        }

        return identity($segment, $start);
    };
    $holders = [];
    foreach ($refs as $key => $references) {
        foreach ($references as $reference) {
            $holders[$key][] = $container(...$reference);
        }
    }
    $dead = [];
    do {
        $changed = false;
        foreach (array_diff_key($unrun, $dead) as $key => $_) {
            foreach ($holders[$key] ?? [] as $holder) {
                if ($holder === null || ($holder !== $key && $holder !== UNUSED_HOST && !isset($dead[$holder]))) {
                    continue 2;
                }
            }
            $dead[$key] = true;
            $changed = true;
        }
    } while ($changed);

    $referrer = static function (string $segment, int $at, int $slot) use ($overlayEnd, $sortedStarts, $slots, $usedHosts, $starts, $names): string {
        if ($segment === OVERLAY && $at >= $overlayEnd) {
            return 'overlay data';
        }
        $start = atOrBefore($sortedStarts[$segment] ?? [], $at);
        if ($start === null) {
            return sprintf('%s 0x%x', $segment, $at);
        }
        if ($segment === 'ID02' && $start === INSTALLER) {
            $host = $slots[$slot] ?? 0;

            return sprintf('the host table (+0x%x, %s by the overlay)', $host, isset($slots[$slot]) && isset($usedHosts[$host]) ? 'used' : 'unused');
        }
        if ($starts[$segment][$start] === 'written') {
            return sprintf('runtime-written %s 0x%x', $segment, $start);
        }

        return $names[identity($segment, $start)] ?? sprintf('%s 0x%x', $segment, $start);
    };

    return [$rows, $unrun, $dead, $byKey, $refs, $referrer];
}

function ordered(array $set, array $byKey): array
{
    $keys = array_keys($set);
    usort($keys, static function (string $left, string $right) use ($byKey): int {
        $a = $byKey[$left];
        $b = $byKey[$right];

        return strcmp(basename($a['target_file']), basename($b['target_file']))
            ?: hexdec($a['source_address']) <=> hexdec($b['source_address']);
    });

    return $keys;
}

function counters(array $byKey, array $unrun, array $dead): array
{
    $counts = [];
    foreach ($byKey as $key => $row) {
        $file = basename($row['target_file']);
        $status = !isset($unrun[$key]) ? 'ran' : (isset($dead[$key]) ? 'unreachable' : 'reachable');
        $counts[$file] ??= ['ran' => 0, 'unreachable' => 0, 'reachable' => 0];
        $counts[$file][$status]++;
    }
    ksort($counts, SORT_STRING);

    return $counts;
}

function document(array $rows, array $unrun, array $dead, array $byKey, array $refs, callable $referrer): string
{
    $kinds = [
        'only on a failure' => 'Error paths; the failure each needs.',
        'only on another machine' => 'What another Mac than the runtime\'s would do; what each needs.',
        'only with another scenery' => 'Definitions the Pacific Conflict scenery never instantiates.',
        'only in longer or flown play' => 'What the scripted sessions do not fly or wait for; what each needs.',
    ];
    $staged = array_fill_keys(array_keys($kinds), []);
    $open = [];
    foreach (array_diff_key($unrun, $dead) as $key => $_) {
        $kind = NEEDS[$byKey[$key]['target_function']][0] ?? null;
        if ($kind === null) {
            $open[$key] = true;
        } else {
            $staged[$kind][$key] = true;
        }
    }
    $statements = [];
    foreach ($staged as $kind => $group) {
        $statements[] = count($group).' '.$kind;
    }
    $lines = [
        '# Runtime coverage', '',
        "Generated by `tools/original/coverage_gaps.php --write` from the mappings' `runtime_verified`",
        '(`tests/original/mac/fixtures/smoke_coverage.json`) and the original bytes; do not edit by hand (`--check`',
        "in validation). The rules for reachable and unreachable are in that tool's docstring.", '',
        sprintf('%d of %d mappings have run in the runtime\'s sessions; %d have not: %d the original can never reach, %s, %d otherwise.',
            count($rows) - count($unrun), count($rows), count($unrun), count($dead), implode(', ', $statements), count($open)),
        '', '| File | Ran | Reachable, not run | Unreachable |', '|---|---|---|---|',
    ];
    foreach (counters($byKey, $unrun, $dead) as $file => $count) {
        $lines[] = "| $file | {$count['ran']} | {$count['reachable']} | {$count['unreachable']} |";
    }
    array_push($lines, '', '## Reachable, not run yet', '');
    if ($open === []) {
        $lines[] = 'None: every mapping not run is accounted for in the sections below.';
    } else {
        array_push($lines, 'Each with what references it in the original (at most three).', '',
            '| Function | Address | Referenced from |', '|---|---|---|');
    }
    foreach (ordered($open, $byKey) as $key) {
        $holders = [];
        foreach ($refs[$key] as $reference) {
            $holders[] = $referrer(...$reference);
        }
        $holders = array_unique($holders);
        sort($holders, SORT_STRING);
        $shown = implode(', ', array_slice($holders, 0, 3));
        if (count($holders) > 3) {
            $shown .= ' (+'.(count($holders) - 3).')';
        }
        $row = $byKey[$key];
        $lines[] = sprintf('| `%s` `%s` | %s | %s |', basename($row['target_file']), $row['target_function'], $row['source_address'], $shown);
    }
    foreach ($kinds as $kind => $intro) {
        array_push($lines, '', "## Reachable $kind", '', $intro, '', '| Function | Address | Needs |', '|---|---|---|');
        foreach (ordered($staged[$kind], $byKey) as $key) {
            $row = $byKey[$key];
            $lines[] = sprintf('| `%s` `%s` | %s | %s |', basename($row['target_file']),
                $row['target_function'], $row['source_address'], NEEDS[$row['target_function']][1]);
        }
    }
    array_push($lines, '', '## Unreachable in the original', '',
        'No reference, or only references from other unreachable code or unused host-table entries.', '', '| Function | Address |', '|---|---|');
    foreach (ordered($dead, $byKey) as $key) {
        $row = $byKey[$key];
        $lines[] = sprintf('| `%s` `%s` | %s |', basename($row['target_file']), $row['target_function'], $row['source_address']);
    }

    return implode("\n", $lines)."\n";
}

try {
    $mode = $argv[1] ?? '';
    if ($argc > 2 || !in_array($mode, ['', '--help', '--check', '--write', '--list'], true)) {
        fwrite(STDERR, "Usage: php tools/original/coverage_gaps.php [--list | --write | --check]\n");
        exit(2);
    }
    if ($mode === '--help') {
        echo "Usage: php tools/original/coverage_gaps.php [--list | --write | --check]\n";
        exit(0);
    }
    $root = dirname(__DIR__, 2);
    [$rows, $unrun, $dead, $byKey, $refs, $referrer] = coverage($root);
    if ($mode === '--check' || $mode === '--write') {
        $relative = 'docs/generated/RUNTIME_COVERAGE.md';
        $path = $root.'/'.$relative;
        $text = document($rows, $unrun, $dead, $byKey, $refs, $referrer);
        if ($mode === '--check') {
            if (!is_file($path) || readFile($path) !== $text) {
                echo "FAIL $relative is stale; rerun with --write\n";
                exit(1);
            }
            echo "PASS runtime coverage document is up to date\n";
        } else {
            writeFile($path, $text);
            echo "wrote $relative\n";
        }
        exit(0);
    }

    $table = counters(array_intersect_key($byKey, $unrun), $unrun, $dead);
    printf("%d of %d mappings ran in the smoke session; %d did not:\n", count($rows) - count($unrun), count($rows), count($unrun));
    printf("  %-22s %9s %11s\n", 'file', 'reachable', 'unreachable');
    foreach ($table as $file => $count) {
        printf("  %-22s %9d %11d\n", $file, $count['reachable'], $count['unreachable']);
    }
    printf("  %-22s %9d %11d\n", 'total', array_sum(array_column($table, 'reachable')), array_sum(array_column($table, 'unreachable')));
    if ($mode === '--list') {
        foreach (['unreachable in the original' => $dead, 'reachable, not run yet' => array_diff_key($unrun, $dead)] as $label => $set) {
            echo "$label:\n";
            foreach (ordered($set, $byKey) as $key) {
                $row = $byKey[$key];
                printf("  %s:%s (%s)\n", basename($row['target_file']), $row['target_function'], $row['source_address']);
            }
        }
    }
} catch (RuntimeException|JsonException $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(2);
}
