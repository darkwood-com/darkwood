<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const SEGMENT_MEMORY_SIZE = 0x40000;
const SEGMENT_CODE = 0x30000;
const SEGMENT_A5 = 0x20000;
const SEGMENT_STACK_TOP = 0x2f000;
const SEGMENT_STACK_GUARD = [0x2e000, 0x2f040];
const SEGMENT_CODE_DIR = '/sources/resedit-1-0-3/CODE/';

function segmentBinary(string $segment): string
{
    $path = dirname(__DIR__, 2).SEGMENT_CODE_DIR.$segment.'.bin';
    $bytes = file_get_contents($path);
    if ($bytes === false || $bytes === '') {
        throw new \RuntimeException("Could not read $path.");
    }

    return $bytes;
}

function segmentValue(Unicorn68k $emulator, int $address, int $size, int $value): void
{
    $format = match ($size) { 1 => 'C', 2 => 'n', 4 => 'N' };
    $emulator->write($address & 0xffffffff, pack($format, $value));
}

function segmentReturnedValue(Unicorn68k $emulator, int $base, int $call, array $sequence): int
{
    return $sequence === [] ? $emulator->readLong($base - 4) : $sequence[min($call, count($sequence) - 1)];
}

function segmentOutputValue(Unicorn68k $emulator, int $address, array $spec, int $call): void
{
    $value = $spec[0] === 'outseq' ? $spec[1][min($call, count($spec[1]) - 1)] : $spec[1];
    if (is_array($value)) {
        foreach ($value as $index => $word) {
            segmentValue($emulator, $address + $index * 4, 4, $word);
        }

        return;
    }
    segmentValue($emulator, $address, $spec[2] ?? 4, $value);
}

function segmentAppendLog(Unicorn68k $emulator, int $base, int $call, array $words): void
{
    if ($words !== []) {
        $emulator->write($base + 4 + $call * count($words) * 4, pack('N*', ...$words));
    }
    segmentValue($emulator, $base, 4, $call + 1);
}

function segmentStackStub(Unicorn68k $emulator, int $stack, array $entry): int
{
    [, , $base, $widths, $pascal, $resultSize, $pointers] = $entry;
    $pointers = (array) $pointers;
    $words = [];
    $offset = 0;
    $call = $emulator->readLong($base);
    foreach ($widths as $index => $width) {
        $value = $emulator->readValue($stack + $offset, $width);
        $pointer = $pointers[$index] ?? null;
        if (is_array($pointer)) {
            segmentOutputValue($emulator, $value, $pointer, $call);
        } elseif ($pointer === 'pstr') {
            $length = $emulator->readValue($value, 1);
            for ($byte = 0; $byte <= $length; ++$byte) {
                $words[] = $emulator->readValue($value + $byte, 1);
            }
        } elseif ($pointer !== null) {
            for ($word = 0; $word < $pointer; ++$word) {
                $words[] = $emulator->readLong($value + 4 * $word);
            }
        } else {
            $words[] = $value;
        }
        // A byte pushed on the 68020 stack occupies two bytes.
        $offset += max(2, $width);
    }
    if (($pointers[-1] ?? null) === 'digest') {
        $digest = $emulator->readLong($base + 4);
        foreach ($words as $word) {
            $digest = ($digest * 31 + $word) & 0xffffffff;
        }
        segmentValue($emulator, $base + 4, 4, $digest);
        segmentValue($emulator, $base, 4, $call + 1);
    } else {
        segmentAppendLog($emulator, $base, $call, $words);
    }
    $result = segmentReturnedValue($emulator, $base, $call, $entry[7] ?? []);
    if ($pascal) {
        $emulator->setRegister(Unicorn68k::A7, $stack + $offset);
        if ($resultSize > 0) {
            segmentValue($emulator, $stack + $offset, $resultSize, $result);
        }
    }

    return $result;
}

function segmentRegisterTrap(Unicorn68k $emulator, array $entry): void
{
    [$kind, , $base] = $entry;
    $call = $emulator->readLong($base);
    $d0 = $emulator->register(Unicorn68k::D0);
    if ($kind === 'trap_d0') {
        segmentAppendLog($emulator, $base, $call, [$d0 & 0xff]);
        $emulator->setRegister(Unicorn68k::D0, segmentReturnedValue($emulator, $base, $call, $entry[7] ?? []));

        return;
    }

    $description = (array) $entry[6];
    $block = $emulator->register(Unicorn68k::A0);
    $words = ($description['d0'] ?? false) ? [$d0 & 0xffff] : [];
    for ($index = 0; $index < ($description['block'] ?? 0); ++$index) {
        $words[] = $emulator->readLong($block + $index * 4);
    }
    segmentAppendLog($emulator, $base, $call, $words);
    foreach (($description['out'] ?? []) as [$offset, $width, $value]) {
        segmentValue($emulator, $block + $offset, $width, $value);
    }
    $emulator->setRegister(Unicorn68k::D0, segmentReturnedValue($emulator, $base, $call, $entry[7] ?? []));
    $emulator->testWordD0();
}

function segmentHandlers(array $logs, int $a5, int $code): array
{
    $stubs = $traps = [];
    foreach ($logs as $entry) {
        [$kind, $key] = $entry;
        switch ($kind) {
            case 'trap_d0':
            case 'trap_a0':
                $traps[$key] = static fn (Unicorn68k $emu) => segmentRegisterTrap($emu, $entry);
                break;
            case 'trap':
                $traps[$key] = static function (Unicorn68k $emu) use ($entry): void {
                    // A-line trap stubs write Pascal results, and preserve D0.
                    segmentStackStub($emu, $emu->register(Unicorn68k::A7), $entry);
                };
                break;
            case 'jt':
            case 'addr':
            case 'local':
                $target = match ($kind) { 'jt' => $a5 + $key, 'local' => $code + $key, default => $key };
                $stubs[$target] = static fn (Unicorn68k $emu, int $stack): int => segmentStackStub($emu, $stack, $entry);
                break;
            default:
                throw new \InvalidArgumentException("Unknown segment stub kind $kind.");
        }
    }

    return [$stubs, $traps];
}

