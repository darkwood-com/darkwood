<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $sample): float {
        [$x, $y, $radius] = $sample;
        if ($radius <= 0) {
            throw new InvalidArgumentException('Positive radius required');
        }

        return hypot($x, $y) - $radius;
    };
    yield static function (float $offset): void {
        printf("%+.2f\n", $offset);
    };
});

foreach ([[0, 2, 5], [3, 4, 5], [0, 7, 5]] as $point) {
    $pipeline(new Ip($point));
}
$pipeline->await();
