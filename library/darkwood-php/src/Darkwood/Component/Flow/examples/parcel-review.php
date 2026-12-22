<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $pair): array {
        [$approved, $outgoing] = $pair;
        $changed = [];
        foreach (array_unique(array_merge(array_keys($approved), array_keys($outgoing))) as $key) {
            if (!isset($approved[$key], $outgoing[$key]) || $approved[$key] !== $outgoing[$key]) {
                $changed[] = $key;
            }
        }

        return $changed;
    };
    yield static function (array $changed): void {
        echo $changed ? 'Review '.implode(', ', $changed)."\n" : "Unchanged\n";
    };
});

$label = ['venue' => 'North', 'copies' => 80];
$pipeline(new Ip([$label, ['venue' => 'South', 'copies' => 80]]));
$pipeline->await();
