<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$controlPoints = [
    ['name' => 'store', 'local' => [1, 0], 'observed' => [20, 11]],
    ['name' => 'exit', 'local' => [3, 2], 'observed' => [18, 14]],
    ['name' => 'bench', 'local' => [2, 4], 'observed' => [13, 12]],
];

$flow = (new FlowFactory())->create(static function () {
    yield static function (array $points): array {
        foreach ($points as &$point) {
            [$x, $y] = $point['local'];
            $point['predicted'] = [20 - $y, 10 + $x];
        }

        return $points;
    };

    yield static function (array $points): void {
        foreach ($points as $point) {
            [$x, $y] = $point['observed'];
            [$expectedX, $expectedY] = $point['predicted'];
            $residual = hypot($x - $expectedX, $y - $expectedY);

            printf("%s: %.1f m %s\n", $point['name'], $residual, $residual <= 1.0 ? 'within tolerance' : 'check');
        }
    };
});

$flow(new Ip($controlPoints));
$flow->await();
