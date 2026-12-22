<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $moves): array {
        $stack = '57862143';
        $log = [];
        foreach ($moves as $k) {
            if (!is_int($k) || $k < 2 || $k > strlen($stack)) {
                throw new InvalidArgumentException('Choose between two and eight boxes.');
            }
            $stack = strrev(substr($stack, 0, $k)).substr($stack, $k);
            $log[] = ['kg' => $k, 'stack' => $stack];
        }
        return $log;
    };
    yield static function (array $log): array {
        return [count($log), array_sum(array_column($log, 'kg')), end($log)['stack'] ?? '57862143'];
    };
    yield static function (array $report): void {
        printf("%d flips, %d kg, final stack %s\n", ...$report);
    };
});

foreach ([[6, 8, 6, 3, 2, 8], [4, 3, 2, 8, 2, 4, 2]] as $moves) {
    $pipeline(new Ip($moves));
}
$pipeline->await();
