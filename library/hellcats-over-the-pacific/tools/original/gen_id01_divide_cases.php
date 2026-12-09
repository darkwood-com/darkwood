<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';
require_once __DIR__.'/fixture_random.php';

const BINARY = 'sources/resedit-1-0-3/CODE/ID01.bin';
const DIVIDE_STACK = 0x8000;
const D1_SENTINEL = 0x5a5aa5a5;
const STACK_ENTRIES = [0x110 => 'rt_udiv32', 0x130 => 'rt_umod32', 0x152 => 'rt_sdiv32', 0x172 => 'rt_smod32'];
const REGISTER_ENTRIES = [0x194 => 'rt_sdivmod32_core', 0x1c2 => 'rt_udivmod32_core'];
const EDGES = [
    0, 1, 2, 3, 7, 10, 0xff, 0xffff, 0x10000, 0x10001, 0x12345, 0x7fff, 0x8000, 0xfffe0001, 0x7fffffff, 0x80000000,
    0x80000001, 0xffffffff, 0xfffffffe, 0x10000 * 0xffff, 0xdeadbeef, 1000000000, 0x00ffffff, 0x01000000,
];

function divideOperands(): iterable
{
    foreach (EDGES as $dividend) {
        foreach (array_slice(EDGES, 1) as $divisor) {
            yield [$dividend, $divisor];
        }
    }
    $random = new FixtureRandom(0x1d01);
    for ($index = 0; $index < 400; ++$index) {
        $dividendBits = $random->below(32) + 1;
        $divisorBits = $random->below(32) + 1;
        $dividend = $random->bits($dividendBits);
        $divisor = $random->bits($divisorBits);
        if ($divisor !== 0) {
            yield [$dividend, $divisor];
        }
    }
}

try {
    $output = overlayFixtureOutput($argv, 'id01_divide');
    if ($output === null) {
        exit(0);
    }
    $image = file_get_contents(dirname(__DIR__, 2).'/'.BINARY);
    if ($image === false || $image === '') {
        throw new \RuntimeException('Could not read the ID01 binary.');
    }
    $emulator = new Unicorn68k($image, 0x10000);
    $cases = [];
    foreach (divideOperands() as [$dividend, $divisor]) {
        foreach (STACK_ENTRIES as $address => $method) {
            $emulator->setRegister(Unicorn68k::D1, D1_SENTINEL);
            $result = $emulator->call($address, [$dividend, $divisor], DIVIDE_STACK);
            if ($emulator->register(Unicorn68k::D1) !== D1_SENTINEL) {
                throw new \RuntimeException("$method did not preserve D1.");
            }
            $cases[] = [$method, $dividend, $divisor, $result];
        }
        foreach (REGISTER_ENTRIES as $address => $method) {
            $emulator->setRegister(Unicorn68k::D0, $dividend);
            $emulator->setRegister(Unicorn68k::D1, $divisor);
            $result = $emulator->call($address, [], DIVIDE_STACK);
            $cases[] = [$method, $dividend, $divisor, $result, $emulator->register(Unicorn68k::D1)];
        }
    }
    writeOverlayFixture(['binary' => BINARY, 'cases' => $cases], $output);
    printf("%d calls\n", count($cases));
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
