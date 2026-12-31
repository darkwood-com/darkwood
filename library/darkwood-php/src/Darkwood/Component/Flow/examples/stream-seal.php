<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $events): string {
        $next = 1;
        $sealed = false;
        foreach ($events as $event) {
            if ($sealed || ('end' !== $event && $event !== $next++)) {
                return 'invalid';
            }
            $sealed = 'end' === $event;
        }

        return $sealed ? 'complete' : 'pending';
    };
    yield static function (string $status): void {
        echo $status, PHP_EOL;
    };
});

foreach ([[1, 2, 3], [1, 2, 3, 'end'], [1, 3, 'end'], [1, 'end', 2]] as $events) {
    $pipeline(new Ip($events));
}
$pipeline->await();
