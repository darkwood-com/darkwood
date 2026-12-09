<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/object_transform_fixture.php';

function transformObjectCases(): iterable
{
    $definitions = [
        ['no controller, haze: band then vertices', objectTransformWrites(controller: false, haze: 1)],
        ['no controller, byte +6 bit 1: no band', objectTransformWrites(controller: false, haze: 1, flags: 2)],
        ['unlinked controller: returns 4', objectTransformWrites(linked: false)],
        ['hook returns bit 2: returns 4', objectTransformWrites(hookResult: 4)],
        ['controller without hook, not oriented', objectTransformWrites(hookResult: null, haze: 1)],
        ['oriented, hook 0: attitude from the controller', objectTransformWrites(oriented: true)],
        ['oriented, hook bit 0 | bit 1: attitude kept, hook called again', objectTransformWrites(oriented: true, hookResult: 3)],
        ['oriented, lit: light vector turned and restored', objectTransformWrites(oriented: true, lit: 1, litFlag: 1, haze: 1)],
        ['oriented, negative eye shift', objectTransformWrites(oriented: true, shift: [4, 1])],
        ['not oriented, negative eye shift', objectTransformWrites(shift: [3, 0])],
    ];
    foreach ($definitions as [$name, $writes]) {
        yield ['name' => $name, 'routine' => 0xa73e, 'method' => 'transform_and_project_object',
            'args' => [], 'writes' => $writes, 'recordD0' => true];
    }
}

try {
    $output = overlayFixtureOutput($argv, 'transform_object');
    if ($output === null) {
        exit(0);
    }
    $fixture = overlayFixtures(transformObjectCases(), callLogs: TRANSFORM_CALL_LOGS);
    writeOverlayFixture($fixture, $output);
    printFixtureCases($fixture['cases'], includeD0: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
