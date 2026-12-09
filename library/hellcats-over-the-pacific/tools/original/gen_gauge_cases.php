<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/cockpit_fixtures.php';

const GAUGE_ROUTINES = [
    'draw_gauge_needle' => 0xc552, 'update_altimeter_needles' => 0xc644, 'update_airspeed_needle' => 0xc7ec,
    'update_direction_needle' => 0xc8b6, 'update_climb_needle' => 0xc928, 'update_tachometer_needle' => 0xc9a2,
    'update_manifold_needle' => 0xca24, 'update_bomb_indicator' => 0xcaa6, 'update_throttle_gauge' => 0xcb42,
    'update_flaps_needle' => 0xcbf2, 'update_gear_needles' => 0xccaa, 'update_ammo_needle' => 0xcdfc,
    'update_fuel_needles' => 0xcea4,
];

function gaugeCase(string $name, string $method, array $args = [], int $drawn = 0, int $hostLine = 0, array $extra = []): array
{
    return [
        'name' => $name, 'routine' => GAUGE_ROUTINES[$method], 'method' => $method, 'args' => $args,
        'writes' => [...gaugeBase($drawn, $hostLine), ...cockpitWrites($extra)],
        'recordD0' => $method === 'draw_gauge_needle',
    ];
}

/** Exercise undrawn panels, changed and unchanged caches, and the host line routine. */
function gaugeVariants(string $method, string $label, array $state, array $same): iterable
{
    $different = array_map(static fn (array $write): array => [$write[0], $write[1], $write[2] ^ 1], $same);
    yield gaugeCase("$label: readouts undrawn", $method, extra: $state);
    yield gaugeCase("$label: drawn, value changed", $method, drawn: 1, extra: [...$state, ...$different]);
    yield gaugeCase("$label: drawn, value unchanged", $method, drawn: 1, extra: [...$state, ...$same]);
    yield gaugeCase("$label: host line routine", $method, hostLine: 1, extra: $state);
}

function gaugeCases(): iterable
{
    $needle = 'draw_gauge_needle';
    yield gaugeCase('needle: host line routine', $needle, [2, 100, 200, 110, 190], hostLine: 1);
    yield gaugeCase('needle: undrawn', $needle, [7, 100, 200, 90, 215]);
    yield gaugeCase('needle: drawn, moved (old line restored)', $needle, [7, 100, 200, 90, 215], drawn: 1,
        extra: [[0x25f4a + 28, 4, 91], [0x25f92 + 28, 4, 215]]);
    yield gaugeCase('needle: drawn, unchanged', $needle, [7, 100, 200, 90, 215], drawn: 1,
        extra: [[0x25f4a + 28, 4, 90], [0x25f92 + 28, 4, 215]]);

    $altimeter = 'update_altimeter_needles';
    foreach ([3456, 0, 123456, 99999, -2500] as $height) {
        yield gaugeCase("altimeter y $height: undrawn", $altimeter, extra: [[0x1d834, 4, $height]]);
    }
    yield gaugeCase('altimeter: drawn, long hand unchanged', $altimeter, drawn: 1, extra: [[0x1d834, 4, 0], [0x25f4a, 4, 39], [0x25f92, 4, 281]]);
    yield gaugeCase('altimeter: drawn, both hands move', $altimeter, drawn: 1, extra: [[0x1d834, 4, 45678], [0x25fda, 4, 50], [0x25fde, 4, 260]]);
    yield gaugeCase('altimeter: host line routine', $altimeter, hostLine: 1, extra: [[0x1d834, 4, 7777]]);

    $player = COCKPIT_PLAYER;
    $needles = [
        ['airspeed', 'update_airspeed_needle', $player + 0x62a, 4, [0, 0x500, 0xb40, 0xb41, 0x10e0, 0x10e1, 0x2000, 0x3843, 0x3844, 0x5000, -100], true],
        ['direction', 'update_direction_needle', 0x1d80e, 2, [0, 0x1234, 0xf000, 0x8000], true],
        ['climb', 'update_climb_needle', 0x1bc80, 4, [0, 1000, -3000, 123456], false],
        ['tachometer', 'update_tachometer_needle', $player + 0x66a, 4, [0, 900, 2700, -50], false],
        ['manifold', 'update_manifold_needle', $player + 0x672, 2, [0, 30, 95, -10], false],
    ];
    foreach ($needles as [$label, $method, $address, $width, $values, $hex]) {
        foreach ($values as $value) {
            $display = $hex ? ($value < 0 ? '-0x'.dechex(-$value) : '0x'.dechex($value)) : (string) $value;
            yield gaugeCase("$label $display", $method, extra: [[$address, $width, $value]]);
        }
    }

    foreach ([[0, 1000], [1, 1000], [2, 10], [-1, 0x44]] as [$bombs, $height]) {
        yield from gaugeVariants('update_bomb_indicator', "bombs $bombs, height $height",
            [[$player + 0x67c, 1, $bombs], [COCKPIT_PLANE + 0x1c, 4, $height], [$player + 0x2e, 4, 0]],
            [[0x25fe2, 2, $bombs], [0x25fe4, 2, (int) ($height > 0x43)]]);
    }
    foreach ([
        ['throttle', 'update_throttle_gauge', $player + 0x668, 1, 0x25fe6, [0, 4, 9]],
        ['flaps', 'update_flaps_needle', $player + 0x67b, 1, 0x25fe8, [0, 15, -7]],
        ['gear', 'update_gear_needles', $player + 0x679, 1, 0x25fea, [0, 0x2d, 20, -9]],
        ['ammo', 'update_ammo_needle', $player + 0x682, 2, 0x25fec, [0, 0x2a3, 100, -40]],
    ] as [$label, $method, $address, $width, $cache, $values]) {
        foreach ($values as $value) {
            yield from gaugeVariants($method, "$label $value", [[$address, $width, $value]], [[$cache, 2, $value]]);
        }
    }
    foreach ([[0, 0, 0x3d], [30, 12, 0x3d], [-5, 60, -9], [100, 1, 4]] as [$left, $right, $capacity]) {
        yield from gaugeVariants('update_fuel_needles', "fuel $left / $right of $capacity",
            [[$player + 0x67d, 1, $left], [$player + 0x67e, 1, $right], [COCKPIT_AIRCRAFT_TYPE + 0x1c, 2, $capacity]],
            [[0x25fee, 2, $left], [0x25ff0, 2, $right]]);
    }
    yield gaugeCase('fuel: right tank changed only', 'update_fuel_needles', drawn: 1,
        extra: [[$player + 0x67d, 1, 30], [$player + 0x67e, 1, 12], [0x25fee, 2, 30], [0x25ff0, 2, 11]]);
}

try {
    $output = overlayFixtureOutput($argv, 'gauge');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(gaugeCases(), callLogs: GAUGE_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
