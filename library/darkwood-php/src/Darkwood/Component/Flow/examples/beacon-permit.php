<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$pipeline = (new FlowFactory())->create(static function () {
    yield static function (array $requests): array {
        $scope = ['scribe' => ['read', 'draft'], 'keeper' => ['light']];
        return array_map(static fn (array $r): array => [
            ...$r, in_array($r[1], $scope[$r[0]] ?? [], true),
        ], $requests);
    };
    yield static function (array $results): void {
        foreach ($results as [$role, $action, $ok]) {
            printf("%s %s %s\n", $role, $action, $ok ? 'ALLOW' : 'DENY');
        }
    };
});

$pipeline(new Ip([['scribe', 'draft'], ['scribe', 'light'], ['keeper', 'light'], ['guest', 'read']]));
$pipeline->await();
