<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
$kernel = require __DIR__ . '/kernel.php';
foreach (['/api/articles/8', '/api/articles'] as $path) {
    $request = Request::create('https://api.darkwood.localhost' . $path, 'GET', [], [], [], ['HTTP_ACCEPT' => 'application/json']);
    $response = $kernel->handle($request);
    if (!in_array($response->getStatusCode(), [401, 403], true)) {
        throw new RuntimeException('Unexpected protected route status ' . $response->getStatusCode());
    }
    echo $path . ' ' . $response->getStatusCode() . PHP_EOL;
    $kernel->terminate($request, $response);
}
