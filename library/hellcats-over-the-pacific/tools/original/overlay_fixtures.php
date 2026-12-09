<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/unicorn68k.php';

const MEMORY_SIZE = 0x40000;
const STACK_TOP = 0x3f000;
const STACK_GUARD = [STACK_TOP - 0x800, STACK_TOP + 0x40];
const OVERLAY_RNG_INIT = 0x114ea;
const OVERLAY_FILE_HEADER_SIZE = 0x20;

const MISSION_POOL_LOG_ADDRESS = 0x3f300;
const MISSION_POOL_NAMED_LOGS = ['spawn_mission_pool_object' => [0x50f6, MISSION_POOL_LOG_ADDRESS, 8]];

function initializedOverlay(): Unicorn68k
{
    static $image = null;
    if ($image === null) {
        $binary = dirname(__DIR__, 2).'/sources/mac-os-9/Pacific Conflict';
        $bytes = file_get_contents($binary, offset: OVERLAY_FILE_HEADER_SIZE);
        if ($bytes === false || $bytes === '') {
            throw new \RuntimeException("Could not read the overlay image $binary.");
        }
        $image = $bytes;
    }
    $emulator = new Unicorn68k($image, MEMORY_SIZE);
    $emulator->call(OVERLAY_RNG_INIT, [1], STACK_TOP);

    return $emulator;
}

/** Move longword clears ahead of nonzero writes while preserving their final byte values. */
function compactFixtureWrites(array $writes): array
{
    $ranges = [];
    $remaining = [];
    $written = [];
    foreach ($writes as [$address, $size, $value]) {
        $clearable = $size === 4 && $value === 0
            && !isset($written[$address]) && !isset($written[$address + 1])
            && !isset($written[$address + 2]) && !isset($written[$address + 3]);
        if ($clearable) {
            $last = array_key_last($ranges);
            if ($last !== null && $ranges[$last][1] === $address) {
                $ranges[$last][1] = $address + 4;
            } else {
                $ranges[] = [$address, $address + 4];
            }
            continue;
        }
        $remaining[] = [$address, $size, $value];
        for ($byte = 0; $byte < $size; ++$byte) {
            $written[$address + $byte] = true;
        }
    }

    return [$ranges, $remaining];
}

/** @param array<int, int> $buffers Start addresses and lengths in bytes. */
function clearedFixtureBuffers(array $buffers): array
{
    $writes = [];
    foreach ($buffers as $base => $bytes) {
        for ($offset = 0; $offset < $bytes; $offset += 4) {
            $writes[] = [$base + $offset, 4, 0];
        }
    }

    return $writes;
}

function fixtureCallLog(
    int $base,
    int $count,
    int $pointerIndex = -1,
    int $pointerWords = 0,
    int $secondPointerIndex = -1,
    int $secondPointerWords = 0,
    bool $readResult = true,
): \Closure {
    return static function (Unicorn68k $emulator, int $stack) use (
        $base, $count, $pointerIndex, $pointerWords, $secondPointerIndex, $secondPointerWords, $readResult
    ): int {
        $arguments = [];
        for ($index = 0; $index < $count; ++$index) {
            $arguments[] = $emulator->readLong($stack + $index * 4);
        }
        $words = $arguments;
        foreach ([[$pointerIndex, $pointerWords], [$secondPointerIndex, $secondPointerWords]] as [$argument, $length]) {
            for ($index = 0; $index < $length; ++$index) {
                $words[] = $emulator->readLong(($arguments[$argument] + $index * 4) & 0xffffffff);
            }
        }
        $calls = $emulator->readLong($base);
        $emulator->write($base + 4 + $calls * count($words) * 4, pack('N*', ...$words));
        $emulator->write($base, pack('N', $calls + 1));

        return $readResult ? $emulator->readLong($base - 4) : 0;
    };
}

function fixtureMemoryChanges(string $before, string $after, array $stackGuard): array
{
    $changes = [];
    $size = strlen($before);
    for ($address = 0; $address < $size; ++$address) {
        if ($address === $stackGuard[0]) {
            $address = $stackGuard[1];
        }
        if ($before[$address] !== $after[$address]) {
            $changes[] = [$address, ord($after[$address])];
        }
    }

    return $changes;
}

