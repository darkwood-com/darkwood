<?php

declare(strict_types=1);

namespace Hellcats\QA;

use Hellcats\Decomp\Capstone68k;
use JsonException;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use RuntimeException;
use Throwable;

use function Hellcats\Decomp\branches;
use function Hellcats\Decomp\relocatedCells;
use function Hellcats\MacResources\readFile;
use function Hellcats\MacResources\u16;
use function Hellcats\MacResources\u32;

require_once __DIR__.'/cli_test.php';
require_once dirname(__DIR__).'/decomp/capstone.php';
require_once dirname(__DIR__).'/decomp/xrefs.php';
require_once dirname(__DIR__).'/mac_resources/hfs.php';

const ROOT = __DIR__.'/../..';
const GODOT = ROOT.'/godot';
const MAC = GODOT.'/original/mac';
const CODE = ROOT.'/sources/resedit-1-0-3/CODE';
const JUMP_TABLE = MAC.'/data/jump_table.json';
const SCENERY = MAC.'/data/scenery/Pacific Conflict';
const RUNNER = GODOT.'/tests/run_all.gd';
const RUNTIME_DOC = ROOT.'/docs/architecture/GAME_RUNTIME.md';

const LOADER_TARGETS = [
    [2, 0x199e, 0x19a2, 776],
    [5, 0, 4, 1368],
    [6, 0x0e0c, 0x0e10, 392],
    [6, 0x096a, 0x096e, 424],
    [6, 0x09d4, 0x09d8, 432],
    [7, 0x018c, 0x0190, 1408],
];

function document(string $path): array
{
    try {
        $data = json_decode(readFile($path), true, flags: JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException("Invalid JSON at $path: ".$error->getMessage(), previous: $error);
    }
    expect(is_array($data), "$path must hold a JSON array or object");
    return $data;
}

function relative(string $path): string
{
    return str_starts_with($path, ROOT.'/') ? substr($path, strlen(ROOT) + 1) : $path;
}

function treeFiles(string $root, string $pattern): array
{
    $paths = [];
    foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, RecursiveDirectoryIterator::SKIP_DOTS)) as $file) {
        if ($file->isFile() && fnmatch($pattern, $file->getFilename())) {
            $paths[] = $file->getPathname();
        }
    }
    sort($paths, SORT_STRING);
    return $paths;
}

function captures(string $pattern, string $text, int $group = 1): array
{
    preg_match_all($pattern, $text, $matches);
    return $matches[$group];
}

function rows(string $pattern, string $text): array
{
    preg_match_all($pattern, $text, $matches, PREG_SET_ORDER);
    return $matches;
}

/** Format diagnostics the same way the original runner displayed its lists. */
function listText(array $values): string
{
    return '['.implode(', ', array_map(static fn (string|int $value): string =>
        is_int($value) ? (string) $value : "'".str_replace("'", "\\'", $value)."'", $values)).']';
}

function reportProblems(string $label, array $problems): void
{
    expect($problems === [], "$label:\n  ".implode("\n  ", $problems));
}

function runnerPaths(string $text): array
{
    $marker = 'const TEST_PATHS := [';
    $start = strpos($text, $marker);
    expect($start !== false, 'run_all.gd: TEST_PATHS constant not found');
    $start += strlen($marker);
    $end = strpos($text, ']', $start);
    expect($end !== false, "run_all.gd: TEST_PATHS closing ']' not found");
    $body = substr($text, $start, $end - $start);
    // Normalize single-quoted strings and comments before decoding the literal list.
    $tokens = <<<'REGEX'
~"(?:\\.|[^"\\])*"|'(?:\\.|[^'\\])*'|\#[^\r\n]*~s
REGEX;
    try {
        $body = preg_replace_callback($tokens, static fn (array $token): string => match ($token[0][0]) {
            '#' => '',
            "'" => json_encode(stripcslashes(substr($token[0], 1, -1)), JSON_THROW_ON_ERROR),
            default => $token[0],
        }, $body);
        $body = preg_replace('/,\s*$/', '', $body);
        $paths = json_decode("[$body]", true, flags: JSON_THROW_ON_ERROR);
    } catch (JsonException $error) {
        throw new RuntimeException('run_all.gd: could not parse TEST_PATHS ('.$error->getMessage().')', previous: $error);
    }
    expect(is_array($paths) && count(array_filter($paths, is_string(...))) === count($paths), 'run_all.gd: TEST_PATHS must be a list of strings');
    return $paths;
}

function checkRunnerLayout(): void
{
    expect(is_file(RUNNER), 'Missing godot/tests/run_all.gd');
    $paths = runnerPaths(readFile(RUNNER));
    $twice = array_keys(array_filter(array_count_values($paths), static fn (int $count): bool => $count > 1));
    sort($twice, SORT_STRING);
    $missing = array_filter($paths, static fn (string $path): bool => !is_file(GODOT.'/'.preg_replace('~res://~', '', $path, 1)));
    $onDisk = array_map(static fn (string $path): string => str_replace('\\', '/', 'res://'.substr($path, strlen(GODOT) + 1)),
        treeFiles(GODOT.'/tests', 'test_*.gd'));
    $unlisted = array_diff($onDisk, $paths);
    expect($twice === [] && $missing === [] && $unlisted === [], 'run_all.gd TEST_PATHS: listed twice '.listText($twice)
        .', missing files '.listText($missing).', unlisted tests '.listText($unlisted));
}

