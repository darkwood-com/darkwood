<?php

declare(strict_types=1);
use App\Commerce\CreditLedger;
use App\Commerce\SimulatedCheckout;
use App\Kernel;

require dirname(__DIR__, 2) . '/vendor/autoload.php';
require __DIR__ . '/SimulatedCheckout.php';
require __DIR__ . '/WalletPreview.php';
if (getenv('PORTAL_FAKE_COMMERCE') !== '1' || !preg_match('~^postgresql://[^/]*@127[.]0[.]0[.]1:\d+/(?:portal_demo|p3_demo)(\?|$)~D', (string) getenv('DATABASE_URL'))) {
    throw new LogicException('Local demo only');
}
$kernel = new Kernel('prod', false);
$kernel->boot();
$db = $kernel->getContainer()->get('doctrine')->getConnection();
if (!in_array($db->fetchOne('SELECT current_database()'), ['portal_demo', 'p3_demo'], true)) {
    throw new LogicException('Unexpected database');
}
$ledger = new CreditLedger($db);
$checkout = new SimulatedCheckout($db, $ledger);
