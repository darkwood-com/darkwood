<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $phrases): array {
        $sizes = [0];
        foreach ($phrases as $bytes) {
            if (!is_int($bytes) || $bytes < 1 || $bytes > 15000000) {
                throw new InvalidArgumentException('Check phrase size');
            }
            $i = count($sizes) - 1;
            if ($sizes[$i] + $bytes > 15000000) {
                $sizes[] = $bytes;
            } else {
                $sizes[$i] += $bytes;
            }
        }

        return $sizes;
    };
    yield static function (array $parts): void {
        foreach ($parts as $i => $size) {
            printf("Part %d · %d bytes left\n", $i + 1, 15000000 - $size);
        }
    };
});

$pipeline(new Ip([7000000, 8000000, 6000000]));
$pipeline->await();
