<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__) . '/vendor/autoload.php';

// A workshop can record a scan and attach a label in either order.
$station = [
    'start' => ['scan' => 'scanned', 'label' => 'labelled', 'inspect' => 'start'],
    'scanned' => ['label' => 'ready'],
    'labelled' => ['scan' => 'ready'],
    'ready' => ['verify' => 'verified'],
    'verified' => ['seal' => 'sealed'],
    'sealed' => [],
];

$flow = (new FlowFactory())->create(static function () {
    yield static function (array $station): array {
        $depth = ['start' => 0];
        $queue = new SplQueue();
        $queue->enqueue('start');

        while (!$queue->isEmpty()) {
            $state = $queue->dequeue();

            foreach ($station[$state] as $next) {
                if (isset($depth[$next])) {
                    continue;
                }

                $depth[$next] = $depth[$state] + 1;
                $queue->enqueue($next);
            }
        }

        return $depth;
    };

    yield static function (array $depth): void {
        foreach ($depth as $state => $steps) {
            printf("%d %s\n", $steps, $state);
        }
    };
});

$flow(new Ip($station));
$flow->await();
