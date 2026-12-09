<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id05_protection_layout.php';

const DIALOG_RESOURCE_HANDLE = 0x13200;
const DIALOG_RESOURCE = 0x13240;
const DIALOG_DEVICE = 0x13280;
const DIALOG_DEVICE_RECORD = 0x132c0;
const DIALOG_PIXMAP_HANDLE = 0x13300;
const DIALOG_PIXMAP = 0x13340;
const DIALOG_WINDOW = 0x13400;
const DIALOG_ITEM_HANDLE = 0x13480;
const DIALOG_EVENT = 0x13500;
const DIALOG_HIT = 0x13520;
const DIALOG_OUTPUT = 0x13540;

function dialogEnvironment(int $machine, int $colour): array
{
    return [0 => ['out', [(1 << 16) | $machine, 3, $colour << 16, 0]]];
}

/** GetIText writes a different C string on each call, into a 12-byte block. */
function dialogTexts(string ...$strings): array
{
    $words = array_map(static fn (string $text): array => array_values(unpack('N3', str_pad($text, 12, "\0"))), $strings);

    return [0 => ['outseq', $words]];
}

function dialogHits(int ...$items): array
{
    return [0 => ['outseq', $items, 2]];
}

function dialogLogs(): array
{
    $stubs = [
        ['trap', 0xa9a0, [2, 4], true, 4], ['jt', 0x20a, [], true, 2],
        ['jt', 0x1f2, [4, 2], true, 2, dialogEnvironment(5, 1)],
        ['trap', 0xaa32, [], true, 4], ['jt', 0x28a, [4], true, 0], ['jt', 0x282, [4], true, 0],
        ['trap', 0xa9a3, [4], true, 0], ['trap', 0xa9aa, [4], true, 0], ['trap', 0xa9b0, [4], true, 0],
        ['trap', 0xa873, [4], true, 0], ['trap', 0xa874, [4], true, 0, [0 => ['out', 0x13600]]],
        ['trap', 0xa850, [], true, 0],
        ['trap', 0xa98d, [4, 4, 4, 2, 4], true, 0,
            [0 => ['out', [(30 << 16) | 40, (50 << 16) | 240]], 1 => ['out', DIALOG_ITEM_HANDLE, 4], 2 => ['out', 4, 2]]],
        ['trap', 0xa990, [4, 4], true, 0, dialogTexts('HELLO')], ['trap', 0xa89b, [2, 2], true, 0],
        ['trap', 0xa8a9, [2, 2, 4], true, 0, [2 => 2]], ['trap', 0xa8b0, [2, 2, 4], true, 0, [2 => 2]],
        ['trap', 0xa95d, [2, 4], true, 0], ['trap', 0xa97c, [4, 4, 2], true, 4], ['trap', 0xa9f4, [], true, 0],
        ['trap', 0xa915, [4], true, 0], ['trap', 0xa98b, [4, 4, 4, 4], true, 0], ['trap', 0xa981, [4], true, 0],
        ['trap', 0xa991, [4, 4], true, 0, dialogHits(1)],
        ['trap', 0xa985, [4, 2], true, 2], ['trap', 0xa983, [4], true, 0],
        ['jt', 0x2fa, [4], false, 0], ['jt', 0x302, [4], false, 0],
        ['jt', 0x4e2, [2], false, 0, [], [0x41, 0x42, 0x43, 0x44, 0x45, 0x46]],
        ['jt', 0x2f2, [4, 4], true, 0], ['jt', 0x522, [4], false, 0], ['local', 0x3ba, [4, 4, 4, 4], false, 0],
    ];
    $logs = [];
    foreach ($stubs as $index => $stub) {
        [$kind, $key, $sizes, $pascal, $result] = $stub;
        $logs[] = [$kind, $key, PROTECTION_LOGS + 0x200 * $index + 4, $sizes, $pascal, $result, $stub[5] ?? [], ...array_slice($stub, 6)];
    }

    return $logs;
}