function checkLoaderTargets(): void
{
    $table = document(JUMP_TABLE);
    expect(isset($table['entries']) && is_array($table['entries']) && array_is_list($table['entries']),
        JUMP_TABLE." must hold an object with array key 'entries'");
    $byOffset = array_column($table['entries'], null, 'a5_offset');
    foreach (LOADER_TARGETS as [$segment, $tail, $entrypoint, $entryOffset]) {
        $label = sprintf('loader target segment %d at 0x%x', $segment, $entrypoint);
        expect($entrypoint === $tail + 4, "$label: entrypoint_offset must equal stored_tail + 4");
        // Remove the CODE 0 header and move from the entry start to its JMP.
        $offset = $table['jump_table_offset'] + $entryOffset - 16 + 2;
        expect(isset($byOffset[$offset]), sprintf('%s: no jump-table entry at A5+0x%x', $label, $offset));
        $entry = $byOffset[$offset];
        expect($entry['segment'] === $segment && $entry['target'] === $entrypoint,
            sprintf('%s: jump table has segment %d +0x%x', $label, $entry['segment'], $entry['target']));
    }
}

function checkGameScenes(): void
{
    $main = readFile(GODOT.'/launcher/Main.tscn');
    expect(str_contains($main, 'path="res://original/Game.tscn"'), 'launcher/Main.tscn must instance res://original/Game.tscn');
    $project = readFile(GODOT.'/project.godot');
    expect(str_contains($project, 'run/main_scene="res://native/Game.tscn"'), 'project.godot main scene must be res://native/Game.tscn');
    foreach (['hellcats', 'docs', 'data/mission_01', 'tests/unit', 'tests/integration'] as $path) {
        expect(!file_exists(GODOT.'/'.$path), "godot/$path belongs to the removed MVP prototype or the old layout");
    }
}

function checkKind2Bytes(): void
{
    $binary = ROOT.'/sources/mac-os-9/Pacific Conflict';
    expect(is_file($binary), "Missing binary: $binary");
    $data = readFile($binary);
    expect(strlen($data) >= 0xb57a, 'Pacific Conflict too small: '.strlen($data));
    // The JSR sites load 0x1a48, the free epilogue. Allocation starts at 0x1a68.
    foreach ([
        [0x4ed8, '45f900001a484e922940004c', 'kind2 first JSR'],
        [0x4ee6, '4e9229400044', 'kind2 second JSR'],
        [0xb572, '47f900001a484e93', 'B572 LEA/JSR'],
        [0x1a48, '23c900020c606014', '$1A48 free-epi'],
        [0x1a64, '245f4e75', '$1A64 free RTS'],
        [0x1a68, '48e73020', '$1A68 prologue'],
        [0x1a6c, '242f0010', '$1A68 size slot'],
    ] as [$offset, $hex, $label]) {
        $actual = bin2hex(substr($data, $offset, intdiv(strlen($hex), 2)));
        expect($actual === $hex, "$label drifted: $actual");
    }
}

function checkGlobalAliasDocs(): void
{
    $aliases = [];
    foreach (glob(CODE.'/*.decomp.c') as $path) {
        $segment = basename($path, '.decomp.c');
        $bare = $names = [];
        foreach (rows('~^#define\s+(\w+)\s+_?(DAT_[0-9A-Fa-f]+|PTR_\w+)\b[ \t]*(/\*)?~m', readFile($path)) as $row) {
            [, $alias, $symbol] = $row;
            if (empty($row[3])) {
                $bare[] = $alias;
            }
            $names[] = $alias;
            $aliases[$segment][$symbol] = $alias;
        }
        $twice = array_keys(array_filter(array_count_values($names), static fn (int $count): bool => $count > 1));
        sort($twice, SORT_STRING);
        expect($bare === [] && $twice === [], "$segment aliases: without an evidence comment ".listText(array_slice($bare, 0, 5))
            .', defined twice '.listText(array_slice($twice, 0, 5)));
    }
    $wrong = [];
    foreach (glob(GODOT.'/original/port/*.gd') as $path) {
        $stem = basename($path, '.gd');
        $segment = $stem === 'pacific_conflict' ? 'Pacific Conflict' : $stem;
        foreach (rows('~^const _?(DAT_[0-9a-f]{8}): int = 0x[0-9a-f]+ ## (\w+)~m', readFile($path)) as [, $symbol, $name]) {
            $alias = $aliases[$segment][$symbol] ?? $name;
            if ($alias !== $name) {
                $wrong[] = basename($path)." $symbol: $name (alias $alias)";
            }
        }
    }
    expect($wrong === [], 'strict-port constants not named by their alias: '.listText(array_slice($wrong, 0, 5)));
}

