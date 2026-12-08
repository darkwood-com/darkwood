<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$input = [
    'blocks' => ['ABC', 'DEFGH', 'IJ'],
    'offsets' => [0, 3, 7, 8, 9],
];

$flow = (new FlowFactory())->create(static function () {
    yield static function (array $input): array {
        $size = 0;
        $ends = [];
        foreach ($input['blocks'] as $block) {
            $size += strlen($block);
            $ends[] = $size;
        }

        return $input + ['ends' => $ends];
    };

    yield static function (array $input): void {
        $ends = $input['ends'];
        foreach ($input['offsets'] as $offset) {
            if ($offset < 0 || $offset >= ($ends[array_key_last($ends)] ?? 0)) {
                throw new OutOfBoundsException('Offset outside the available blocks.');
            }

            $low = 0;
            $high = count($ends) - 1;
            while ($low < $high) {
                $mid = intdiv($low + $high, 2);
                if ($ends[$mid] <= $offset) {
                    $low = $mid + 1;
                } else {
                    $high = $mid;
                }
            }

            $localOffset = $offset - ($ends[$low - 1] ?? 0);
            printf("%d: block %d, local offset %d → %s\n", $offset, $low, $localOffset, $input['blocks'][$low][$localOffset]);
        }
    };
});

$flow(new Ip($input));
$flow->await();
