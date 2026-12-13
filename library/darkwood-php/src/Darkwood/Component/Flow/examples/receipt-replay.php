<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$requests = ['blog:fr', 'blog:fr', 'blog:en', 'blog:de', 'feed:fr'];
$receipts = ['blog:fr' => 'published', 'blog:en' => 'unknown', 'blog:de' => 'rejected'];

$pipeline = (new FlowFactory())->create(static function () use ($receipts) {
    yield static function (array $requests): array {
        return array_unique($requests);
    };
    yield static function (array $keys) use ($receipts): array {
        $plan = [];
        foreach ($keys as $key) {
            $plan[$key] = match ($receipts[$key] ?? 'new') {
                'published' => 'skip',
                'rejected', 'new' => 'send',
                default => 'check',
            };
        }

        return $plan;
    };
    yield static function (array $plan): void {
        foreach ($plan as $key => $action) {
            printf("%s %s\n", $action, $key);
        }
    };
});

$pipeline(new Ip($requests));
$pipeline->await();