function inventory(): array
{
    $inventory = document(ROOT.'/docs/DECOMPILATION_INVENTORY.json');
    return $inventory['functions'] ?? $inventory;
}

function checkSymbolFunctionNames(): void
{
    $names = [];
    foreach (inventory() as $row) {
        $names[$row['segment']][hexdec($row['original_address'])] = $row['semantic_name'];
    }
    $doc = readFile(ROOT.'/docs/reference/DECOMPILATION_SYMBOLS.md');
    $section = explode('## Functions', $doc, 2)[1] ?? '';
    $table = explode("\n## ", $section, 2)[0];
    $wrong = $unknown = [];
    $count = 0;
    foreach (rows('~^\| `FUN_([0-9a-f]{8})` \(([^)]+)\) \| `(\w+)`~m', $table) as [, $address, $segment, $name]) {
        if (str_contains($segment, 'not decompiled')) {
            continue;
        }
        ++$count;
        $offset = hexdec($address);
        if (!array_key_exists($offset, $names[$segment] ?? [])) {
            $unknown[] = "$segment FUN_$address";
        } elseif ($names[$segment][$offset] !== $name) {
            $wrong[] = "$segment FUN_$address: $name (inventory {$names[$segment][$offset]})";
        }
    }
    expect($count > 0 && $wrong === [] && $unknown === [], "symbol table function names: $count rows, not the inventory's "
        .listText(array_slice($wrong, 0, 5)).', not in it '.listText(array_slice($unknown, 0, 5)));
}

function checkOptionalCapstone(): string
{
    try {
        new Capstone68k();
        return 'available (Capstone 5)';
    } catch (RuntimeException $error) {
        return 'skipped ('.$error->getMessage().')';
    }
}

function checkOptionalGhidra(): string
{
    $root = getenv('GHIDRA_INSTALL_DIR');
    $root = $root === false ? '/Users/math/Sites/tests/ghidra_12.1.x' : $root;
    return is_file("$root/support/analyzeHeadless") ? "available ($root)" : 'skipped (analyzeHeadless not found)';
}

function runtimeSource(): string
{
    return implode("\n", array_map(readFile(...), treeFiles(MAC, '*.gd')));
}

function installedTraps(string $source): array
{
    $installed = captures('~install\((0xa[0-9a-f]{3})~', $source);
    foreach (captures('~for word in \[([^\]]*)\]~', $source) as $group) {
        array_push($installed, ...captures('~0xa[0-9a-f]{3}~', $group, 0));
    }
    return array_fill_keys(array_map(hexdec(...), $installed), true);
}

/** Every referenced jump-table slot, local routine, overlay pointer and trap needs a runtime target. */
function checkRuntimeCoverage(): void
{
    $source = runtimeSource();
    $entries = array_column(document(JUMP_TABLE)['entries'], null, 'a5_offset');
    $segmentMethods = document(MAC.'/data/segment_methods.json');
    $overlayMethods = array_fill_keys(array_map(hexdec(...), array_keys(document(MAC.'/data/overlay_methods.json'))), true);
    $provided = array_filter($entries, static fn (array $entry): bool => !empty($entry['method']))
        + array_fill_keys(array_map(hexdec(...), captures('~stand_ins\[(0x[0-9a-f]+)\] =~', $source)), true);
    $locals = [];
    foreach (rows('~register_local\((\d+), (0x[0-9a-f]+)~', $source) as [, $segment, $offset]) {
        $locals[$segment][hexdec($offset)] = true;
    }
    // SysEnvirons fallback traps belong to a route the runtime does not take.
    $installed = installedTraps($source) + [0xa260 => true, 0xa207 => true];
    $problems = [];
    foreach (glob(GODOT.'/original/port/*.gd') as $path) {
        $port = readFile($path);
        $name = basename($path);
        $constants = [];
        foreach (rows('~^const (\w+): int = (0x[0-9a-f]+)~m', $port) as [, $symbol, $offset]) {
            $constants[$symbol] = hexdec($offset);
        }
        $value = static fn (string $token): ?int => str_starts_with($token, '0x') ? hexdec($token) : ($constants[$token] ?? null);
        foreach (captures('~_jt\((\w+)~', $port) as $token) {
            $offset = $value($token);
            if ($offset !== null && isset($entries[$offset]) && !isset($provided[$offset])) {
                $problems[] = sprintf('%s: jump-table slot $%x has no routine', $name, $offset);
            }
        }
        if (str_starts_with($name, 'ID')) {
            $segment = (int) substr($name, 2, 2);
            foreach (captures('~_local\((\w+)~', $port) as $token) {
                $offset = $value($token);
                if ($offset !== null && !isset($segmentMethods[$segment][sprintf('0x%x', $offset)]) && !isset($locals[$segment][$offset])) {
                    $problems[] = sprintf('%s: segment %d offset 0x%x has no routine', $name, $segment, $offset);
                }
            }
        }
        foreach (captures('~_trap\((\w+)~', $port) as $token) {
            $word = $value($token);
            if ($word !== null && $word >= 0xa000 && $word <= 0xafff && !isset($installed[$word])) {
                $problems[] = sprintf('%s: trap %04x (%s) is not installed', $name, $word, $token);
            }
        }
    }
    for ($segment = 1; $segment <= 9; ++$segment) {
        $bytes = readFile(CODE."/ID0$segment.bin");
        for ($offset = 0; $offset < strlen($bytes) - 6; $offset += 2) {
            if (!in_array(u16($bytes, $offset), [0x486d, 0x41ed, 0x43ed, 0x45ed, 0x47ed, 0x49ed], true)) {
                continue;
            }
            $slot = u16($bytes, $offset + 2);
            $unload = u16($bytes, $offset + 4) === 0xa9f1;
            if ($slot > 0 && $slot < 0x8000 && isset($entries[$slot]) && !isset($provided[$slot]) && !$unload) {
                $problems[] = sprintf('ID0%d 0x%x: slot $%x passed as a procedure has no routine', $segment, $offset, $slot);
            }
        }
    }
    $scenery = readFile(SCENERY);
    $port = readFile(GODOT.'/original/port/pacific_conflict.gd');
    preg_match('~^const RTS_ONLY := \[([^\]]*)\]~m', $port, $rtsOnly);
    $covered = $overlayMethods;
    foreach ([
        captures('~0x[0-9a-f]+~', $rtsOnly[1] ?? '', 0),
        captures('~code_table\[(0x[0-9a-f]+)\] =~', $port.$source),
        captures('~(0x[0-9a-f]+): "_~', $source),
    ] as $offsets) {
        $covered += array_fill_keys(array_map(hexdec(...), $offsets), true);
    }
    $text = u32($scenery, 4);
    foreach (array_keys(relocatedCells($scenery)) as $cell) {
        $target = u32($scenery, 0x20 + $cell);
        if ($target < $text && !isset($covered[$target])) {
            $problems[] = sprintf('overlay cell 0x%x: code pointer 0x%x has no routine', $cell, $target);
        }
    }
    foreach (glob(CODE.'/*.decomp.c') as $path) {
        foreach (rows('~Unexported functions? at (ID0\d|overlay) offsets? (0x[0-9a-f]+)~', readFile($path)) as [, $segment, $address]) {
            $offset = hexdec($address);
            $ported = $segment === 'overlay' ? isset($overlayMethods[$offset - 0x20])
                : isset($segmentMethods[(int) substr($segment, 2)][sprintf('0x%x', $offset)]);
            if ($ported) {
                $problems[] = sprintf('%s: the unexported block at %s 0x%x names a ported function', basename($path), $segment, $offset);
            }
        }
    }
    reportProblems('runtime coverage', $problems);
}

