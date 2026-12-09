<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/overlay_fixtures.php';

const DEFINITION_KEY = 0x0c;
const DEFINITION = 0x24000;
const TEMPLATE = 0x24800;
const SINGLE_TEMPLATES = [
    0x115ba => ['smoke', 0x260e8], 0x127fe => ['ordnance', 0x26280], 0x15bb4 => ['bullet', 0x2664a],
    0x17078 => ['ground fire', 0x26658], 0x173bc => ['debris', 0x2665c], 0x1757e => ['ground mark', 0x26660],
    0x190ee => ['turret', 0x2677c], 0x193ee => ['parachute', 0x26780],
];
const TEMPLATE_TABLES = [
    0x11b28 => ['effect', 0x2626e, 4], 0x16a58 => ['trail', 0x26650, 2],
    0x188d4 => ['shadow', 0x2676c, 4], 0x19a34 => ['cloud', 0x26784, 5],
];

function templateCase(string $name, int $routine, array $writes): array
{
    return ['name' => $name, 'routine' => $routine, 'args' => [TEMPLATE, DEFINITION_KEY, 0], 'writes' => $writes, 'recordD0' => true];
}

function templateCases(): iterable
{
    $base = [
        ...clearedFixtureBuffers([DEFINITION => 0x20]),
        [0x1b524 + 4 * DEFINITION_KEY, 4, DEFINITION], [DEFINITION + 6, 4, 0x12345678],
    ];
    foreach (SINGLE_TEMPLATES as [, $global]) {
        $base[] = [$global, 4, 0];
    }
    foreach (TEMPLATE_TABLES as [, $table, $count]) {
        array_push($base, ...clearedFixtureBuffers([$table => ($count + 1) * 4]));
    }
    foreach (SINGLE_TEMPLATES as $routine => [$kind]) {
        yield templateCase("register $kind template", $routine, $base);
    }
    foreach (TEMPLATE_TABLES as $routine => [$kind, $table, $count]) {
        $writes = $base;
        for ($filled = 0; $filled <= $count; ++$filled) {
            yield templateCase("register $kind template with $filled of $count slots taken", $routine, $writes);
            $writes[] = [$table + 4 * $filled, 4, 0x25000 + $filled];
        }
    }
    yield templateCase('register effect template: a gap before the last slot', 0x11b28, [
        ...$base, [0x2626e, 4, 0x25000], [0x26276, 4, 0x25002], [0x2627a, 4, 0x25003],
    ]);
}

try {
    $output = overlayFixtureOutput($argv, 'template_registration');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(templateCases());
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases'], includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
