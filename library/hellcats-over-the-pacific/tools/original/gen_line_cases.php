<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const SCREEN = 0x28000;
const BACKUP = 0x2c000;

function lineCases(int $depth): iterable
{
    $points = [
        [10, 10, 40, 20], [40, 20, 10, 10], [11, 30, 45, 5], [45, 5, 11, 30],
        [20, 2, 28, 35], [28, 35, 20, 2], [33, 3, 21, 36], [21, 36, 33, 3],
        [5, 15, 50, 15], [6, 15, 51, 15], [25, 4, 25, 30], [26, 30, 26, 4],
        [8, 8, 30, 30], [31, 8, 9, 30], [17, 17, 17, 17], [3, 3, 4, 4], [2, 9, 3, 30],
    ];
    [$draw, $restore] = $depth === 4 ? [0xd590, 0xdb40] : [0xd39c, 0xd8fa];
    if ($depth === 4) {
        array_push($points, [7, 2, 8, 33], [9, 33, 10, 2], [13, 5, 60, 9], [61, 9, 14, 26]);
    }
    foreach ($points as [$x0, $y0, $x1, $y1]) {
        foreach ([0x50, 0x51] as $rowBytes) {
            $line = "($x0,$y0)-($x1,$y1)";
            $row = sprintf('0x%x', $rowBytes);
            yield [
                'name' => "draw $line row $row",
                'routine' => $draw,
                'method' => "draw_line_depth$depth",
                'args' => [$x0, $y0, $x1, $y1, 0x3c, SCREEN, $rowBytes],
            ];
            yield [
                'name' => "restore $line rows $row / 0x47",
                'routine' => $restore,
                'method' => "restore_line_depth$depth",
                'args' => [$x0, $y0, $x1, $y1, SCREEN, $rowBytes, BACKUP, 0x47],
            ];
        }
    }
    yield [
        'name' => 'draw: colour high bits ignored',
        'routine' => $draw,
        'method' => "draw_line_depth$depth",
        'args' => [4, 4, 30, 12, 0x12345681, SCREEN, 0x50],
    ];
}

function lineBuffers(): array
{
    $screen = $backup = '';
    for ($word = 0; $word < 0x800; ++$word) {
        $screen .= pack('N', (0x10203040 + 0x01010101 * $word) & 0xffffffff);
        $backup .= pack('N', (0x9a000000 + 0x00350771 * $word) & 0xffffffff);
    }

    return [SCREEN => $screen, BACKUP => $backup];
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_line_cases.php 4|8 [OUTPUT.json]\n";
        exit(0);
    }
    if ($argc > 3 || !in_array($argv[1] ?? '', ['4', '8'], true)) {
        throw new \InvalidArgumentException('Specify the pixel depth (4 or 8).');
    }
    $root = dirname(__DIR__, 2);
    $depth = (int) $argv[1];
    $fixture = overlayFixtures(lineCases($depth), lineBuffers());
    $output = $argv[2] ?? "$root/godot/tests/original/port/fixtures/line{$depth}_cases.json";
    writeOverlayFixture($fixture, $output);
    printf("%d cases; %d with no change\n", count($fixture['cases']), count(array_filter(
        $fixture['cases'], static fn (array $case): bool => $case['changes'] === [],
    )));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