/** Run a companion PHP CLI check. */
function tool(string $path, string ...$arguments): string
{
    return runSuccess(ROOT, [PHP_BINARY, ROOT.'/'.$path, ...$arguments]);
}

function checkReseditMirror(): void
{
    tool('tools/original/import_resedit.php', '--check');
}

function checkRoutedPort(): void
{
    tool('tools/native/gen_routed_port.php', '--check');
}

function checkLeyteOverlay(): void
{
    tool('tools/mac_resources/leyte_correspondence.php', '--check');
    foreach ([
        'extract_overlay.php', 'names_from_correspondence.php', 'semantic_overlay.php', 'a5_map.php',
        'gen_host_ports.php', 'extract_resources.php', 'build_jump_table.php', 'gen_loader_fixture.php',
        'gen_leyte_id02_reconstructed_cases.php', 'build_segment_methods.php', 'build_glue_slots.php', 'overlay_map.php',
        'overlay_placement.php', 'gen_overlay_port.php', 'gen_leyte_overlay_cases.php', 'gen_leyte_overlay_reconstructed_cases.php',
        'gen_leyte_runtime_cases.php', 'gen_leyte_id03_reconstructed_cases.php', 'gen_leyte_id04_reconstructed_cases.php',
    ] as $script) {
        tool("tools/leyte/$script", '--check');
    }
}

function checkLeyteLoader(): void
{
    tool('tools/leyte/loader_check.php');
}

function check104Rebuild(): void
{
    tool('tools/mac_resources/update_1_0_4.php', '--check');
}

function check104Sound(): void
{
    tool('tools/original/check_1_0_4_sound.php');
    tool('tools/original/gen_id02_104_sound_cases.php', '--check');
}

function checkSourceExtraction(): void
{
    tool('tools/qa/test_strict_port_sync.php');
}

function macCrossReferences(string $segment, int $target): array
{
    return json_decode(tool('tools/decomp/xrefs.php', $segment, sprintf('0x%x', $target), '--json'), true, flags: JSON_THROW_ON_ERROR);
}

function checkXrefs(): void
{
    foreach ([
        ['ID04', 0x432, ['jump-table slot $172', 'ID02: JSR $172(A5) at 0x2fe2']],
        ['Pacific Conflict', 0x155d8, ['overlay: long 0x155b8 at file 0x1aaf0 (after 0016)']],
        ['ID05', 0x3ba, ['ID05: JSR d16(PC) at 0x57c']],
        ['Pacific Conflict', 0x54, ['overlay: BSR.L at 0x16e6']],
        ['Pacific Conflict', 0x168ae, []],
        ['ID05', 0xba8, []],
    ] as [$segment, $target, $expected]) {
        $actual = macCrossReferences($segment, $target);
        expect($actual === $expected, sprintf('xrefs %s 0x%x: %s, expected %s',
            $segment, $target, listText($actual), listText($expected)));
    }
}

