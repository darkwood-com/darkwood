<?php

declare(strict_types=1);
require __DIR__ . '/bootstrap.php';
foreach (['Découverte' => 500, 'Standard' => 1000, 'Plus' => 2500, 'Pro' => 5000, 'Premium' => 10000] as $sku => $units) {
    $db->executeStatement('INSERT INTO darkwood_portal_credit_package VALUES(?,?,?,true) ON CONFLICT DO NOTHING', [$sku, $units, $units]);
}

$db->executeStatement("UPDATE darkwood_portal_commerce_product SET enabled=true WHERE code='credit' AND NOT enabled");
