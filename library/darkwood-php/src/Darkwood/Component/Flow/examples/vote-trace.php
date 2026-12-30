<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $vote): array {
        [$case, $left, $right] = $vote;
        return [$case, $left === $right ? 'agree' : 'review'];
    };
    yield static function (array $result): void {
        echo sprintf("Case %d %s\n", ...$result);
    };
});

foreach ([[1, true, true], [2, true, false], [3, false, true], [4, false, false]] as $pair) {
    $pipeline(new Ip($pair));
}
$pipeline->await();