function functionStarts(): array
{
    $starts = [];
    foreach (inventory() as $row) {
        $starts[$row['segment']][hexdec($row['original_address'])] = true;
    }
    foreach ($starts as &$segment) {
        ksort($segment, SORT_NUMERIC);
    }
    unset($segment);
    return $starts;
}

function routineIndex(): string
{
    $index = strstr(readFile(RUNTIME_DOC), '## Routines outside the 740');
    expect($index !== false, 'The runtime routine index is missing');
    $end = strpos($index, "\n## ", 5);
    return $end === false ? $index : substr($index, 0, $end);
}

function isUnloadHandle(string $segment): bool
{
    $uses = array_slice(macCrossReferences($segment, 4), 1);
    foreach ($uses as $use) {
        if (!preg_match('~^(\w+): PEA .+ at 0x([0-9a-f]+)$~', $use, $match)
            || u16(readFile(CODE."/{$match[1]}.bin"), hexdec($match[2]) + 4) !== 0xa9f1) {
            return false;
        }
    }
    return $uses !== [];
}

function checkEntryPoints(): void
{
    $starts = functionStarts();
    $index = strstr(readFile(RUNTIME_DOC), '## Routines outside the 740');
    expect($index !== false, 'The runtime routine index is missing');
    $indexed = [];
    foreach (rows('~\| (ID0\d) \| (0x[0-9a-f]+) \|~', $index) as [, $segment, $target]) {
        $indexed[$segment][hexdec($target)] = true;
    }
    $problems = [];
    foreach (document(JUMP_TABLE)['entries'] as $entry) {
        $segment = 'ID0'.$entry['segment'];
        $target = (int) $entry['target'];
        if (isset($starts[$segment][$target]) || isset($indexed[$segment][$target]) || ($target === 4 && isUnloadHandle($segment))) {
            continue;
        }
        if (!preg_match(sprintf('~\b0x0*%x\b~', $target), strtolower(readFile(CODE."/$segment.decomp.c")))) {
            $problems[] = sprintf('jump-table slot $%x -> %s 0x%x is not accounted for', $entry['a5_offset'], $segment, $target);
        }
    }
    $image = readFile(SCENERY);
    $code = u32($image, 4);
    $known = array_fill_keys([0x4b0, 0xd23a, 0x15134, 0x16208, 0x12740, 0x12744, 0x12f70, 0x14326, 0x177f0], true);
    foreach (array_keys(relocatedCells($image)) as $cell) {
        $target = u32($image, 0x20 + $cell);
        if ($target > 0 && $target < $code && !isset($starts['Pacific Conflict'][$target + 0x20]) && !isset($known[$target])) {
            $problems[] = sprintf('overlay pointer at runtime 0x%x -> 0x%x lands on no known entry', $cell, $target);
        }
    }
    reportProblems('entry points', $problems);
}

function nextEntry(array $starts, int $start, int $end): int
{
    foreach (array_keys($starts) as $entry) {
        if ($entry > $start) {
            return $entry;
        }
    }
    return $end;
}

function words(string $bytes): array
{
    return strlen($bytes) < 2 ? [] : array_values(unpack('n*', substr($bytes, 0, strlen($bytes) & ~1)));
}

/** Trap words issued by the glue routine at each ID09 jump-table slot. */
function glueTraps(array $entries, array $starts): array
{
    $glue = readFile(CODE.'/ID09.bin');
    $targets = $starts;
    $glueEntries = array_filter($entries, static fn (array $entry): bool => $entry['segment'] === 9);
    foreach ($glueEntries as $entry) {
        $targets[(int) $entry['target']] = true;
    }
    ksort($targets, SORT_NUMERIC);
    $issued = [];
    foreach ($glueEntries as $entry) {
        $target = (int) $entry['target'];
        $end = nextEntry($targets, $target, strlen($glue));
        $issued[$entry['a5_offset']] = [];
        foreach (words(substr($glue, $target, $end - $target)) as $word) {
            if (($word >> 12) === 0xa) {
                $issued[$entry['a5_offset']][$word & ~0x400] = true;
            }
        }
    }
    return $issued;
}

