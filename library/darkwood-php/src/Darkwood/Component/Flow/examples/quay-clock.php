<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $ticket): string {
        [$name, $out, $ack] = $ticket;
        $age = 30 - $out;
        $action = $ack ? 'closed' : ($age >= 10 ? 'check' : 'wait');

        return $name.' '.$action;
    };
    yield static function (string $decision): void {
        echo $decision."\n";
    };
});

foreach ([['A', 8, false], ['B', 2, true], ['C', 24, false], ['D', 20, false]] as $ticket) {
    $pipeline(new Ip($ticket));
}
$pipeline->await();
