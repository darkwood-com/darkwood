<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$windows = [
    ['name' => 'A', 'capacity' => 4, 'loads' => [4]],
    ['name' => 'B', 'capacity' => 5, 'loads' => [2, 3]],
    ['name' => 'C', 'capacity' => 3, 'loads' => [2, 2]],
];

$flow = (new FlowFactory())->create(static function () {
    yield static fn (array $windows): array => array_map(
        static fn (array $row): array => [
            'name' => $row['name'],
            'used' => array_sum($row['loads']),
            'capacity' => $row['capacity'],
        ],
        $windows,
    );

    yield static function (array $report): void {
        foreach ($report as $row) {
            printf("%s %d/%d %s\n", $row['name'], $row['used'], $row['capacity'],
                $row['used'] <= $row['capacity'] ? 'ready' : 'over capacity');
        }
    };
});

$flow(new Ip($windows));
$flow->await();
