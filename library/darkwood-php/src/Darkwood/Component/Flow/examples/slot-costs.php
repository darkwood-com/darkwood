<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$prices = ['A' => ['am' => 1, 'pm' => 3], 'B' => ['am' => 2, 'pm' => 9]];
$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $prices): array {
        return [
            'AB' => $prices['A']['am'] + $prices['B']['pm'],
            'BA' => $prices['B']['am'] + $prices['A']['pm'],
        ];
    };
    yield static function (array $orders): array {
        asort($orders, SORT_NUMERIC);

        return $orders;
    };
    yield static function (array $orders): void {
        foreach ($orders as $order => $total) {
            printf("%s: %d credits\n", $order, $total);
        }
    };
});
$pipeline(new Ip($prices));
$pipeline->await();
