<?php

declare(strict_types=1);

use Flow\FlowFactory;
use Flow\Ip;

require dirname(__DIR__).'/vendor/autoload.php';

$flow = (new FlowFactory())->create(static function () {
    yield static function (array $source): array {
        if (!array_key_exists('raw_label', $source)) {
            return ['state' => 'missing'];
        }

        return ['state' => null === $source['raw_label'] ? 'null' : 'mapped', 'label' => $source['raw_label']];
    };
    yield static function (array $result): void {
        echo json_encode($result, JSON_THROW_ON_ERROR), "\n";
    };
});

foreach ([['raw_label' => 'Rose'], ['raw_label' => null], ['external_label' => 'Gold']] as $source) {
    $flow(new Ip($source));
}
$flow->await();
