<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const SLEW_CONTROLLER = 0x28000;
const SLEW_OBJECT = 0x29000;
const SLEW_DEFINITION = 0x29400;
const SLEW_ORDNANCE_LOG = 0x3f200;

function slewCase(string $name, array $fields = []): array
{
    $controller = SLEW_CONTROLLER;
    $object = SLEW_OBJECT;
    $definition = SLEW_DEFINITION;
    $values = $fields + [
        'def44' => 0x0123, 'y' => 3000, 'yaw' => 0x0800, 'pitch' => 0x3f00, 'turn_x' => 0, 'turn_y' => 0,
        'speed' => 0, 'key' => 0, 'axis' => 0, 'w626' => 0x0456, 'gun' => 0, 'gear' => 0, 'b685' => 0, 'vy' => 0,
    ];
    $writes = [
        ...clearedFixtureBuffers([$controller => 0x700, $object => 0x100, $definition => 0x80, SLEW_ORDNANCE_LOG => 0x40]),
        [$controller, 4, $object], [$controller + 4, 4, $definition], [$definition + 0x44, 2, $values['def44']],
        [$object + 0x18, 4, 5000], [$object + 0x1c, 4, $values['y']], [$object + 0x20, 4, -7000],
        [$controller + 0x20, 2, $values['yaw']], [$controller + 0x22, 2, $values['pitch']], [$controller + 0x24, 2, 0x1111],
        [$controller + 0x662, 2, $values['turn_x']], [$controller + 0x666, 2, $values['turn_y']],
        [$controller + 0x62a, 4, $values['speed']], [$controller + 0x668, 1, $values['key']], [$controller + 0x678, 1, $values['axis']],
        [$controller + 0x626, 2, $values['w626']], [$controller + 0x676, 1, $values['gun']], [$controller + 0x679, 1, $values['gear']],
        [$controller + 0x685, 1, $values['b685']], [$controller + 0x67a, 1, 0x40], [$controller + 0x0c, 4, $values['vy']],
    ];

    return [
        'name' => $name, 'routine' => 0xf7f0, 'method' => 'player_slew_mode', 'args' => [$controller],
        'writes' => array_map(static fn (array $write): array => [$write[0], $write[1], $write[2] & ((1 << (8 * $write[1])) - 1)], $writes),
    ];
}

function slewCases(): iterable
{
    yield slewCase('idle: no key, no axis');
    yield slewCase('turn inputs, negative odd halves toward zero', ['turn_x' => -7, 'turn_y' => 0x2001, 'yaw' => 0x3ffe]);
    yield slewCase('key 5 stops', ['key' => 5, 'axis' => 2, 'speed' => 40000]);
    yield slewCase('unused key 3', ['key' => 3, 'axis' => 1, 'speed' => 5000]);
    foreach ([4 => 1, 6 => 1, 2 => 2, 8 => 2, 1 => 3, 7 => 3] as $key => $axis) {
        yield slewCase("key $key from rest", ['key' => $key]);
        yield slewCase("key $key on its axis, small speed", ['key' => $key, 'axis' => $axis, 'speed' => 1500]);
        yield slewCase("key $key on its axis, fast", ['key' => $key, 'axis' => $axis, 'speed' => -64000]);
        yield slewCase("key $key switching axis", ['key' => $key, 'axis' => $axis % 3 + 1, 'speed' => -23456]);
    }
    yield slewCase('low positive speed flips to -1000', ['axis' => 1, 'speed' => 500]);
    yield slewCase('low negative speed flips to +1000', ['axis' => 3, 'speed' => -999]);
    yield slewCase('zero speed on an axis', ['axis' => 2, 'speed' => 0]);
    yield slewCase('ground clamp', ['y' => 0x20, 'axis' => 3, 'speed' => -90000, 'pitch' => 0]);
    yield slewCase('ground clamp at the edge', ['y' => 0x3f, 'vy' => 0]);
    yield slewCase('gun burst fired', ['gun' => 1, 'w626' => 0x0010, 'def44' => 0x0400]);
    yield slewCase('gun cycle 2 wraps', ['gun' => 2]);
    yield slewCase('gun cycle 3 counts on', ['gun' => 3]);
    yield slewCase('gear lowering', ['gear' => 10]);
    yield slewCase('gear at 0x2c', ['gear' => 0x2c]);
    yield slewCase('gear at 0x2d stays', ['gear' => 0x2d]);
    yield slewCase('gear held by +0x685 bit 5', ['gear' => 10, 'b685' => 0x20]);
    yield slewCase('negative gear', ['gear' => -3, 'b685' => 0x20]);
}

try {
    $output = overlayFixtureOutput($argv, 'slew_mode');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(slewCases(),
        namedLogs: ['spawn_ordnance_oriented' => [0x15d00, SLEW_ORDNANCE_LOG, 9]],
        stackGuard: [STACK_TOP - 0x1000, STACK_TOP + 0x40]);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
