<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$stops = ['A', 'B', 'C', 'D', 'E', 'F'];
$scenarios = [
    'two loops' => [['A','B'], ['B','C'], ['C','A'], ['D','E'], ['E','F'], ['F','D']],
    'one route' => [['A','B'], ['B','C'], ['C','D'], ['D','E'], ['E','F'], ['F','A']],
];

$flow = (new FlowFactory())->create(static function () use ($stops) {
    yield static function (array $edges) use ($stops): array {
        $neighbours = array_fill_keys($stops, []);
        foreach ($edges as [$left, $right]) {
            $neighbours[$left][] = $right;
            $neighbours[$right][] = $left;
        }

        return $neighbours;
    };

    yield static function (array $neighbours): array {
        $unvisited = array_fill_keys(array_keys($neighbours), true);
        $components = [];
        while ($unvisited !== []) {
            $first = array_key_first($unvisited);
            $pending = [$first];
            $component = [];
            unset($unvisited[$first]);
            while ($pending !== []) {
                $stop = array_pop($pending);
                $component[] = $stop;
                foreach ($neighbours[$stop] as $neighbour) {
                    if (isset($unvisited[$neighbour])) {
                        unset($unvisited[$neighbour]);
                        $pending[] = $neighbour;
                    }
                }
            }
            sort($component);
            $components[] = $component;
        }
        $allDegreeTwo = count(array_filter($neighbours, static fn (array $links): bool => count($links) === 2)) === count($neighbours);

        return ['components' => $components, 'singleCircuit' => $allDegreeTwo && count($components) === 1];
    };

    yield static function (array $result): void {
        printf(
            "%s → %s\n",
            implode(' | ', array_map(static fn (array $group): string => implode(',', $group), $result['components'])),
            $result['singleCircuit'] ? 'one closed route' : 'separate routes',
        );
    };
});

foreach ($scenarios as $label => $edges) {
    printf('%s: ', $label);
    $flow(new Ip($edges));
    $flow->await();
}
