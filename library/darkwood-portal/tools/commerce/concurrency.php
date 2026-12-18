<?php

declare(strict_types=1);
use App\Commerce\CommerceAudit;
use App\Commerce\SimulatedCheckout;

require __DIR__ . '/bootstrap.php';
if (isset($argv[1])) {
    [$script,$id,$op,$i] = $argv;

    try {
        $ledger->post($id, $id . '-' . $i, $op, 80, $op === 'reserve' ? null : $id . '-hold', $op === 'reserve' ? time() + 300 : null);
    } catch (DomainException) {
        exit(2);
    }
    exit;
}
function race(string $id, array $ops): void
{
    $jobs = [];
    foreach ($ops as $i => $op) {
        $jobs[] = proc_open([PHP_BINARY, '-d', 'apc.enable_cli=1', __FILE__, $id, $op, $i], [], $pipes);
    }
    $counts = array_count_values(array_map(proc_close(...), $jobs));
    if (($counts[0] ?? 0) !== 1 || ($counts[2] ?? 0) !== count($ops) - 1) {
        throw new RuntimeException('Unexpected settlement');
    }
}
$a = bin2hex(random_bytes(12));
$ledger->post($a, $a, 'grant', 100);
race($a, array_fill(0, 8, 'reserve'));
if ($ledger->balance($a) !== ['available' => 20, 'reserved' => 80]) {
    throw new RuntimeException('Overspend');
}
echo "OK concurrent holds\n";
$b = bin2hex(random_bytes(12));
$ledger->post($b, $b, 'grant', 80);
$ledger->post($b, $b . '-hold', 'reserve', 80, null, time() + 300);
race($b, ['confirm', 'release']);
if ($ledger->balance($b)['reserved'] !== 0) {
    throw new RuntimeException('Stale hold');
}
echo "OK release vs confirmation\n";
$n = $b . '-order';
$checkout->order($b, 'Standard', $n);
$before = $ledger->balance($b)['available'];
$checkout->receive($n, $n, 'paid', 1000);
unset($checkout);
$retry = new SimulatedCheckout($db, $ledger);
$retry->recover();
$retry->recover();
if ($ledger->balance($b)['available'] !== $before + 1000) {
    throw new RuntimeException('Recovery mismatch');
}
echo "OK replay after restart\n";
$db->beginTransaction();

try {
    $db->executeStatement('UPDATE darkwood_portal_commerce_payment SET amount=amount+1 WHERE order_number=?', [$n]);
    if ((new CommerceAudit($db))->inspect()['payment_errors'] < 1) {
        throw new RuntimeException('Mismatch missed');
    }
    echo "OK audit detects mismatch\n";
} finally {
    $db->rollBack();
}
