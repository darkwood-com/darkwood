<?php

declare(strict_types=1);
use App\Commerce\WalletPreview;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\NativeSessionStorage;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

if (PHP_SAPI !== 'cli-server' || $_SERVER['HTTP_HOST'] !== '127.0.0.1:8791' || $_SERVER['REMOTE_ADDR'] !== '127.0.0.1' || getenv('PORTAL_FAKE_COMMERCE') !== '1') {
    http_response_code(404);
    exit;
}
ini_set('display_errors', '0');
header("Content-Security-Policy: default-src 'none'; style-src 'self' 'unsafe-inline'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
if ($_SERVER['REQUEST_URI'] === '/tokens.css') {
    header('Content-Type: text/css');
    readfile(dirname(__DIR__, 2) . '/vendor/darkwood/darkwood-bundle/assets/styles/tokens.css');
    exit;
}
require __DIR__ . '/bootstrap.php';

$request = Request::createFromGlobals();
$request->setSession(new Session(new NativeSessionStorage(['name' => 'portalDemo', 'cookie_samesite' => 'Strict', 'cookie_httponly' => true, 'use_strict_mode' => true])));
$owner = $db->fetchOne("SELECT uuid FROM darkwood_portal_user WHERE username='fixture-3'");
if (!$owner) {
    throw new RuntimeException('Fixture missing');
}
$twig = new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'), ['strict_variables' => true, 'autoescape' => 'html']);

try {
    (new WalletPreview($db, $ledger, $checkout, $twig))->render($request, $owner, true, '/tokens.css')->send();
} catch (HttpExceptionInterface $e) {
    http_response_code($e->getStatusCode());
}