function dialogBase(array $logs, array $results, string $response): array
{
    $a5 = SEGMENT_A5;
    $writes = [
        ...protectionBase(false),
        ...clearedFixtureBuffers([0x13000 => 0x700, PROTECTION_LOGS => 0x200 * count($logs), $a5 - 0x1700 => 0x1600]),
        [$results[0xa9a0], 4, DIALOG_RESOURCE_HANDLE], [DIALOG_RESOURCE_HANDLE, 4, DIALOG_RESOURCE],
        [DIALOG_RESOURCE, 4, (100 << 16) | 50], [DIALOG_RESOURCE + 4, 4, (300 << 16) | 450],
        [$results[0x20a], 4, 20], [$a5 - 0x167a, 2, 640], [$a5 - 0x167c, 2, 480], [$a5 - 0x167e, 2, 0], [$a5 - 0x1680, 2, 0],
        [$results[0xaa32], 4, DIALOG_DEVICE], [DIALOG_DEVICE, 4, DIALOG_DEVICE_RECORD], [DIALOG_DEVICE_RECORD + 0x16, 4, DIALOG_PIXMAP_HANDLE],
        [DIALOG_PIXMAP_HANDLE, 4, DIALOG_PIXMAP], [DIALOG_PIXMAP + 0xa, 2, 0x280], [DIALOG_PIXMAP + 0xc, 2, 0x1e0], [DIALOG_PIXMAP + 0x20, 2, 8],
        [$results[0xa97c], 4, DIALOG_WINDOW], [$results[0x302], 4, 0x13680], [$results[0x522], 4, strlen($response)],
    ];
    for ($letter = 0x61; $letter <= 0x7a; ++$letter) {
        $writes[] = [$a5 - 0x1608 + $letter, 1, 0x80];
    }

    return $writes;
}

