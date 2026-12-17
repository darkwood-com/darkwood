<?php

declare(strict_types=1);

use Symfony\Component\HttpFoundation\Request;

if (PHP_SAPI === 'cli-server' && $_SERVER['REMOTE_ADDR'] === '127.0.0.1' && $_SERVER['REQUEST_METHOD'] === 'GET' && $_SERVER['REQUEST_URI'] === '/media/articles/forest.webp') {
    header('Content-Type: image/webp');
    readfile(dirname(__DIR__) . '/public/shared/darkwood.webp');
    exit;
}
// The fixture server accepts only loopback GETs to the four public operations.
if (PHP_SAPI !== 'cli-server' || $_SERVER['REMOTE_ADDR'] !== '127.0.0.1' || $_SERVER['REQUEST_METHOD'] !== 'GET'
    || !preg_match('~^/api/public/(articles|products)(/[a-z0-9-]+)?$~D', explode('?', $_SERVER['REQUEST_URI'])[0])) {
    http_response_code(404);
    exit;
}
$kernel = require __DIR__ . '/kernel.php';
$request = Request::createFromGlobals();
$response = $kernel->handle($request);
$response->send();
$kernel->terminate($request, $response);