function fixtureSegmentLogs(array $logs): array
{
    foreach ($logs as &$entry) {
        if ($entry[0] === 'local') {
            $entry[0] = 'addr';
        }
        $entry[6] = (object) $entry[6];
    }
    unset($entry);

    return $logs;
}

/** Execute a mixed-width stack frame with the segment at SEGMENT_CODE. */
function runSegmentCase(
    string $image,
    int $routine,
    array $stackFrame,
    array $writes,
    array $logs,
    array $additionalImages = [],
    int $memorySize = SEGMENT_MEMORY_SIZE,
    ?array $stopBefore = null,
    bool $clearFlags = false,
    int $instructionLimit = Unicorn68k::DEFAULT_INSTRUCTION_LIMIT,
): array {
    $emulator = new Unicorn68k('', $memorySize);
    $emulator->write(SEGMENT_CODE, $image);
    foreach ($additionalImages as $address => $bytes) {
        $emulator->write($address, $bytes);
    }
    applyFixtureWrites($emulator, $writes);
    if ($clearFlags) {
        $emulator->setRegister(Unicorn68k::SR, 0);
    }
    $emulator->setRegister(Unicorn68k::A5, SEGMENT_A5);
    [$stubs, $traps] = segmentHandlers($logs, SEGMENT_A5, SEGMENT_CODE);
    $stack = SEGMENT_STACK_TOP;
    foreach (array_reverse($stackFrame) as [$width, $value]) {
        $stack -= $width;
        segmentValue($emulator, $stack, $width, $value);
    }
    $before = $emulator->snapshot();
    $d0 = $emulator->call(SEGMENT_CODE + $routine, [], $stack, $stubs, $traps, $stopBefore, instructionLimit: $instructionLimit);

    return [fixtureMemoryChanges($before, $emulator->snapshot(), SEGMENT_STACK_GUARD), $d0, $stack - 4];
}

/** Preserve the fixture's byte-string labels, including escapes for nonprintable bytes. */
function segmentByteLabel(string $bytes): string
{
    $label = "b'";
    for ($index = 0; $index < strlen($bytes); ++$index) {
        $character = $bytes[$index];
        $byte = ord($character);
        $label .= match ($character) {
            "\t" => '\\t', "\r" => '\\r', "\n" => '\\n',
            default => $byte >= 0x20 && $byte <= 0x7e ? addcslashes($character, "\\'") : sprintf('\\x%02x', $byte),
        };
    }

    return $label."'";
}

function segmentByteWrites(int $address, string $bytes): array
{
    $writes = [];
    for ($index = 0; $index < strlen($bytes); ++$index) {
        $writes[] = [$address + $index, 1, ord($bytes[$index])];
    }

    return $writes;
}

/** The ordered fields describe which observations the replay consumes for each case. */
function recordSegmentFixture(
    array $argv,
    string $segment,
    string $fixtureName,
    array $base,
    ?array $logs,
    iterable $cases,
    int $memorySize = SEGMENT_MEMORY_SIZE,
    bool $includeId01 = false,
    bool $recordStackTop = true,
    array $portVars = [],
    int $id01Address = 0x3c000,
    ?array $stopBefore = null,
): void {
    $export = $argv === [$argv[0], '--inputs'];
    $output = $export ? null : overlayFixtureOutput($argv, $fixtureName);
    if (!$export && $output === null) {
        return;
    }
    $fixture = [
        'memory_size' => $memorySize, 'a5' => SEGMENT_A5,
        ...($export || $recordStackTop ? ['stack_top' => SEGMENT_STACK_TOP] : []),
        'stack_guard' => SEGMENT_STACK_GUARD,
        ...($portVars === [] ? [] : ['port_vars' => $portVars]),
        'common_writes' => $base,
        ...($logs === null ? [] : ['call_logs' => $export ? $logs : fixtureSegmentLogs($logs)]),
        'cases' => [],
    ];
    $image = $export ? '' : segmentBinary($segment);
    $support = !$export && $includeId01 ? [$id01Address => segmentBinary('ID01')] : [];
    foreach ($cases as [$name, $method, $routine, $frame, $args, $writes, $fields]) {
        $entry = ['name' => $name, 'method' => $method, 'args' => $args, 'writes' => $writes];
        if ($export) {
            $entry += ['routine' => $routine, 'frame' => $frame, 'fields' => (object) $fields];
        } else {
            [$changes, $d0, $a7] = runSegmentCase($image, $routine, $frame, [...$base, ...$writes], $fields['call_logs'] ?? $logs ?? [], $support, $memorySize, $stopBefore);
            $entry['changes'] = $changes;
            foreach ($fields as $field => $value) {
                $entry[$field] = match ($field) {
                    'a7' => $a7,
                    'd0' => $d0 & $value,
                    'd0_mask' => $value,
                    'call_logs' => fixtureSegmentLogs($value),
                };
            }
        }
        $fixture['cases'][] = $entry;
    }
    if ($export) {
        $fixture['includes_id01'] = $includeId01;
        if ($includeId01) {
            $fixture['id01_address'] = $id01Address;
        }
        $fixture['record_stack_top'] = $recordStackTop;
        echo json_encode($fixture, JSON_THROW_ON_ERROR)."\n";
    } else {
        writeOverlayFixture($fixture, $output);
        printf("%d cases\n", count($fixture['cases']));
    }
}