function dialogDefinitions(array $results, string $response): iterable
{
    $missingResource = [$results[0xa9a0], 4, 0];
    $centre = 'center_template_rect_on_screen';
    yield ['centre the template', $centre, 0x6, [4, 2], [0x444c4f47, 0x3e8]];
    yield ['centre: wide template', $centre, 0x6, [4, 2], [0x414c5254, 7],
        [[DIALOG_RESOURCE, 4, 10 << 16], [DIALOG_RESOURCE + 4, 4, (470 << 16) | 700]]];
    yield ['centre: no template', $centre, 0x6, [4, 2], [0x444c4f47, 1], [$missingResource]];

    $output = DIALOG_OUTPUT;
    $fingerprintArgs = [$output, $output + 2, $output + 4, $output + 6, $output + 8];
    $fingerprint = 'get_machine_screen_fingerprint';
    yield ['fingerprint: colour', $fingerprint, 0xc8, [4, 4, 4, 4, 4], $fingerprintArgs];
    yield ['fingerprint: black and white', $fingerprint, 0xc8, [4, 4, 4, 4, 4], $fingerprintArgs, [], [0x1f2 => dialogEnvironment(2, 0)]];

    $pair = [$output, $output + 4];
    foreach (['DATA' => [0x160, 0x1bc], 'TEXT' => [0x214, 0x270]] as $kind => [$read, $write]) {
        yield ["read $kind pair", "read_{$kind}128_pair", $read, [4, 4], $pair];
        yield ["read $kind pair: missing", "read_{$kind}128_pair", $read, [4, 4], $pair, [$missingResource, [$output, 4, 0x1234]]];
        yield ["write $kind pair", "write_{$kind}128_pair", $write, [4, 4], [0xcafebabe, 42]];
        yield ["write $kind pair: missing", "write_{$kind}128_pair", $write, [4, 4], [1, 2], [$missingResource]];
    }
    $armed = SEGMENT_A5 - 0x2ca;
    $event = DIALOG_EVENT;
    foreach ([
        ['first call, text', [[$event, 2, 1]], []],
        ['first call, empty', [[$event, 2, 1]], [0xa990 => dialogTexts('')]],
        ['Return', [[$event, 2, 3], [$event + 5, 1, 13], [$armed, 2, 4]], []],
        ['Enter (auto-key)', [[$event, 2, 5], [$event + 5, 1, 3], [$armed, 2, 1]], []],
        ['Escape', [[$event, 2, 3], [$event + 5, 1, 0x1b], [$armed, 2, 1]], []],
        ['other key', [[$event, 2, 3], [$event + 5, 1, 0x41], [$armed, 2, 1]], []],
        ['mouse, armed', [[$event, 2, 1], [$armed, 2, 9]], []],
    ] as [$name, $writes, $overrides]) {
        yield ["code filter: $name", 'code_dialog_filter', 0x2c8, [4, 4, 4], [DIALOG_WINDOW, $event, DIALOG_HIT], $writes,
            $overrides, [DIALOG_HIT, $event, DIALOG_WINDOW]];
    }
    $itemText = 'get_dialog_item_text_upper';
    yield ['item text upper-cased', $itemText, 0x4e4, [4, 2], [DIALOG_WINDOW, 3], [], [0xa990 => dialogTexts('mixedCase9z')]];
    yield ['item text already upper', $itemText, 0x4e4, [4, 2], [DIALOG_WINDOW, 4]];

    $run = 'run_protection_dialog';
    $pending = [$output, 4, 7];
    yield ['protection: already matching', $run, 0x560, [4, 4], $pair, [[$output, 4, 0]]];
    yield ['protection: right first time, stored', $run, 0x560, [4, 4], $pair, [$pending, [$output + 4, 4, 9]],
        [0xa990 => dialogTexts('AAAAAA', $response)]];
    yield ['protection: wrong then right', $run, 0x560, [4, 4], $pair, [$pending],
        [0xa990 => dialogTexts('BAAAAA', 'NOPE', 'NOPE', 'BAAAAA', $response), 0xa991 => dialogHits(3, 1)]];
    yield ['protection: quit pressed, then right', $run, 0x560, [4, 4], $pair, [$pending],
        [0xa990 => dialogTexts('ZZZZZZ', $response), 0xa991 => dialogHits(2, 1)]];
    yield ['protection: no dialog', $run, 0x560, [4, 4], $pair, [$pending, [$results[0xa97c], 4, 0]],
        [0xa990 => dialogTexts('AAAAAA', $response)]];
}

function dialogCases(array $logs, array $results, string $response): iterable
{
    foreach (dialogDefinitions($results, $response) as $definition) {
        [$name, $method, $routine, $widths, $args] = $definition;
        $fields = ['a7' => true];
        $overrides = $definition[6] ?? [];
        if ($overrides !== []) {
            $fields['call_logs'] = array_map(static function (array $log) use ($overrides): array {
                $log[6] = $overrides[$log[1]] ?? $log[6];

                return $log;
            }, $logs);
        }
        if (in_array($method, ['code_dialog_filter', 'get_dialog_item_text_upper'], true)) {
            $fields['d0'] = 0xffffffff;
        }
        yield id05Case($name, $method, $routine, $widths, $args, $definition[5] ?? [], $fields, $definition[7] ?? null);
    }
}

try {
    $logs = dialogLogs();
    $results = array_map(static fn (int $address): int => $address - 4, array_column($logs, 2, 1));
    $seed = (12345 * 0x41c64e6d + 0x3039) & 0xffffffff;
    $response = PROTECTION_RESPONSES[(($seed >> 16) & 0x7fff) % count(PROTECTION_RESPONSES)];
    recordSegmentFixture($argv, 'ID05', 'id05_dialog', dialogBase($logs, $results, $response), $logs, dialogCases($logs, $results, $response));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
