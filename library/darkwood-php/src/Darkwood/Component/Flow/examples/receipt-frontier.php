<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $receipts): array {
        $manifest = [41, 42, 43, 47];
        if (array_diff($receipts, $manifest)) {
            throw new InvalidArgumentException('Unknown sheet');
        }

        return array_values(array_diff($manifest, $receipts));
    };
    yield static function (array $missing): void {
        echo isset($missing[0]) ? "Inspect sheet {$missing[0]}\n" : "Order complete\n";
    };
});

$pipeline(new Ip([43, 41, 43]));
$pipeline(new Ip([43, 41, 42]));
$pipeline(new Ip([43, 41, 42, 47]));
$pipeline->await();
