<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $events): array {
        $counts = array_count_values($events);

        return array_map(static function (string $name) use ($counts): string {
            return $name.' '.match ($counts[$name] ?? 0) {
                0 => 'missing',
                1 => 'observed',
                default => 'repeated',
            };
        }, ['login', 'export', 'refund']);
    };
    yield static function (array $report): void {
        echo implode("\n", $report)."\n";
    };
});

$pipeline(new Ip(['login', 'export', 'export']));
$pipeline->await();
