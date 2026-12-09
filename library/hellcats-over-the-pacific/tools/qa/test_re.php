<?php

declare(strict_types=1);

namespace Hellcats\QA;

use Throwable;

use function Hellcats\MacResources\readFile;

require_once __DIR__.'/cli_test.php';
require_once dirname(__DIR__).'/mac_resources/hfs.php';

function checkRetrieval(string $root): void
{
    $tool = [PHP_BINARY, "$root/tools/re_query.php"];
    $run = static fn (string ...$arguments): string => runSuccess($root, [...$tool, ...$arguments]);
    $original = 'Pacific Conflict';

    expectText($run('function', '--segment', $original, 'FUN_0000e42a'),
        'table_lerp_1b2c0', 'Original: FUN_0000e42a');
    expectText($run('function', '--segment', $original, '0xe42a'), 'Pacific Conflict::FUN_0000e42a');

    $excerpt = $run('excerpt', '--segment', $original, 'FUN_0000e792', '--lines', '120:135');
    $lines = outputLines($excerpt);
    $header = array_shift($lines);
    expect(preg_match('~^// (sources/resedit-1-0-3/CODE/Pacific Conflict\.decomp\.c):(\d+)-(\d+) '
        .'\[Pacific Conflict::FUN_0000e792 relative 120:135\]$~D', $header, $range) === 1,
        "Unexpected excerpt locator: $header");
    [$file, $first, $last] = array_slice($range, 1);
    expectSame((int) $last - (int) $first, 15, 'Excerpt covers the requested 16 lines');
    $source = outputLines(readFile("$root/$file"));
    expectSame($lines, array_slice($source, (int) $first - 1, (int) $last - (int) $first + 1),
        'Excerpt reproduces the evidence source');
    expect(!str_contains($excerpt, 'void update_aircraft_entity'), 'Excerpt stays within the requested source range');

    $block = $run('excerpt', '--segment', $original, 'FUN_0000e792', '--address', '0xf47c', '--limit', '12');
    expectText($block, 'LAB_0000f47c:');
    expect(count(outputLines($block)) <= 14, 'Address excerpt respects its line limit');
    $block = $run('excerpt', '--segment', $original, 'FUN_0000e792', '--block', 'Block 6c', '--limit', '8');
    expectText($block, 'Block 6c');
    expect(count(outputLines($block)) <= 10, 'Named excerpt respects its line limit');

    expectText($run('globals', 'table_lerp_1b2c0', '--access', 'unknown'), 'DAT_0001b2c0');
    expectText($run('globals', '--segment', $original, 'update_radar_scope'), '"DAT_0001b51c"', '"radar_tracks"');
    expectText($run('callers', 'table_lerp_1b2c0'), 'update_aircraft_entity');
    expectText($run('callees', '--segment', $original, 'FUN_0000e792'), 'Pacific Conflict::FUN_0000e42a');
    expectText($run('status', '--segment', $original, 'FUN_0000e42a', '--detail'),
        '"reconstruction_status": "VERIFIED"', '"technical_evidence"');
    expectText($run('symbol', 'DAT_0001b2c0'), 'altitude curve');
    expectText($run('source-map', 'FUN_0001358c'), 'contact_pair_hash');
    expectText($run('correspondence', '--segment', $original, 'FUN_0001358c'), '"original"', '"strict_port"');
    expectText($run('tests', 'test_effect_init', '--case', 'run'),
        'godot/tests/original/port/test_effect_init.gd:83-156 [selected test]',
        'module setup', 'res://original/port/pacific_conflict.gd', 'direct helpers: 7', 'func _plain');

    foreach ([
        ['ID02', 'FUN_000002b0', 'ansi_memset'],
        ['ID02', 'FUN_00004b62', 'init_standard_colour_indices'],
        ['ID05', 'FUN_000008b8', 'init_protection_table'],
        ['ID05', 'FUN_00000964', 'validate_protection_response'],
    ] as [$segment, $address, $semantic]) {
        expectText($run('function', '--segment', $segment, $address), $semantic);
        expectText($run('status', '--segment', $segment, $address), '"reconstruction_status": "VERIFIED"');
    }
    foreach ([
        [['function', 'FUN_00000006'], 'ambiguous function query'],
        [['function', '--segment', $original, '0xdeadbeef'], 'unsupported address mapping'],
    ] as [$arguments, $message]) {
        [$status, , $error] = runCommand($root, [...$tool, ...$arguments]);
        expect($status !== 0, 'Invalid query must fail');
        expectText($error, $message);
    }
}

try {
    checkRetrieval(dirname(__DIR__, 2));
    echo "PASS targeted reverse-engineering retrieval\n";
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
