<?php

declare(strict_types=1);

// Fictional provider events. Only a confirmed absence permits another attempt.
function replay(array $events, array $ledger = []): array
{
    $attempts = [];
    foreach ($events as [$key, $event]) {
        $state = $ledger[$key] ?? 'ready';
        if ($state === 'published') {
            continue;
        }
        if ($state === 'unknown') {
            $ledger[$key] = match ($event) {
                'found' => 'published',
                'absent' => 'ready',
                default => 'unknown',
            };
            continue;
        }
        if (!in_array($event, ['accepted', 'timeout', 'rejected'], true)) {
            continue;
        }
        $attempts[] = $key;
        $ledger[$key] = match ($event) {
            'accepted' => 'published',
            'timeout' => 'unknown',
            'rejected' => 'ready',
        };
    }

    return [$ledger, $attempts];
}

$edition = 'darkwood-code-calendar-2026:13';
$fr = "$edition:blog:fr";
$en = "$edition:blog:en";
$de = "$edition:blog:de";
$feed = "$edition:feed:fr";

$events = [
    [$fr, 'accepted'], [$fr, 'accepted'],
    [$en, 'timeout'], [$en, 'accepted'], [$en, 'found'],
    [$de, 'rejected'], [$de, 'accepted'],
    [$feed, 'timeout'], [$feed, 'accepted'],
];

[$ledger, $first] = replay($events);
if ($first !== [$fr, $en, $de, $de, $feed] || $ledger !== [
    $fr => 'published', $en => 'published', $de => 'published', $feed => 'unknown',
]) {
    throw new RuntimeException('Unexpected first pass');
}
printf("Part 1: %d attempts, %d confirmed, 1 unresolved.\n", count($first), array_count_values($ledger)['published']);

[$resolved, $retry] = replay([[$feed, 'absent'], [$feed, 'accepted']], $ledger);
[$final, $extra] = replay($events, $resolved);
if ($retry !== [$feed] || $extra !== [] || $final !== $resolved
    || $final !== array_fill_keys([$fr, $en, $de, $feed], 'published')) {
    throw new RuntimeException('Replay changed the result');
}
printf("Part 2: %d confirmed, %d new attempts on replay.\n", count($final), count($extra));
