<?php

declare(strict_types=1);

ini_set('display_errors', '0');

header('Content-Type: application/json; charset=utf-8');
header('Access-Control-Allow-Origin: *');

function respond(int $status, array $response = []): never
{
    http_response_code($status);
    if ($status !== 204) {
        echo json_encode($response, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE | JSON_UNESCAPED_UNICODE);
    }
    exit;
}

if (parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) !== '/scrape_linkedin') {
    respond(404, ['success' => false, 'error' => 'Unknown route']);
}
if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
    header('Access-Control-Allow-Methods: POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    respond(204);
}
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Allow: POST, OPTIONS');
    respond(405, ['success' => false, 'error' => 'Method not allowed']);
}

$data = json_decode(file_get_contents('php://input'), true);
if (!is_array($data) || !is_string($data['profile_url'] ?? null) || trim($data['profile_url']) === '') {
    respond(400, ['success' => false, 'error' => 'Profile URL is required']);
}
if (!is_string($data['session_cookie'] ?? null) || trim($data['session_cookie']) === '') {
    respond(400, ['success' => false, 'error' => 'LinkedIn session cookie is required']);
}

require dirname(__DIR__) . '/LinkedInScraper.php';

try {
    respond(200, ['success' => true, 'posts' => (new LinkedInScraper())->scrape($data['profile_url'], $data['session_cookie'])]);
} catch (InvalidArgumentException $exception) {
    respond(400, ['success' => false, 'error' => $exception->getMessage()]);
} catch (DomainException $exception) {
    respond(500, ['success' => false, 'error' => $exception->getMessage()]);
} catch (Throwable) {
    respond(500, ['success' => false, 'error' => 'Could not retrieve posts from LinkedIn']);
}
