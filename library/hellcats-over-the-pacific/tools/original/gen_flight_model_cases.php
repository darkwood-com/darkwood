<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/flight_model_fixture.php';

const FLIGHT_MODEL_UPDATE_AIRCRAFT_ENTITY = 0xe772;
function flightModelCase(string $name, bool $player, array $extra): array
{
    return ['name' => $name, 'writes' => [...flightModelBaseWrites($player), ...$extra]];
}

function flightModelCases(): array
{
    $cases = [
        flightModelCase(
            'AI cruising level, throttle 6', false,
            [[FLIGHT_MODEL_OBJ + 0x1c, 4, 5000], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 1500], [FLIGHT_MODEL_CTL + 0x668, 1, 6]],
        ),
        flightModelCase(
            'AI climbing turn, stick and ailerons', false,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 8000], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 1200], [FLIGHT_MODEL_CTL + 0x668, 1, 9],
                [FLIGHT_MODEL_CTL + 0x662, 2, 120], [FLIGHT_MODEL_CTL + 0x666, 2, 0xffc0], [FLIGHT_MODEL_CTL + 0x20, 2, 0x200],
                [FLIGHT_MODEL_CTL + 0x24, 2, 0x3f00],
            ],
        ),
        flightModelCase(
            'player cruising: engine model and climb ring', true,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 6000], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 1400], [FLIGHT_MODEL_CTL + 0x668, 1, 7],
                [FLIGHT_MODEL_CTL + 0x66a, 4, 0x20000], [FLIGHT_MODEL_CTL + 0x66e, 4, 0x18000],
                [FLIGHT_MODEL_CTL + 0x20, 2, 0x100],
            ],
        ),
        flightModelCase(
            'player slow, flaps and gear lowering', true,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 2000], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 700], [FLIGHT_MODEL_CTL + 0x668, 1, 3],
                [FLIGHT_MODEL_CTL + 0x67b, 1, 7], [FLIGHT_MODEL_CTL + 0x679, 1, 20], [FLIGHT_MODEL_CTL + 0x662, 2, 300],
            ],
        ),
        flightModelCase(
            'AI damaged: elevator / ailerons jitter, fuel leak, half engine', false,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 4000], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 1300], [FLIGHT_MODEL_CTL + 0x668, 1, 8],
                [FLIGHT_MODEL_CTL + 0x684, 2, 0x008e],
            ],
        ),
        flightModelCase(
            'AI fuel-burn accumulator overflow', false,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 4000], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 1300], [FLIGHT_MODEL_CTL + 0x668, 1, 9],
                [FLIGHT_MODEL_CTL + 0x680, 2, 9140],
            ],
        ),
        flightModelCase(
            'touchdown: gentle landing on the deck', true,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 40], [FLIGHT_MODEL_CTL + 0x2e, 4, 10], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 500],
                [FLIGHT_MODEL_CTL + 0x668, 1, 2], [FLIGHT_MODEL_CTL + 0x679, 1, 0x2d], [FLIGHT_MODEL_CTL + 0x2c, 1, 0x30],
                [FLIGHT_MODEL_CTL + 0x20, 2, 0x3fc0],
            ],
        ),
        flightModelCase(
            'rolling on the deck, gear down', true,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 43], [FLIGHT_MODEL_CTL + 0x2e, 4, 10], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 300],
                [FLIGHT_MODEL_CTL + 0x668, 1, 4], [FLIGHT_MODEL_CTL + 0x679, 1, 0x2d], [FLIGHT_MODEL_CTL + 0x63e, 1, 1],
                [FLIGHT_MODEL_CTL + 0x2c, 1, 0x30], [FLIGHT_MODEL_CTL + 0x63f, 1, 1],
            ],
        ),
        flightModelCase(
            'rolling on grass', true,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 43], [FLIGHT_MODEL_CTL + 0x2e, 4, 10], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 900],
                [FLIGHT_MODEL_CTL + 0x668, 1, 6], [FLIGHT_MODEL_CTL + 0x679, 1, 0x2d], [FLIGHT_MODEL_CTL + 0x63e, 1, 1],
                [FLIGHT_MODEL_CTL + 0x2c, 1, 0x40],
            ],
        ),
        flightModelCase(
            'arrested on the wire (latch 1)', true,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 43], [FLIGHT_MODEL_CTL + 0x2e, 4, 10], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 200],
                [FLIGHT_MODEL_CTL + 0x668, 1, 0], [FLIGHT_MODEL_CTL + 0x679, 1, 0x2d], [FLIGHT_MODEL_CTL + 0x63e, 1, 1],
                [FLIGHT_MODEL_CTL + 0x2c, 1, 0x30], [FLIGHT_MODEL_CTL + 0x640, 1, 1],
            ],
        ),
        flightModelCase(
            'hard landing: steep dive into the deck', true,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 90], [FLIGHT_MODEL_CTL + 0x2e, 4, 10], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 2500],
                [FLIGHT_MODEL_CTL + 0x668, 1, 9], [FLIGHT_MODEL_CTL + 0x679, 1, 0x2d], [FLIGHT_MODEL_CTL + 0x2c, 1, 0x30],
                [FLIGHT_MODEL_CTL + 0x20, 2, 0x3800],
            ],
        ),
        flightModelCase(
            'tilted touchdown: banked onto the deck (rough -> crash)', false,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 80], [FLIGHT_MODEL_CTL + 0x2e, 4, 10], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 500],
                [FLIGHT_MODEL_CTL + 0x668, 1, 2], [FLIGHT_MODEL_CTL + 0x679, 1, 0x2d], [FLIGHT_MODEL_CTL + 0x2c, 1, 0x30],
                [FLIGHT_MODEL_CTL + 0x20, 2, 0x3fa0], [FLIGHT_MODEL_CTL + 0x24, 2, 0x600],
            ],
        ),
        flightModelCase(
            'on water with the gear up (ditching)', true,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 43], [FLIGHT_MODEL_CTL + 0x2e, 4, 10], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 300],
                [FLIGHT_MODEL_CTL + 0x668, 1, 2], [FLIGHT_MODEL_CTL + 0x679, 1, 0], [FLIGHT_MODEL_CTL + 0x63e, 1, 1],
                [FLIGHT_MODEL_CTL + 0x2c, 1, 0x10], [FLIGHT_MODEL_CTL + 0x626, 2, 0x100],
            ],
        ),
        flightModelCase(
            'gear lever cycling and flap ramp (negative values)', false,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 3000], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 900], [FLIGHT_MODEL_CTL + 0x668, 1, 5],
                [FLIGHT_MODEL_CTL + 0x679, 1, 0xf0], [FLIGHT_MODEL_CTL + 0x67b, 1, 0xfa],
            ],
        ),
        flightModelCase(
            'engine switched off with smoke (0x4040), player', true,
            [
                [FLIGHT_MODEL_OBJ + 0x1c, 4, 3000], [FLIGHT_MODEL_CTL + 0x62a, 4, 4 * 900], [FLIGHT_MODEL_CTL + 0x668, 1, 5],
                [FLIGHT_MODEL_CTL + 0x684, 2, 0x4040], [FLIGHT_MODEL_CTL + 0x66e, 4, 5],
            ],
        ),
    ];

    return $cases;
}

try {
    $output = overlayFixtureOutput($argv, 'flight_model');
    if ($output === null) {
        exit(0);
    }
    $fixture = [
        'memory_size' => MEMORY_SIZE, 'stack_top' => STACK_TOP, 'stack_guard' => STACK_GUARD,
        'routine' => FLIGHT_MODEL_UPDATE_AIRCRAFT_ENTITY, 'ctl' => FLIGHT_MODEL_CTL, 'cases' => [],
    ];
    foreach (flightModelCases() as $case) {
        $emulator = initializedOverlay();
        applyFixtureWrites($emulator, $case['writes']);
        $before = $emulator->snapshot();
        $emulator->call(FLIGHT_MODEL_UPDATE_AIRCRAFT_ENTITY, [FLIGHT_MODEL_CTL], STACK_TOP);
        $case['changes'] = fixtureMemoryChanges($before, $emulator->snapshot(), STACK_GUARD);
        $fixture['cases'][] = $case;
    }
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases']);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