function checkTrapAnnotations(): void
{
    $starts = functionStarts();
    $glue = glueTraps(document(JUMP_TABLE)['entries'], $starts['ID09']);
    $problems = [];
    foreach (glob(CODE.'/*.decomp.c') as $path) {
        $segment = basename($path, '.decomp.c');
        if (in_array($segment, ['ID00', 'ID09'], true)) {
            continue;
        }
        $data = readFile($segment === 'Pacific Conflict' ? SCENERY : CODE."/$segment.bin");
        $definitions = json_decode(tool('tools/decomp/inventory_functions.php', '--definitions', $path), true, flags: JSON_THROW_ON_ERROR);
        foreach ($definitions as $definition) {
            $ids = $definition['original_ids'];
            if ($ids === []) {
                continue;
            }
            $start = hexdec(substr($ids[array_key_last($ids)], 4));
            $end = nextEntry($starts[$segment], $start, strlen($data));
            $region = substr($data, $start, $end - $start);
            $issued = array_fill_keys(array_map(static fn (int $word): int => $word & ~0x400, words($region)), true);
            foreach ($glue as $slot => $traps) {
                if (str_contains($region, pack('nn', 0x4ead, $slot))) {
                    $issued += $traps;
                }
            }
            $body = $definition['body'];
            $label = "$segment {$definition['name']}";
            foreach (array_unique(array_map(hexdec(...), captures('~/\*[^*]*?\$([Aa][0-9A-Fa-f]{3})\b~', $body))) as $word) {
                if (!isset($issued[$word & ~0x400])) {
                    $problems[] = sprintf('%s: $%X is neither in its bytes nor in a glue it calls', $label, $word);
                }
            }
            foreach (array_unique(array_map(hexdec(...), captures('~/\*[^*]*?\bJT \$([0-9a-fA-F]{2,3})\b~', $body))) as $slot) {
                $opcodes = [0x4ead, 0x486d, ...array_map(static fn (int $register): int => 0x41ed | ($register << 9), range(0, 7))];
                if (!array_any($opcodes, static fn (int $opcode): bool => str_contains($region, pack('nn', $opcode, $slot)))) {
                    $problems[] = sprintf('%s: JT $%x is not used in its bytes', $label, $slot);
                }
            }
            foreach (array_unique(array_map(hexdec(...), captures('~/\*[^*]*?\b(?:BSR|BSR\.[WLS]|JSR)\s+(?:file\s+)?0x([0-9a-fA-F]+)\b~', $body))) as $target) {
                $candidates = $segment === 'Pacific Conflict' ? [$target, $target + 0x20] : [$target];
                if (!array_any($candidates, static fn (int $candidate): bool => branches($region, $candidate - $start) !== [])) {
                    $problems[] = sprintf('%s: no branch to 0x%x in its bytes', $label, $target);
                }
            }
        }
    }
    reportProblems('call annotations', $problems);
}

/** Return a function's adjoining GDScript documentation, or null if the function is absent. */
function routineHeader(array $lines, string $name): ?array
{
    $pattern = '~^(?:static )?func '.preg_quote($name, '~').'\(~';
    foreach ($lines as $offset => $line) {
        if (preg_match($pattern, $line)) {
            $header = [];
            for ($previous = $offset - 1; $previous >= 0 && str_starts_with($lines[$previous], '##'); --$previous) {
                $header[] = $lines[$previous];
            }
            return array_reverse($header);
        }
    }
    return null;
}

function checkPortHeaders(): void
{
    $mapping = document(GODOT.'/original/mappings/functions.json');
    $targets = [];
    foreach ($mapping['functions'] ?? $mapping as $row) {
        $targets[$row['target_file']][$row['target_function']][] = hexdec($row['source_address']);
    }
    ksort($targets, SORT_STRING);
    $problems = [];
    foreach ($targets as $path => $functions) {
        $lines = explode("\n", readFile(ROOT.'/'.$path));
        ksort($functions, SORT_STRING);
        foreach ($functions as $name => $addresses) {
            $header = routineHeader($lines, $name);
            if ($header === null) {
                $problems[] = "$path: $name not found";
                continue;
            }
            $accepted = [];
            foreach ($addresses as $address) {
                array_push($accepted, $address, $address - 0x20, $address + 0x20);
            }
            if (preg_match('~^## (0x[0-9a-f]+)~', $header[0] ?? '', $lead)) {
                if (!in_array(hexdec($lead[1]), $accepted, true)) {
                    $problems[] = "$path: $name leads with {$lead[1]}, not its source address";
                }
            } elseif (!array_any($accepted, static fn (int $address): bool => preg_match(sprintf('~0x0*%x\b~', $address), implode(' ', $header)) === 1)) {
                $problems[] = "$path: $name does not cite its source address";
            }
        }
    }
    reportProblems('strict-port headers', $problems);
}

function checkRuntimeHeaders(): void
{
    $sources = array_map(static fn (string $path): array => explode("\n", readFile(MAC.'/'.$path)), [
        'machine/unexported.gd', 'machine/overlay_loader.gd', 'toolbox/toolbox.gd',
    ]);
    $problems = [];
    $count = 0;
    foreach (explode("\n", routineIndex()) as $line) {
        $cells = array_map(trim(...), array_slice(explode('|', $line), 1, -1));
        if (count($cells) < 4 || !preg_match('~^0x[0-9a-f]+$~D', $cells[1])) {
            continue;
        }
        ++$count;
        $names = array_values(array_filter(captures('~`([^`]+)`~', $cells[3]),
            static fn (string $name): bool => !str_ends_with($name, '.gd')));
        $name = $names[0] ?? '';
        $header = null;
        foreach ($sources as $source) {
            $header = routineHeader($source, $name);
            if ($header !== null) {
                break;
            }
        }
        $label = "$cells[0] $cells[1]:";
        if ($header === null) {
            $problems[] = "$label $name is not defined in the runtime";
        } elseif (!preg_match(sprintf('~0x0*%x\b~', hexdec($cells[1])), implode(' ', $header))) {
            $problems[] = "$label $name's doc comment does not cite it";
        }
    }
    if ($count !== 35) {
        $problems[] = "the index lists $count routines, not 35";
    }
    reportProblems('runtime headers', $problems);
}

