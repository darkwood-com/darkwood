<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $car): array {
        [$name, $start, $travel] = $car;

        return [$name, $start + $travel];
    };
    yield static function (array $finish): void {
        echo sprintf("%s finishes at %d s\n", ...$finish);
    };
});

foreach ([['Blue', 1, 8], ['Orange', 3, 4]] as $car) {
    $pipeline(new Ip($car));
}
$pipeline->await();
