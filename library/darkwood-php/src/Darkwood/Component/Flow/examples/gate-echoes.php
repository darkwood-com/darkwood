<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

// One source and one display. The source may replay an old run.
$events = [[0, 'A', 'Open'], [6, 'B', ' OPEN '], [10, 'C', 'open'], [20, 'B', 'OPEN'], [20, 'D', 'Open']];
$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $events): array {
        $runs = [];
        foreach ($events as [$minute, $id, $message]) {
            $runs[$id] ??= [$minute, strtolower(trim($message))];
        }

        return $runs;
    };
    yield static function (array $runs): array {
        $last = $shown = [];
        foreach ($runs as $id => [$minute, $key]) {
            if (isset($last[$key]) && $minute - $last[$key] < 10) {
                continue;
            }
            $last[$key] = $minute;
            $shown[] = $id.' at '.$minute;
        }

        return $shown;
    };
    yield static function (array $shown): void {
        echo implode(', ', $shown).PHP_EOL;
    };
});
$pipeline(new Ip($events));
$pipeline->await();
