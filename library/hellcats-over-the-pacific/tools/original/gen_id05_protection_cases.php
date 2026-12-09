<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id05_protection_layout.php';

function protectionDefinitions(): iterable
{
    $data = PROTECTION_DATA;
    $output = PROTECTION_OUTPUT;
    $a5 = SEGMENT_A5;
    $text = static fn (string $value): array => segmentByteWrites($data, $value."\0");

    foreach ([12345, 0, 0xffffffff, 0x80000000] as $seed) {
        yield [sprintf('rand from seed 0x%x', $seed), 'ansi_rand', 0x728, [], [], [[$a5 - 0x6c, 4, $seed]], 4];
    }
    yield ['srand', 'ansi_srand', 0x746, [4], [0xdeadbeef], [], 0];
    foreach ([0, 1, 26, 308915775, 0x7fffffff, -1, -308915776, 123456789] as $value) {
        yield ["encode $value", 'encode_base26_6chars', 0x754, [4, 4], [$data, $value], [], 4];
    }
    foreach (['AAAAAA', 'ZZZZZZ', 'HELLOS', 'abcdef', "A\x80Z[@A"] as $value) {
        yield ['decode '.segmentByteLabel($value), 'decode_base26_6chars', 0x7a8, [4, 4], [$data, $output], $text($value), 0];
    }
    foreach ([0x100, 3, 0x10000] as $size) {
        yield [sprintf('poison overlay size 0x%x', $size), 'poison_overlay_bytes', 0x7f6, [4, 4], [PROTECTION_OVERLAY, $size], [], 0];
    }
    yield ['poison with a null base', 'poison_overlay_bytes', 0x7f6, [4, 4], [0, 0x100], [], 0];
    $poisoned = [];
    foreach (range(0, 11) as $index) {
        $poisoned[] = [$a5 - 0xb4 + 6 * $index, 4, PROTECTION_OVERLAY + 5 * $index];
    }
    foreach (range(0, 11) as $index) {
        $poisoned[] = [$a5 - 0xb4 + 6 * $index + 4, 1, 0x40 + $index];
    }
    yield ['restore: pending word', 'restore_poisoned_overlay_bytes', 0x85e, [], [], [...$poisoned, [$a5 - 0xbc, 2, 1]], 0];
    yield ['restore: matches recorded', 'restore_poisoned_overlay_bytes', 0x85e, [], [], [...$poisoned, [$a5 - 0xc0, 4, 0x10000]], 0];
    yield ['restore: nothing pending', 'restore_poisoned_overlay_bytes', 0x85e, [], [], $poisoned, 0];
    yield ['init table', 'init_protection_table', 0x8b8, [4, 2, 4], [PROTECTION_TABLE, 7, 99], [], 0];
    foreach ([1, 777, 0xabcdef] as $seed) {
        yield ["pick challenge seed $seed", 'pick_random_protection_challenge', 0x8d6, [4, 4, 4],
            [$output, $output + 2, $output + 4], [[$a5 - 0x6c, 4, $seed]], 0];
    }
    foreach ([[45, 2, 5], [44, 2, 5], [-15, -1, 5], [0, 0, 0]] as [$index, $high, $low]) {
        yield ["record index $index", 'record_code_index_equals', 0x934, [4, 4], [$index, $output], [[$output + 4, 1, $high], [$output + 5, 1, $low]], 2];
    }
    foreach (PROTECTION_RESPONSES as $index => $response) {
        yield ['validate '.segmentByteLabel($response), 'validate_protection_response', 0x964, [2, 2, 2, 4],
            [100 + $index, 200 + $index, 300 + $index, $data], [...$text($response), [PROTECTION_LOGS, 4, strlen($response)]], 2];
    }
    foreach ([
        ['wrong words', 201, 'ALPHA', 5], ['wrong length', 200, 'ALPHA', 6], ['wrong text', 200, 'ALPHB', 5],
    ] as [$name, $second, $response, $length]) {
        yield ["validate $name", 'validate_protection_response', 0x964, [2, 2, 2, 4], [100, $second, 300, $data],
            [...$text($response), [PROTECTION_LOGS, 4, $length]], 2];
    }
    foreach ([5, 0x7fff0000] as $seed) {
        yield [sprintf('random 28 bits seed 0x%x', $seed), 'random_28bit_value', 0xa62, [], [], [[$a5 - 0x6c, 4, $seed]], 4];
    }
    foreach ([[0x123, 0x400, 0x780, 0x7c, 0x3000], [-1, -0x80, 0x7fff, -4, -0x200], [0, 0, 0, 0, 0x7fff], [0x7ff, 0x7f, 0x81, 3, 0x41ff]] as $fields) {
        yield ['pack '.implode(',', $fields), 'pack_fields_to_code_buf68', 0xa90, [2, 2, 2, 2, 2], $fields, [], 4];
    }
    foreach (['BCDEFG', 'ZZZZZZ', 'AAAAAB'] as $value) {
        yield ['unpack '.segmentByteLabel($value), 'unpack_fields_from_code', 0xb10, [4, 4, 4, 4, 4, 4],
            [$data, $output, $output + 2, $output + 4, $output + 6, $output + 8], $text($value), 0];
        yield ['decode a '.segmentByteLabel($value), 'decode_code_to_long_a', 0xba8, [4], [$data], $text($value), 4];
        yield ['decode b '.segmentByteLabel($value), 'decode_code_to_long_b', 0xbde, [4], [$data], $text($value), 4];
    }
    foreach ([0x12345678, 0xffffffff, 7] as $value) {
        yield [sprintf('encode28 0x%x', $value), 'encode_code28_to_buf54', 0xb84, [4], [$value], [], 4];
        yield [sprintf('encode long 0x%x', $value), 'encode_long_to_buf40', 0xbc2, [4], [$value], [], 4];
    }
}

function protectionCases(): iterable
{
    foreach (protectionDefinitions() as [$name, $method, $routine, $widths, $args, $writes, $resultSize]) {
        $fields = match ($resultSize) {
            0 => [],
            2 => ['d0' => 0xffff, 'd0_mask' => 0xffff],
            4 => ['d0' => 0xffffffff],
        };
        yield id05Case($name, $method, $routine, $widths, $args, $writes, $fields);
    }
}

try {
    $logs = [['jt', 0x522, PROTECTION_LOGS + 4, [4], false, 0, []]];
    recordSegmentFixture($argv, 'ID05', 'id05_protection', protectionBase(), $logs, protectionCases());
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
