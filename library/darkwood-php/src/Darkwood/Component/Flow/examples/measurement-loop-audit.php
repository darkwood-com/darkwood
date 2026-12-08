<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$loops = [
    'north' => [4, -1, -3],
    'south' => [7, -2, -4],
    'west' => [-3, -4, 5],
];

$flow = (new FlowFactory())->create(static function () {
    yield static fn (array $loops): array => array_map('array_sum', $loops);

    yield static function (array $residuals): void {
        foreach ($residuals as $name => $residual) {
            printf("%s: %+d cm %s\n", $name, $residual, abs($residual) <= 1 ? 'within tolerance' : 'check');
        }
    };
});

$flow(new Ip($loops));
$flow->await();