function foldTrapWord(int $word): int
{
    return ($word & 0x800) !== 0 ? $word & ~0x400 : $word;
}

function checkUnusedTraps(): string
{
    try {
        $disassembler = new Capstone68k(skipData: true);
    } catch (RuntimeException) {
        return 'skipped (capstone not installed)';
    }
    $installed = installedTraps(runtimeSource());
    $issued = [];
    $scan = static function (string $bytes, int $start, int $length) use ($disassembler, &$issued): void {
        foreach ($disassembler->disassemble(substr($bytes, $start, $length), $start) as $instruction) {
            $offset = $instruction['address'];
            if ($offset + 2 <= strlen($bytes)) {
                $word = u16($bytes, $offset);
                if (($word >> 12) === 0xa) {
                    $issued[foldTrapWord($word)] = true;
                }
            }
        }
    };
    for ($segment = 1; $segment <= 8; ++$segment) {
        $bytes = readFile(CODE."/ID0$segment.bin");
        $scan($bytes, 0, strlen($bytes));
    }
    $scenery = readFile(SCENERY);
    $scan($scenery, 0x20, u32($scenery, 4));
    $others = array_filter($installed, static fn (int $word): bool => !isset($issued[foldTrapWord($word)]), ARRAY_FILTER_USE_KEY);
    $section = explode('### Traps the game never issues', readFile(RUNTIME_DOC), 2)[1] ?? '';
    $section = explode("\n## ", $section, 2)[0];
    $listed = array_fill_keys(array_map(hexdec(...), captures('~\$(A[0-9A-F]{3})~', $section)), true);
    $pattern = '~installs (\d+) trap words|finds (\d+) issued|other (\d+), three|remaining (\d+) have~';
    $numbers = array_map(static fn (array $match): int => (int) implode('', array_slice($match, 1)),
        rows($pattern, trim(preg_replace('/\s+/', ' ', $section))));
    $expected = [count($installed), count($installed) - count($others), count($others), count($others) - 3];
    expect($numbers === $expected, 'docs/architecture/GAME_RUNTIME.md unused traps: counts '.listText($numbers)
        .', the bytes give '.listText($expected));
    $extra = array_map(static fn (int $word): string => sprintf('0x%x', $word), array_keys(array_diff_key($listed, $others)));
    $missing = array_map(static fn (int $word): string => sprintf('0x%x', $word), array_keys(array_diff_key($others, $listed)));
    sort($extra, SORT_STRING);
    sort($missing, SORT_STRING);
    expect($extra === [] && $missing === [], 'docs/architecture/GAME_RUNTIME.md unused traps: listed but issued or not installed '
        .listText($extra).', missing '.listText($missing));
    return $expected[3].' unused of '.$expected[0].' installed';
}

function checkRuntimeCoverageDoc(): string
{
    tool('tools/original/coverage_gaps.php', '--check');
    return 'up to date';
}

function checkValidationCommands(): string
{
    $commands = [
        ['tools/qa/test_re.php'], ['tools/decomp/inventory_functions.php', '--check'],
        ['tools/progress_stats.php', '--check'], ['tools/resedit.php', 'verify'], ['tools/original/check_sync.php'],
        ['tools/runtime/gen_runtime_cases.php', '--check'], ['tools/decomp/definition_table.php', '--check'],
    ];
    foreach ($commands as $command) {
        tool(...$command);
    }
    return count($commands).' commands pass';
}

function currentTexts(): iterable
{
    yield from glob(CODE.'/*.decomp.c');
    foreach (treeFiles(ROOT.'/docs', '*.md') as $path) {
        if (!in_array('history', explode('/', substr($path, strlen(ROOT.'/docs/'))), true)) {
            yield $path;
        }
    }
}

function checkConfidenceTags(): void
{
    $confidence = ['PROVEN', 'RECONSTRUCTED', 'STRONG INFERENCE', 'HYPOTHESIS', 'UNKNOWN', 'BLOCKED', 'WITHDRAWN',
        'RESTORED', 'ANNOTATED'];
    $pattern = '~\[(INFERRED|INFERENCE|CONFIRMED|LIKELY|GUESS|SPECULATIVE|UNVERIFIED|DEFERRED|MVP APPROXIMATION)\b~';
    $bad = [];
    foreach (currentTexts() as $path) {
        foreach (outputLines(readFile($path)) as $number => $line) {
            if (preg_match($pattern, $line)) {
                $bad[] = relative($path).':'.($number + 1);
            }
        }
    }
    expect($bad === [], 'confidence tags outside the vocabulary ('.implode(', ', array_map(
        static fn (string $word): string => "'$word'", $confidence)).'): '.listText(array_slice($bad, 0, 5)));
}

