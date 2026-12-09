<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

// Synthetic ground-normalized heights. Null and negative readings are unusable here.
$tiles = [
    'edge' => [0.2, 0.7, 1.4, 2.0, null],
    'interior' => [0.1, 0.3, 3.1, 4.5, 6.2, -0.5],
];

$flow = (new FlowFactory())->create(static function () {
    yield static function (array $heights): array {
        $counts = ['ground' => 0, 'understory' => 0, 'canopy' => 0, 'invalid' => 0];
        foreach ($heights as $height) {
            $layer = match (true) {
                $height === null, !is_finite($height), $height < 0 => 'invalid',
                $height < 0.5 => 'ground',
                $height < 2.0 => 'understory',
                default => 'canopy',
            };
            ++$counts[$layer];
        }

        return $counts;
    };

    yield static function (array $counts): void {
        $valid = array_sum($counts) - $counts['invalid'];
        $canopyShare = $valid === 0 ? 'n/a' : sprintf('%.0f%%', 100 * $counts['canopy'] / $valid);
        printf("ground=%d understory=%d canopy=%d invalid=%d canopy_share=%s\n",
            $counts['ground'], $counts['understory'], $counts['canopy'], $counts['invalid'], $canopyShare);
    };
});

foreach ($tiles as $tile => $heights) {
    printf('%s: ', $tile);
    $flow(new Ip($heights));
    $flow->await();
}
