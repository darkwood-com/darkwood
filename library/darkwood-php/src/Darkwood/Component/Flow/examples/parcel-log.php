<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (string $code): array {
        static $sent = [];
        $action = isset($sent[$code]) ? 'receipt' : 'ship';
        $sent[$code] = true;

        return [$code, $action];
    };
    yield static function (array $decision): void {
        echo sprintf("%s %s\n", ...$decision);
    };
});

foreach (['P9', 'P9', 'Q3'] as $label) {
    $pipeline(new Ip($label));
}
$pipeline->await();