function checkFunctionHeaders(): void
{
    // False starts and epilogues have independent headers instead of the function header format.
    $nonFunctions = ['FUN_00001d56', 'FUN_00001db8', 'FUN_00002aba', 'FUN_00002de8', 'FUN_00003be0', 'FUN_00003c48'];
    $pattern = '~^/\*\n \* Original: (FUN_[0-9a-f]{8})[^\n]*\n(?: \*[^\n]*\n){0,3}? \* (?:Proposed|Recovered) name:~m';
    $bad = [];
    foreach (glob(CODE.'/*.decomp.c') as $path) {
        foreach (captures($pattern, readFile($path)) as $name) {
            if (!in_array($name, $nonFunctions, true)) {
                $bad[] = basename($path)." $name";
            }
        }
    }
    expect($bad === [], 'function headers not in the one-line format: '.listText(array_slice($bad, 0, 5)));
}

function checkStaleWording(): void
{
    $stale = '~not ported yet|not yet ported|\bunported\b(?! (?:overlay|function))~i';
    $bad = [];
    foreach (['godot/original', 'godot/original/mac', 'godot/tests', 'tools'] as $directory) {
        foreach (treeFiles(ROOT.'/'.$directory, '*') as $path) {
            if (!in_array(pathinfo($path, PATHINFO_EXTENSION), ['gd', 'php', 'py'], true)
                || basename($path) === 'test_regression.php'
                || in_array('.coverage', explode('/', $path), true)) {
                continue;
            }
            foreach (outputLines(readFile($path)) as $number => $line) {
                if (preg_match($stale, $line)) {
                    $bad[] = relative($path).':'.($number + 1);
                }
            }
        }
    }
    foreach (currentTexts() as $path) {
        if (str_ends_with($path, '.md') && !in_array('generated', explode('/', $path), true)) {
            foreach (outputLines(readFile($path)) as $number => $line) {
                if (preg_match('~\b\d{2,3} of (?:the )?740\b~', $line)) {
                    $bad[] = relative($path).':'.($number + 1).' (a progress count)';
                }
            }
        }
    }
    expect($bad === [], 'stale wording: '.listText(array_slice($bad, 0, 6)));
}

function checkDocLinks(): string
{
    tool('tools/qa/check_markdown_links.php');
    tool('tools/qa/check_doc_paths.php');
    return 'markdown links, docs/ and quoted code paths resolve';
}

function checkCallees(): string
{
    $output = trim(tool('tools/original/check_callees.php'));
    return str_starts_with($output, 'PASS ') ? substr($output, 5) : $output;
}

function checkCoverageCopies(): string
{
    tool('tools/original/coverage_copies.php', '--check');
    return 'every function records itself';
}

/** Keep check order stable, including the first failure reported by the CLI. */
function regressionChecks(): array
{
    return [
        'runner-layout' => checkRunnerLayout(...),
        'loader-targets' => checkLoaderTargets(...),
        'game-scenes' => checkGameScenes(...),
        '01a48-kind2-jsr-bytes' => checkKind2Bytes(...),
        'global-alias-docs' => checkGlobalAliasDocs(...),
        'symbol-function-names' => checkSymbolFunctionNames(...),
        'resedit-mirror' => checkReseditMirror(...),
        'routed-port' => checkRoutedPort(...),
        'leyte-overlay' => checkLeyteOverlay(...),
        'leyte-loader' => checkLeyteLoader(...),
        '1.0.4-rebuild' => check104Rebuild(...),
        '1.0.4-sound' => check104Sound(...),
        'runtime-coverage' => checkRuntimeCoverage(...),
        'source-extraction' => checkSourceExtraction(...),
        'xrefs' => checkXrefs(...),
        'entry-points' => checkEntryPoints(...),
        'call-annotations' => checkTrapAnnotations(...),
        'port-headers' => checkPortHeaders(...),
        'runtime-headers' => checkRuntimeHeaders(...),
        'optional-capstone' => checkOptionalCapstone(...),
        'optional-ghidra' => checkOptionalGhidra(...),
        'optional-unused-traps' => checkUnusedTraps(...),
        'doc-links' => checkDocLinks(...),
        'confidence-tags' => checkConfidenceTags(...),
        'function-headers' => checkFunctionHeaders(...),
        'stale-wording' => checkStaleWording(...),
        'validation-commands' => checkValidationCommands(...),
        'strict-port-callees' => checkCallees(...),
        'coverage-copies' => checkCoverageCopies(...),
        'optional-runtime-coverage-doc' => checkRuntimeCoverageDoc(...),
    ];
}

if (realpath($argv[0] ?? '') === __FILE__) {
    try {
        foreach (regressionChecks() as $label => $check) {
            $detail = $check();
            printf("PASS %s%s\n", $label, $detail === null ? '' : ': '.$detail);
        }
        echo "All deterministic QA regression checks passed.\n";
    } catch (Throwable $error) {
        printf("FAIL %s\n", $error->getMessage());
        exit(1);
    }
}
