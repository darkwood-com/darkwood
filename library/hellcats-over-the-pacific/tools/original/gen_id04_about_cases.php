<?php

declare(strict_types=1);

namespace Hellcats\Original;

require_once __DIR__.'/id04_dialog_fixtures.php';

const ABOUT_VERS_HANDLE = 0x11400;
const ABOUT_VERS = 0x11440;
const ABOUT_PICT_HANDLE = 0x11480;
const ABOUT_PICT = 0x114c0;

function aboutEventSequence(array $items): array
{
    return [0 => ['outseq', $items, 2]];
}

function aboutStubs(): array
{
    $ticks = [0, 10, 200];
    for ($step = 0; $step < 8; ++$step) {
        $ticks[] = 201 + 4 * $step;
        $ticks[] = 202 + 4 * $step;
    }

    return [
        ['trap', 0xa97c, [4, 4, 2], true, 4], ['jt', 0x48a, [4], false, 0], ['jt', 0x472, [4], false, 0],
        ['trap', 0xa915, [4], true, 0], ['trap', 0xa981, [4], true, 0],
        ['trap', 0xa970, [4, 2], true, 2, aboutEventSequence([0, 3, 0, 4]), [0x100]],
        ['trap', 0xa983, [4], true, 0], ['trap', 0xa874, [4], true, 0, [0 => ['out', 0x11900]]],
        ['trap', 0xa873, [4], true, 0], id04GetDialogItemStub(),
        ['trap', 0xa893, [2, 2], true, 0], ['trap', 0xa887, [2], true, 0], ['trap', 0xa88a, [2], true, 0],
        ['trap', 0xa9a0, [2, 4], true, 4, [], [ABOUT_VERS_HANDLE, ABOUT_PICT_HANDLE]],
        ['trap', 0xa884, [4], true, 0, [0 => 2]], ['trap', 0xa8a8, [2, 2, 4], true, 0, [2 => 2]],
        ['trap', 0xa87b, [4], true, 0, [0 => 2]], ['trap', 0xa8f6, [4, 4], true, 0, [0 => 2]],
        ['trap', 0xa975, [], true, 4, [], $ticks], ['trap', 0xa974, [], true, 2, [], [0, 0x100]],
        ['trap', 0xa8ec, [4, 2, 4, 4, 4, 4], true, 0, [2 => 2, 3 => 2]], ['trap', 0xa9b4, [], true, 0],
        ['jt', 0x272, [4], true, 0], ['jt', 0x28a, [4], true, 0], ['jt', 0x282, [4], true, 0],
        ['jt', 0x27a, [4], true, 0], ['trap', 0xa9a3, [4], true, 0],
    ];
}

function aboutCases(int $newDialogResult): iterable
{
    $paused = 'show_paused_dialog';
    $about = 'show_about_dialog';
    $noEvent = [aboutEventSequence([0]), [0]];
    $buttonUp = [null, [0]];
    yield ['paused: down, up', $paused, 0x478, [], []];
    yield ['paused: stray events', $paused, 0x478, [], [0xa970 => [aboutEventSequence([4, 1, 3, 3, 1, 4]), [0x100, 0, 0x100]]]];
    yield ['about: scrolls until the button', $about, 0x3a8c, [], [0xa970 => $noEvent]];
    yield ['about: night, scrolls out', $about, 0x3a8c, [[SEGMENT_A5 - 0x137a, 2, 1]], [0xa970 => $noEvent, 0xa974 => $buttonUp]];
    yield ['about: key while looking', $about, 0x3a8c, [], [0xa970 => [aboutEventSequence([0, 3]), [0]]]];
    yield ['about: click while scrolling', $about, 0x3a8c, [],
        [0xa970 => [aboutEventSequence([0, 0, 0, 1]), [0]], 0xa974 => $buttonUp]];
    yield ['about: version 0x1f9', $about, 0x3a8c, [[ABOUT_VERS, 2, 0x01f9]], [0xa970 => $noEvent]];
    yield ['about: no picture', $about, 0x3a8c, [], [0xa9a0 => [null, [ABOUT_VERS_HANDLE, 0]]]];
    yield ['about: no dialog', $about, 0x3a8c, [[$newDialogResult, 4, 0]], []];
}

try {
    $logs = id04CallLogs(aboutStubs());
    $newDialogResult = id04LogAddresses($logs)['trap'][0xa97c] - 4;
    $base = [
        ...id04ClearedWrites(count($logs)),
        // The dense event switch calls ID01 through this A5 slot.
        [SEGMENT_A5 + 0x3a, 2, 0x4ef9], [SEGMENT_A5 + 0x3c, 4, ID04_ID01_ADDRESS + 0xbe],
        [$newDialogResult, 4, ID04_DIALOG], [ABOUT_VERS_HANDLE, 4, ABOUT_VERS], [ABOUT_VERS, 2, 0x0123],
        [ABOUT_PICT_HANDLE, 4, ABOUT_PICT], [ABOUT_PICT + 2, 4, (2 << 16) | 5], [ABOUT_PICT + 6, 4, (6 << 16) | 105],
    ];
    $cases = (static function () use ($newDialogResult, $logs): iterable {
        foreach (aboutCases($newDialogResult) as [$name, $method, $routine, $writes, $overrides]) {
            $fields = ['a7' => true];
            if ($overrides !== []) {
                $fields['call_logs'] = id04OverrideLogs($logs, ['trap' => $overrides]);
            }
            yield [$name, $method, $routine, [], [], $writes, $fields];
        }
    })();
    recordId04Fixture($argv, 'about', $base, $logs, $cases, includeId01: true);
} catch (\Throwable $error) {
    fwrite(STDERR, $error->getMessage()."\n");
    exit(1);
}
