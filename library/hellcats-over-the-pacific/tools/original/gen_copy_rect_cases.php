<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const SOURCE = 0x28000;
const DESTINATION = 0x2a000;
const COPY_BYTE_RECT = 0xbf90;
const COPY_NIBBLE_RECT = 0xbc88;

function copyRectCase(int $routine, string $name, int ...$arguments): array
{
    return [
        'name' => $name,
        'routine' => $routine,
        'method' => $routine === COPY_BYTE_RECT ? 'copy_rect_depth8' : 'copy_rect_depth4',
        'args' => $arguments,
    ];
}

function copyRectCases(): iterable
{
    foreach (range(0, 3) as $destination) {
        foreach (range(0, 3) as $source) {
            yield copyRectCase(COPY_BYTE_RECT, "depth 8: dst +$destination, src +$source, 23 columns x 5",
                DESTINATION + 0x400 + $destination, SOURCE + 0x400 + $source, 23, 5, 0x40, 0x60);
        }
    }
    yield copyRectCase(COPY_BYTE_RECT, 'depth 8: count ends in the leading columns', DESTINATION + 0x401, SOURCE + 0x400, 2, 4, 0x40, 0x40);
    yield copyRectCase(COPY_BYTE_RECT, 'depth 8: zero count, unaligned', DESTINATION + 0x403, SOURCE, 0, 3, 0x40, 0x40);
    yield copyRectCase(COPY_BYTE_RECT, 'depth 8: three columns aligned (no long)', DESTINATION + 0x400, SOURCE + 2, 3, 3, 0x40, 0x40);
    yield copyRectCase(COPY_BYTE_RECT, 'depth 8: exactly 8 aligned', DESTINATION + 0x400, SOURCE + 0x400, 8, 2, 0x20, 0x20);
    yield copyRectCase(COPY_BYTE_RECT, 'depth 8: negative strides', DESTINATION + 0x1800, SOURCE + 0x1800, 17, 6, -0x50, -0x30);
    yield copyRectCase(COPY_BYTE_RECT, 'depth 8: one row', DESTINATION + 0x402, SOURCE + 0x401, 40, 1, 0x40, 0x40);

    foreach (range(0, 3) as $destination) {
        foreach (range(0, 3) as $source) {
            yield copyRectCase(COPY_NIBBLE_RECT, "depth 4: dst px +$destination, src px +$source, 27 pixels x 5",
                2 * (DESTINATION + 0x400) + $destination, 2 * (SOURCE + 0x400) + $source + 8, 27, 5, 0x80, 0xc0);
        }
    }
    yield copyRectCase(COPY_NIBBLE_RECT, 'depth 4: count ends in the leading pixels', 2 * DESTINATION + 0x801, 2 * SOURCE + 0x800, 2, 4, 0x80, 0x80);
    yield copyRectCase(COPY_NIBBLE_RECT, 'depth 4: zero count', 2 * DESTINATION + 0x803, 2 * SOURCE, 0, 3, 0x80, 0x80);
    yield copyRectCase(COPY_NIBBLE_RECT, 'depth 4: three pixels (no word)', 2 * DESTINATION + 0x800, 2 * SOURCE + 0x805, 3, 3, 0x80, 0x80);
    yield copyRectCase(COPY_NIBBLE_RECT, 'depth 4: negative strides, odd row bytes', 2 * (DESTINATION + 0x1800) + 1,
        2 * (SOURCE + 0x1800) + 2, 19, 6, -0xa1, -0x61);
    yield copyRectCase(COPY_NIBBLE_RECT, 'depth 4: one row, 41 pixels', 2 * DESTINATION + 0x802, 2 * SOURCE + 0x803, 41, 1, 0x80, 0x80);
}

function copyRectBuffers(): array
{
    $source = $destination = '';
    for ($word = 0; $word < 0x800; ++$word) {
        $source .= pack('N', (0x01234567 * ($word + 3) ^ ($word << 20)) & 0xffffffff);
        $destination .= pack('N', (0xa5a50000 + $word * 0x1111) & 0xffffffff);
    }

    return [SOURCE => $source, DESTINATION => $destination];
}

try {
    if (in_array($argv[1] ?? '', ['--help', '-h'], true)) {
        echo "Usage: php tools/original/gen_copy_rect_cases.php [OUTPUT.json]\n";
        exit(0);
    }
    if ($argc > 2) {
        throw new \InvalidArgumentException('Specify at most one output file.');
    }
    $root = dirname(__DIR__, 2);
    $fixture = overlayFixtures(copyRectCases(), copyRectBuffers());
    writeOverlayFixture($fixture, $argv[1] ?? "$root/godot/tests/original/port/fixtures/copy_rect_cases.json");
    foreach ($fixture['cases'] as $case) {
        printf("%s: %d bytes changed\n", $case['name'], count($case['changes']));
    }
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
