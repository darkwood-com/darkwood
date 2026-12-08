<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__) . '/vendor/autoload.php';

// A single publisher assigns unique sequence numbers to gate operations.
$deliveries = [
    ['sequence' => 3, 'operation' => 'close'],
    ['sequence' => 1, 'operation' => 'open'],
    ['sequence' => 2, 'operation' => 'inspect'],
    ['sequence' => 3, 'operation' => 'close'],
];

$flow = (new FlowFactory())->create(static function () {
    yield static function (array $deliveries): array {
        $bySequence = [];
        foreach ($deliveries as $event) {
            $number = $event['sequence'];
            if (isset($bySequence[$number]) && $bySequence[$number] !== $event['operation']) {
                throw new LogicException(sprintf('Conflicting events at sequence %d.', $number));
            }
            $bySequence[$number] = $event['operation'];
        }

        ksort($bySequence, SORT_NUMERIC);

        return $bySequence;
    };

    yield static function (array $operations): void {
        $open = false;
        foreach ($operations as $sequence => $operation) {
            $open = match ($operation) {
                'open' => true,
                'close' => false,
                'inspect' => $open,
                default => throw new LogicException(sprintf('Unknown gate operation at sequence %d.', $sequence)),
            };

            printf("%d %s → %s\n", $sequence, $operation, $open ? 'open' : 'closed');
        }
    };
});

$flow(new Ip($deliveries));
$flow->await();
