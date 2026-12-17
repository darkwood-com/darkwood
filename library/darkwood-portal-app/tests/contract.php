<?php

declare(strict_types=1);

use App\Library;
use App\Sync;
use Darkwood\Bundle\DarkwoodBundle\Api\PublicReadingClient;
use Symfony\Component\HttpClient\HttpClient;

if (PHP_SAPI !== 'cli') {
    exit(1);
}
require dirname(__DIR__) . '/vendor/autoload.php';
$dir = dirname(__DIR__) . '/var/fixture';
if (!is_file($dir . '/api.sqlite') || (require dirname(__DIR__) . '/config/target.php')[0] !== 'development') {
    throw new RuntimeException('Start the local development API first.');
}
function check(bool $ok, string $test): void
{
    if (!$ok) {
        throw new RuntimeException($test);
    }
    echo 'OK ', $test, PHP_EOL;
}
$origin = 'http://127.0.0.1:18951';
$http = HttpClient::create();
$client = new PublicReadingClient($http, $origin);
foreach (['fr', 'en', 'de'] as $locale) {
    $rows = $client->read('articles', $locale);
    check(count($rows) === 6 && $rows[0]['id'] === '8' && !str_contains(json_encode($rows), 'PRIVATE_SENTINEL'), 'projection ' . $locale);
    check($client->read('articles', $locale, [], '8')[0] === $rows[0], 'detail ' . $locale);
    check(count($client->read('products', $locale)) === 10 && $client->read('products', $locale, [], 'flow')[0]['id'] === 'flow', 'products ' . $locale);
}
foreach (['9', '10', '11'] as $id) {
    check($http->request('GET', $origin . '/api/public/articles/' . $id)->getStatusCode() === 404, 'denied ' . $id);
}
check($client->read('articles', 'fr', ['ids' => '9,10,11']) === [], 'revalidation denies unpublished records');
check(count($client->read('articles', 'de', ['offset' => 6])) === 2, 'second page');
check(count($client->read('articles', 'en', ['tag' => 1])) === 1 && count($client->read('articles', 'fr', ['type' => 'watch'])) === 1, 'filters');
check(count($client->read('products', 'fr', ['category' => 'games'])) === 1, 'category');
check($http->request('GET', $origin . '/api/public/articles?locale=es')->getStatusCode() >= 400, 'unsupported locale');

$_SERVER['NATIVELLA_DATA_DIR'] = $dir . '/check-' . bin2hex(random_bytes(5));
mkdir($_SERVER['NATIVELLA_DATA_DIR'], 0o700);
$store = new Library();
$sync = new Sync($store);
$sync->update('fr', 1);
$store->set('theme', 'sepia');
$store->star('8', true);
$db = new PDO('sqlite:' . $dir . '/api.sqlite');

try {
    $db->exec("INSERT INTO darkwood_portal_article VALUES(12,'2026-03-01','2026-03-01','manual',0)");
    $body = "New text\n" . str_repeat(chr(96), 3) . "darkwood-embed\n" . json_encode(['type' => 'blog-article', 'id' => 10]) . "\n" . str_repeat(chr(96), 3);
    $db->prepare("INSERT INTO darkwood_portal_article_translation VALUES(12,'fr','New',?,'example-12',1,'forest.webp','2026-03-01','PRIVATE_SENTINEL')")->execute([$body]);
    $sync->update('fr', 1);
    $item = $store->edition('fr')['articles'][12];
    check($item['title'] === 'New' && !$item['related'] && !str_contains($item['content'], 'blog-article'), 'new story without private relation');
    check(!empty($store->image($item['files'][$item['cover']])['bytes']), 'cached image');
    $db->exec("UPDATE darkwood_portal_article_translation SET title='Edited',updated='2026-04-01' WHERE article_id=12");
    $sync->update('fr', 1);
    check((new Library())->edition('fr')['articles'][12]['title'] === 'Edited', 'edit persisted');
    $db->exec('UPDATE darkwood_portal_article_translation SET active=0 WHERE article_id=12');
    $sync->update('fr', 2);
    check(!isset($store->edition('fr')['articles'][12]), 'withdrawal outside current page');
    $store->clear();
    check(!$store->edition('fr')['articles'] && $store->preference('theme', '') === 'sepia' && $store->stars() === ['8'], 'settings and stars survive purge');
} finally {
    $db->exec('DELETE FROM darkwood_portal_article_translation WHERE article_id=12; DELETE FROM darkwood_portal_article WHERE id=12');
}
