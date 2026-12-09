<?php

declare(strict_types=1);

ini_set('display_errors', 'stderr');

require __DIR__ . '/LinkedInScraper.php';

$url = getenv('PROFILE_URL');
$email = getenv('LINKEDIN_EMAIL');
$password = getenv('LINKEDIN_PASSWORD');
if (!$url || !$email || !$password) {
    fwrite(STDERR, "Configure PROFILE_URL, LINKEDIN_EMAIL and LINKEDIN_PASSWORD.\n");
    exit(1);
}

try {
    $posts = (new LinkedInScraper())->scrapeWithPassword($url, $email, $password);
    echo json_encode($posts, JSON_THROW_ON_ERROR | JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
} catch (InvalidArgumentException | DomainException $exception) {
    fwrite(STDERR, $exception->getMessage() . "\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "Could not retrieve posts from LinkedIn.\n");
    exit(1);
}