/** Capture changed aligned longs outside the setup routine's stack. */
function fixtureLongWrites(string $before, string $after, array $stackGuard): array
{
    $writes = [];
    $size = strlen($before);
    for ($address = 0; $address < $size; $address += 4) {
        if ($address >= $stackGuard[0] && $address < $stackGuard[1]) {
            continue;
        }
        $old = substr($before, $address, 4);
        $new = substr($after, $address, 4);
        if ($old !== $new) {
            $writes[] = [$address, 4, unpack('N', $new)[1]];
        }
    }

    return $writes;
}

/** @param list<array{int, int, int}> $writes Address, width in bytes, value. */
function applyFixtureWrites(Unicorn68k $emulator, array $writes): void
{
    foreach ($writes as [$address, $size, $value]) {
        $format = match ($size) { 1 => 'C', 2 => 'n', 4 => 'N' };
        $emulator->write($address, pack($format, $value));
    }
}

/**
 * @param iterable<array{name: string, routine: int, method?: string, args: list<int>, writes?: list<array{int, int, int}>, recordD0?: bool}> $definitions
 * @param array<int, string> $buffers Big-endian longwords keyed by their load address.
 * @param array<string, array{int, int, int}> $namedLogs Named fixture stubs as [routine, log base, argument count].
 */
function overlayFixtures(iterable $definitions, array $buffers = [], array $callLogs = [], array $namedLogs = [], array $stackGuard = STACK_GUARD): array
{
    $writes = [];
    foreach ($buffers as $base => $bytes) {
        foreach (array_values(unpack('N*', $bytes)) as $index => $value) {
            $writes[] = [$base + 4 * $index, 4, $value];
        }
    }

    $stubs = [];
    foreach ($callLogs as $entry) {
        $stubs[$entry[0]] = fixtureCallLog(...array_slice($entry, 1));
    }
    $names = [];
    foreach ($namedLogs as $method => [$routine, $base, $arguments]) {
        $stubs[$routine] = fixtureCallLog($base, $arguments, readResult: false);
        $names[$method] = $base;
    }

    $cases = [];
    foreach ($definitions as $case) {
        $emulator = initializedOverlay();
        foreach ($buffers as $base => $bytes) {
            $emulator->write($base, $bytes);
        }
        $caseWrites = $case['writes'] ?? [];
        $recordD0 = $case['recordD0'] ?? false;
        unset($case['writes'], $case['recordD0']);
        applyFixtureWrites($emulator, $caseWrites);
        $before = $emulator->snapshot();
        $d0 = $emulator->call($case['routine'], $case['args'], STACK_TOP, $stubs);
        $after = $emulator->snapshot();
        $changes = fixtureMemoryChanges($before, $after, $stackGuard);
        // The replay applies zero ranges before common writes. Keep overrides in case order.
        [$zero, $remaining] = $writes === [] ? compactFixtureWrites($caseWrites) : [[], $caseWrites];
        $case += ['zero' => $zero, 'writes' => $remaining, 'changes' => $changes];
        if ($recordD0) {
            $case['d0'] = $d0;
        }
        $cases[] = $case;
    }

    $fixture = [
        'memory_size' => MEMORY_SIZE,
        'stack_top' => STACK_TOP,
        'stack_guard' => $stackGuard,
        'stubs' => (object) $names,
    ];
    if ($callLogs !== []) {
        $fixture['call_logs'] = $callLogs;
    }
    $fixture['cases'] = $cases;
    if ($writes !== []) {
        $fixture['common_writes'] = $writes;
    }

    return $fixture;
}

function writeOverlayFixture(array $fixture, string $output): void
{
    $json = json_encode($fixture, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    if (file_put_contents($output, $json) !== strlen($json)) {
        throw new \RuntimeException("Could not write $output.");
    }
}

function overlayFixtureOutput(array $arguments, string $fixtureName): ?string
{
    if (in_array($arguments[1] ?? '', ['--help', '-h'], true)) {
        printf("Usage: php tools/original/%s [OUTPUT.json]\n", basename($arguments[0]));

        return null;
    }
    if (count($arguments) > 2) {
        throw new \InvalidArgumentException('Specify at most one output file.');
    }

    return $arguments[1] ?? dirname(__DIR__, 2).'/godot/tests/original/port/fixtures/'.$fixtureName.'_cases.json';
}

function printFixtureCases(array $cases, bool $includeD0 = false): void
{
    foreach ($cases as $case) {
        printf('%s: %d bytes changed', $case['name'], count($case['changes']));
        if ($includeD0 && isset($case['d0'])) {
            printf(', d0 0x%x', $case['d0']);
        }
        echo "\n";
    }
}
