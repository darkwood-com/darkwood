<?php

declare(strict_types=1);
use App\Commerce\ImportCatalog;
use App\Kernel;

if (PHP_SAPI !== 'cli' || !getenv('PORTAL_IMPORT_DATABASE')) {
    throw new LogicException('Explicit CLI import target required');
}
require dirname(__DIR__, 2) . '/vendor/autoload.php';
$kernel = new Kernel('prod', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
if ($db->fetchOne('SELECT current_database()') !== getenv('PORTAL_IMPORT_DATABASE')) {
    throw new LogicException('Unexpected import target');
}
$opts = getopt('', ['apply', 'batch:', 'stop:', 'map:']);
$data = json_decode(stream_get_contents(STDIN), true, 512, JSON_THROW_ON_ERROR);
$items = [];
$ids = [];
if (array_diff_key($data['counts'], $data['tables']) || !isset($data['tables']['sylius_channel_pricing'],$data['tables']['sylius_product'],$data['tables']['sylius_product_variant'])) {
    throw new RuntimeException('Incomplete snapshot');
}
$seen = [];
$relations = 0;
foreach ($data['tables'] as $t => $rows) {
    if (count($rows) !== $data['counts'][$t]) {
        throw new RuntimeException("Volume: {$t}");
    }
    foreach ($rows as $r) {
        ksort($r);
        $json = json_encode($r, JSON_THROW_ON_ERROR);
        $key = (string) ($r['id'] ?? hash('sha256', $json));
        if (isset($ids[$t][$key])) {
            throw new RuntimeException("Duplicate: {$t}");
        }
        $ids[$t][$key] = $r;
        $items[] = [$t, $key, $json, hash('sha256', $json)];
    }
}
foreach ($data['links'] as [$t,$key,$target]) {
    foreach ($ids[$t] ?? [] as $r) {
        if (!array_key_exists($key, $r)) {
            throw new RuntimeException("Missing: {$t}.{$key}");
        }
        if (null === $r[$key]) {
            continue;
        }
        if (!isset($ids[$target][$r[$key]])) {
            throw new RuntimeException("Broken: {$t}.{$key}");
        }
        $relations++;
    }
}
$offers = [];
foreach ($ids['sylius_channel_pricing'] as $p) {
    $v = $ids['sylius_product_variant'][$p['product_variant_id']];
    $c = $ids['sylius_channel'][$p['channel_id']];
    $product = $ids['sylius_product'][$v['product_id']];
    $key = $v['id'] . ':' . $c['id'];
    if (isset($seen[$key])) {
        throw new RuntimeException('Duplicate offer');
    }
    $seen[$key] = true;
    $offers[] = ['product' => $product['code'] ?? 'P' . $v['product_id'], 'variant' => $v['code'] ?? 'V' . $v['id'], 'channel' => $c['code'] ?? 'C' . $c['id'], 'currency' => $data['currencies'][$c['base_currency_id']], 'price' => $p['price']];
}
$map = isset($opts['map']) ? json_decode(file_get_contents($opts['map']), true, 512, JSON_THROW_ON_ERROR) : [];
if (count(array_unique($map)) !== count($map) || count($map) !== $data['customers']) {
    throw new RuntimeException('Ambiguous identity');
}
foreach ($map as $legacy => $uuid) {
    if (!is_int($legacy) || $legacy <= 0 || !is_string($uuid) || !preg_match('/^[a-f0-9]{8}(?:-[a-f0-9]{4}){3}-[a-f0-9]{12}$/D', $uuid)) {
        throw new RuntimeException('Invalid identity key');
    }
}
$apply = isset($opts['apply']);
$written = 0;
$matched = 0;
$i = 0;
if (!$apply) {
    $db->beginTransaction();
}

try {
    foreach (array_chunk($items, max(1, (int) ($opts['batch'] ?? 250))) as $batch) {
        $written += $db->transactional(static function ($db) use ($batch) {
            $n = 0;
            foreach ($batch as $row) {
                $n += $db->executeStatement('INSERT INTO darkwood_portal_commerce_record(origin,legacy_key,payload,checksum,created) VALUES(?,?,?,?,now()) ON CONFLICT DO NOTHING', $row);
                if (!$db->fetchOne('SELECT 1 FROM darkwood_portal_commerce_record WHERE origin=? AND legacy_key=? AND payload=?::jsonb AND checksum=?', $row)) {
                    throw new RuntimeException('Snapshot conflict');
                }
            }

            return $n;
        });
        if (++$i === (int) ($opts['stop'] ?? 0)) {
            throw new RuntimeException('Controlled interruption');
        }
    }
    $db->transactional(static function ($db) use ($ids, &$written): void {
        $labels = $media = [];
        foreach ($ids['sylius_product_translation'] as $label) {
            if (isset($label['locale'],$label['name'])) {
                $labels[$label['translatable_id']][$label['locale']] = array_intersect_key($label, array_flip(['name', 'slug', 'description', 'short_description']));
            }
        }
        foreach ($ids['sylius_product_image'] as $file) {
            $media[$file['owner_id']][] = $file['id'];
        }
        foreach ($ids['sylius_product'] as $id => $p) {
            $images = $media[$id] ?? [];
            sort($images);
            $values = [$p['code'] ?? 'P' . $id, json_encode($labels[$id] ?? [], JSON_THROW_ON_ERROR), json_encode($images, JSON_THROW_ON_ERROR)];
            $written += $db->executeStatement('INSERT INTO darkwood_portal_commerce_product(code,enabled,translations_json,media) VALUES(?,false,?,?) ON CONFLICT DO NOTHING', $values);
            if (!$db->fetchOne('SELECT 1 FROM darkwood_portal_commerce_product WHERE code=? AND translations_json::jsonb=?::jsonb AND media::jsonb=?::jsonb', $values)) {
                throw new RuntimeException('Product conflict');
            }
        }
    });
    $written += (new ImportCatalog($db))->import($offers);
    $db->transactional(static function ($db) use ($map, &$written, &$matched): void {
        foreach ($map as $legacy => $uuid) {
            if ($db->fetchOne('SELECT count(*) FROM darkwood_portal_user WHERE uuid=?', [$uuid]) !== 1) {
                throw new RuntimeException('Identity not unique in Portal');
            }
            $written += $db->executeStatement('INSERT INTO darkwood_portal_commerce_customer(owner,legacy_key,created) VALUES(?,?,now()) ON CONFLICT DO NOTHING', [$uuid, $legacy]);
            if (!$db->fetchOne('SELECT 1 FROM darkwood_portal_commerce_customer WHERE owner=? AND legacy_key=?', [$uuid, $legacy])) {
                throw new RuntimeException('Identity conflict');
            }
            $matched++;
        }
    });
    echo json_encode(['apply' => $apply, 'records' => count($items), 'links' => $relations, 'offers' => count($offers), 'unmatched' => $data['customers'] - $matched, 'insertions' => $written]) . PHP_EOL;
} finally {
    if (!$apply) {
        $db->rollBack();
    }
}
