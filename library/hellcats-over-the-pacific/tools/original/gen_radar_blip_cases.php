<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const DRAW_RECTANGLE = 0x3f400;
const WORLD = 0x23000;
const FRAME = 0x28000;
const PANEL = 0x2c000;

function radarBlipCases(): iterable
{
    $writes = [
        ...clearedFixtureBuffers([WORLD => 0x300]),
        [0x1b5a0, 4, WORLD], [WORLD + 6, 4, FRAME], [WORLD + 0x10, 2, 64], [WORLD + 0xdc, 4, PANEL + 0x100],
        [0x1bd7c, 4, 0x100], [WORLD + 0xe0, 2, 48], [WORLD + 0x1e6, 2, 0x12a7], [WORLD + 0x276, 4, DRAW_RECTANGLE],
        [0x3f4fc, 4, 0], [0x3f500, 4, 0],
    ];
    $cases = [
        ['erase 8-bit blip', 0x17760, 'erase_radar_blip_depth8', 20, 10],
        ['draw 8-bit blip', 0x177f0, 'draw_radar_blip_depth8', 20, 10],
        ['erase 4-bit blip, even pixel', 0x17848, 'erase_radar_blip_depth4', 20, 10],
        ['erase 4-bit blip, odd pixel', 0x17848, 'erase_radar_blip_depth4', 21, 10],
        ['draw 4-bit blip, even pixel', 0x17928, 'draw_radar_blip_depth4', 30, 20],
        ['draw 4-bit blip, odd pixel', 0x17928, 'draw_radar_blip_depth4', 31, 20],
        ['draw 4-bit blip, negative odd x', 0x17928, 'draw_radar_blip_depth4', -3, 20],
        ['erase 1-bit blip (host rectangle)', 0x17a14, 'erase_radar_blip_bw', 7, 9],
        ['draw 1-bit blip (host rectangle)', 0x17a40, 'draw_radar_blip_bw', -2, 300],
    ];
    foreach ($cases as [$name, $routine, $method, $x, $y]) {
        yield ['name' => $name, 'routine' => $routine, 'method' => $method,
            'args' => [$x & 0xffffffff, $y & 0xffffffff], 'writes' => $writes];
    }
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_radar_blip_cases.php [OUTPUT.json]\n";
        exit(0);
    }
    if ($argc > 2) {
        throw new \InvalidArgumentException('Specify at most one output file.');
    }
    $fixture = overlayFixtures(radarBlipCases(), callLogs: [[DRAW_RECTANGLE, 0x3f500, 4]]);
    $output = $argv[1] ?? dirname(__DIR__, 2).'/godot/tests/original/port/fixtures/radar_blip_cases.json';
    writeOverlayFixture($fixture, $output);
    foreach ($fixture['cases'] as $case) {
        printf("%s: %d bytes changed\n", $case['name'], count($case['changes']));
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
