<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (string $start): array {
        $uses = ['pine' => ['shore', 'reflection'], 'sky' => ['shore'], 'shore' => ['card'], 'reflection' => ['card'], 'card' => []];
        if (!isset($uses[$start])) {
            throw new InvalidArgumentException('Unknown layer');
        }
        $depth = [$start => 0];
        $queue = [$start];
        for ($i = 0; $i < count($queue); ++$i) {
            $parent = $queue[$i];
            foreach ($uses[$parent] as $child) {
                if (!isset($depth[$child])) {
                    $depth[$child] = 1 + $depth[$parent];
                    $queue[] = $child;
                }
            }
        }

        return $depth;
    };
    yield static function (array $depth): void {
        foreach ($depth as $name => $hops) {
            echo "$name ($hops) ";
        }
        echo "\n";
    };
});

$pipeline(new Ip('pine'));
$pipeline(new Ip('sky'));
$pipeline->await();
