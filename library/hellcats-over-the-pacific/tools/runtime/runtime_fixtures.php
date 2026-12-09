<?php

declare(strict_types=1);

namespace Hellcats\Runtime;

use Closure;
use Hellcats\Original\Unicorn68k;
use RuntimeException;

use function Hellcats\MacResources\readFile;
use function Hellcats\Original\applyFixtureWrites;
use function Hellcats\Original\segmentByteLabel;
use function Hellcats\Original\segmentByteWrites;
use function Hellcats\Original\segmentValue;

require_once dirname(__DIR__).'/original/segment_fixtures.php';
require_once dirname(__DIR__).'/mac_resources/hfs.php';

const STACK_TOP = 0x2f000;
const A5 = 0xc0000;
const MEMORY_SIZE = 0xd0000;
const RUNTIME_HELPERS = 0xb0000;
const DIALOG = 0x2c100;
const GET_DITEM = ['sizes' => [4, 4, 4, 2, 4], 'log' => [4, 3]];
const SET_DITEM = ['sizes' => [4, 4, 2, 2, 4], 'log' => [4, 3, 2, 1], 'deref' => [0 => 2]];
const SET_CTL_VALUE = ['sizes' => [2, 4], 'log' => [1, 0]];

function g(int $offset): int
{
    return A5 + $offset;
}

function strncmpCases(): iterable
{
    foreach ([
        ['Lucky Lindy', 'Lucky Lindy', 30], ['Lucky Lindy', 'Lucky Lindy', 0],
        ['abc', 'abd', 3], ['abd', 'abc', 3], ['abc', 'abd', 2], ['abc', 'abcdef', 30], ['abcdef', 'abc', 30],
        ["\x80bc", "\x7fbc", 3], ["\x7fbc", "\x80bc", 3], ['', '', 5], ['', 'x', 5], ['Zed', 'zed', 3],
    ] as [$left, $right, $count]) {
        yield [
            'name' => 'strncmp '.segmentByteLabel($left).' '.segmentByteLabel($right)." $count",
            'routine' => 'id02_0434', 'segment' => 'ID02', 'address' => 0x434,
            'args' => [0xa000, 0xb000, $count],
            'writes' => [...segmentByteWrites(0xa000, $left."\0"), ...segmentByteWrites(0xb000, $right."\0")],
        ];
    }
}

/** A Pascal Toolbox trap logs selected arguments and writes its caller's result and VAR parameters. */
function toolboxTrap(string $word, array $spec, array &$calls): Closure
{
    $count = 0;
    return static function (Unicorn68k $machine) use ($word, $spec, &$calls, &$count): void {
        $stack = $machine->register(Unicorn68k::A7);
        $args = [];
        foreach ($spec['sizes'] as $size) {
            $args[] = $machine->readValue($stack, $size);
            $stack += $size;
        }
        $entry = ["trap $word"];
        foreach ($spec['log'] ?? [] as $index) {
            $entry[] = $args[$index];
        }
        foreach ($spec['deref'] ?? [] as $index => $longs) {
            for ($offset = 0; $offset < $longs; ++$offset) {
                $entry[] = $machine->readLong($args[$index] + 4 * $offset);
            }
        }
        $calls[] = $entry;
        foreach ($spec['outs'] ?? [] as $index => [$size, $values]) {
            $value = $values[min($count, count($values) - 1)];
            if (is_array($value)) {
                foreach ($value as $offset => $long) {
                    segmentValue($machine, $args[$index] + 4 * $offset, 4, $long);
                }
            } else {
                segmentValue($machine, $args[$index], $size, $value);
            }
        }
        $machine->setRegister(Unicorn68k::A7, $stack);
        if (isset($spec['result'])) {
            [$size, $values] = $spec['result'];
            segmentValue($machine, $stack, $size, $values[min($count, count($values) - 1)]);
        }
        ++$count;
    };
}

function codeStub(string|array $stub, array &$calls): Closure
{
    $spec = is_string($stub) ? ['at' => $stub] : $stub;
    return static function (Unicorn68k $machine, int $stack) use ($spec, &$calls): int {
        $logged = $spec['longs'] ?? 0;
        $outputs = $spec['outs'] ?? [];
        $lastOutput = $outputs === [] ? -1 : max(array_keys($outputs));
        $args = [];
        for ($index = 0; $index < max($logged, $lastOutput + 1); ++$index) {
            $args[] = $machine->readLong($stack + 4 * $index);
        }
        $calls[] = ['code '.$spec['at'], ...array_slice($args, 0, $logged)];
        foreach ($outputs as $index => [$size, $value]) {
            segmentValue($machine, $args[$index], $size, $value);
        }

        return $spec['result'] ?? 0;
    };
}

