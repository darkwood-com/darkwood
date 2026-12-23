<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $lengths): array {
        if (!$lengths || count($lengths) % 2 || array_filter($lengths, static fn ($n) => !is_int($n) || $n < 1)) {
            throw new InvalidArgumentException('Expected pairs of positive lengths.');
        }

        return array_map(static fn (array $pair): int => abs($pair[0] - $pair[1]), array_chunk($lengths, 2));
    };
    yield static function (array $gaps): void {
        echo implode(' + ', $gaps).' = '.array_sum($gaps)." padding slots\n";
    };
});

$pipeline(new Ip([2, 9, 3, 8]));
$pipeline(new Ip([2, 3, 8, 9]));
$pipeline->await();
