<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $trace): string {
        $seen = [];
        foreach ($trace as $step => [$desk, $revision]) {
            if (isset($seen[$desk][$revision])) {
                return sprintf('Review %s%d, steps %d to %d', $desk, $revision, $seen[$desk][$revision], $step);
            }
            $seen[$desk][$revision] = $step;
        }

        return 'Distinct states';
    };
    yield static function (string $result): void {
        echo $result."\n";
    };
});

$progress = [['A', 1], ['B', 1], ['A', 2]];
$pipeline(new Ip($progress));
$pipeline(new Ip([...$progress, ['C', 2], ['A', 2]]));
$pipeline->await();
