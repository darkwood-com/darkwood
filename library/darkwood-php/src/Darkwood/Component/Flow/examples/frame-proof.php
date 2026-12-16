<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $job): array {
        [$name, $input, $width, $saved] = $job;
        $key = hash('sha256', $input."\0".$width);

        return [$name, $key, $saved];
    };
    yield static function (array $proof): void {
        [$name, $key, $saved] = $proof;
        printf("%s %s\n", $name, null === $saved ? 'inspect' : (hash_equals($key, $saved) ? 'keep' : 'render separately'));
    };
});

$last = hash('sha256', 'v1'."\0".'800');
foreach ([['041', 'v1', 800, $last], ['042', 'v2', 800, $last], ['043', 'v1', 400, null]] as $job) {
    $pipeline(new Ip($job));
}
$pipeline->await();
