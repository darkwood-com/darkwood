<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$events = [
    ['id' => 'A3', 'accepted' => false],
    ['id' => 'A3', 'accepted' => true],
    ['id' => 'B7', 'accepted' => true],
    ['id' => 'A3', 'accepted' => true],
];

$flow = (new FlowFactory())->create(static function () {
    yield static function (array $events): array {
        $delivered = [];
        $report = [];

        foreach ($events as $event) {
            $id = $event['id'];
            $status = 'retry';
            if (isset($delivered[$id])) {
                $status = 'duplicate';
            } elseif ($event['accepted']) {
                $delivered[$id] = true;
                $status = 'delivered';
            }
            $report[] = [$id, $status];
        }

        return $report;
    };
    yield static function (array $report): void {
        foreach ($report as [$id, $status]) {
            printf("%s %s\n", $id, $status);
        }
    };
});

$flow(new Ip($events));
$flow->await();