/** Run one case against the original CODE while recording synthetic jump-table and Toolbox calls. */
function recordRuntimeCase(string $codeDirectory, array $case, ?string $overlay = null): array
{
    $image = $case['segment'] === 'overlay'
        ? substr(readFile($overlay ?? throw new RuntimeException('An overlay image is required.')), 0x20)
        : readFile($codeDirectory.'/'.$case['segment'].'.bin');
    $machine = new Unicorn68k($image, MEMORY_SIZE);
    $machine->setRegister(Unicorn68k::SR, 0);
    $machine->setRegister(Unicorn68k::A5, A5);
    if ($case['image'] ?? false) {
        $machine->write(0x28000, str_repeat("\0", 0xb00));
    }
    $calls = $stubs = $traps = [];
    foreach ($case['stubs'] ?? [] as $slot) {
        $stubs[g($slot)] = static function (Unicorn68k $emulator, int $stack): int {
            $emulator->setRegister(Unicorn68k::A7, $stack + 4);
            return 0;
        };
    }
    foreach ($case['pascal'] ?? [] as $slot => [$bytes, $result]) {
        $stubs[g(hexdec($slot))] = static function (Unicorn68k $emulator, int $stack) use ($slot, $bytes, $result, &$calls): int {
            if ($bytes > 0) {
                $calls[] = ["jt $slot", $emulator->readLong($stack)];
            }
            $stack += $bytes;
            $emulator->setRegister(Unicorn68k::A7, $stack);
            if ($result !== null) {
                segmentValue($emulator, $stack, 4, $result);
            }
            return $result ?? 0;
        };
    }
    foreach ($case['pascal_stubs'] ?? [] as $slot => [$bytes, $size, $result]) {
        $stubs[g(hexdec($slot))] = static function (Unicorn68k $emulator, int $stack) use ($slot, $bytes, $size, $result, &$calls): int {
            $calls[] = ["jt $slot"];
            $stack += $bytes;
            $emulator->setRegister(Unicorn68k::A7, $stack);
            if ($size > 0) {
                segmentValue($emulator, $stack, $size, $result);
            }
            return $result;
        };
    }
    foreach ($case['trap_specs'] ?? [] as $word => $spec) {
        $traps[hexdec($word)] = toolboxTrap($word, $spec, $calls);
        foreach (['outs', 'deref'] as $name) {
            if (isset($spec[$name])) {
                $case['trap_specs'][$word][$name] = (object) $spec[$name];
            }
        }
    }
    foreach ($case['overlay_stubs'] ?? [] as $address => $longs) {
        $stubs[hexdec($address)] = codeStub(['at' => $address, 'longs' => $longs], $calls);
    }
    foreach ($case['code_stubs'] ?? [] as $stub) {
        $stubs[hexdec(is_string($stub) ? $stub : $stub['at'])] = codeStub($stub, $calls);
    }
    foreach ($case['c_stubs'] ?? [] as $slot => [$sizes, $result]) {
        $stubs[g(hexdec($slot))] = static function (Unicorn68k $emulator, int $stack) use ($slot, $sizes, $result, &$calls): int {
            $entry = ["jt $slot"];
            foreach ($sizes as $size) {
                $entry[] = $emulator->readValue($stack, $size);
                $stack += max(2, $size);
            }
            $calls[] = $entry;
            return $result;
        };
    }
    $serializedTraps = [];
    foreach ((array) ($case['traps'] ?? []) as $word => $pops) {
        $word = is_int($word) ? $word : hexdec($word);
        $name = sprintf('0x%x', $word);
        $serializedTraps[$name] = $pops;
        $traps[$word] = static function (Unicorn68k $emulator) use ($pops, $name, &$calls): void {
            $stack = $emulator->register(Unicorn68k::A7);
            $calls[] = $pops === 0 ? ["trap $name"] : ["trap $name", $emulator->readValue($stack, $pops >= 4 ? 4 : 2)];
            $emulator->setRegister(Unicorn68k::A7, $stack + $pops);
        };
    }
    applyFixtureWrites($machine, $case['writes']);
    if ($case['id01'] ?? false) {
        $machine->write(RUNTIME_HELPERS, substr(readFile("$codeDirectory/ID01.bin"), 0, 0x22e));
        foreach ([0x2a => 0x96, 0x32 => 0xaa, 0x3a => 0xbe] as $slot => $target) {
            $machine->write(g($slot), pack('nN', 0x4ef9, RUNTIME_HELPERS + $target));
        }
    }
    $args = $case['args'];
    $stack = STACK_TOP;
    if (isset($case['arg_sizes'])) {
        $frame = array_map(static fn (int $size, int $value): array => [$size, $value], $case['arg_sizes'], $args);
        $frame = ($case['pascal_call'] ?? false) ? $frame : array_reverse($frame);
        foreach ($frame as [$size, $value]) {
            $stack -= $size;
            segmentValue($machine, $stack, $size, $value);
        }
        $args = [];
    }
    try {
        $d0 = $machine->call($case['address'], $args, $stack, $stubs, $traps);
    } catch (RuntimeException $error) {
        throw new RuntimeException($case['name'].': '.$error->getMessage(), previous: $error);
    }
    if (!($case['void'] ?? false)) {
        $case['d0'] = $d0 & ([1 => 0xff, 2 => 0xffff][$case['d0_size'] ?? 4] ?? 0xffffffff);
    }
    $case['after'] = array_map(static fn (array $pair): array => [...$pair, $machine->readValue(...$pair)], $case['check'] ?? []);
    if ($case['log_calls'] ?? false) {
        $case['calls'] = $calls;
    }
    unset($case['check']);
    $case['traps'] = (object) $serializedTraps;

    return $case;
}
