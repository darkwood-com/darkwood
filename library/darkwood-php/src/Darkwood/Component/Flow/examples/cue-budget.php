<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $pair): array {
        [[$a, $b], [$c, $d]] = $pair;
        if (min($a, $c) < 0 || $b <= $a || $d <= $c) {
            throw new InvalidArgumentException('Expected positive cue durations');
        }
        $shared = max(0, min($b, $d) - max($a, $c));

        return [$shared, $b - $a - $shared];
    };
    yield static function (array $budget): void {
        printf("shared %d ms, first alone %d ms\n", ...$budget);
    };
});

foreach ([[1750, 2800], [2000, 3000], [500, 700]] as $next) {
    $pipeline(new Ip([[0, 2000], $next]));
}
$pipeline->await();
