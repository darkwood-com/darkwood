<?php

declare(strict_types=1);
use Darkwood\Quality\DoctrineProperties;

require_once __DIR__ . '/DoctrineProperties.php';

return [
    'services' => [
        [
            'class' => DoctrineProperties::class,
            'tags' => ['phpstan.properties.readWriteExtension'],
        ],
    ],
];
