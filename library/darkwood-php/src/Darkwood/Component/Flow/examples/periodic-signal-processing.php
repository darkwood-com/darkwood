<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__) . '/vendor/autoload.php';

// Synthetic greenhouse telemetry, sampled once per minute.
$events = [
    'pump', 'idle', 'vent', 'idle',
    'pump', 'idle', 'vent', 'idle',
    'pump', 'idle', 'vent', 'vent',
];
$cycleLength = 4;

$flow = (new FlowFactory())->create(static function () use ($cycleLength) {
    yield static function (array $events) use ($cycleLength): array {
        $phases = array_fill(0, $cycleLength, []);
        foreach ($events as $minute => $state) {
            $phases[$minute % $cycleLength][] = $state;
        }

        return $phases;
    };

    yield static function (array $phases): array {
        return array_map(static function (array $states): array {
            $counts = array_count_values($states);
            arsort($counts);

            return $counts;
        }, $phases);
    };

    yield static function (array $summary): void {
        foreach ($summary as $phase => $counts) {
            $observations = [];
            foreach ($counts as $state => $count) {
                $observations[] = sprintf('%s × %d', $state, $count);
            }
            printf("Phase %d: %s%s\n", $phase, implode(', ', $observations), count($counts) > 1 ? ' (mixed)' : '');
        }
    };
});

$flow(new Ip($events));
$flow->await();
