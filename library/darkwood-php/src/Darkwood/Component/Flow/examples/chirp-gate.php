<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $clips): array {
        return array_map(static function (string $prefix): string {
            $matches = array_filter(['321', '132', '123', '122'], static fn (string $call): bool => str_starts_with($call, $prefix));

            return match (count($matches)) {
                0 => 'review',
                1 => 'stop at '.reset($matches),
                default => 'listen again',
            };
        }, $clips);
    };
    yield static function (array $decisions): void {
        foreach ($decisions as $index => $decision) {
            printf("%d %s\n", $index + 1, $decision);
        }
    };
});

$pipeline(new Ip(['3', '12', '122', '9']));
$pipeline->await();
