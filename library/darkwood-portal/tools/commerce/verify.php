<?php

declare(strict_types=1);
use App\Commerce\WalletPreview;
use Doctrine\DBAL\Exception;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;

require __DIR__ . '/seed.php';
if (isset($argv[1])) {
    try {
        $ledger->post($argv[1], $argv[2], 'consume', 80);
    } catch (DomainException $e) {
        if ($e->getMessage() !== 'Insufficient credits') {
            throw $e;
        }
    }
    exit;
}
function check(bool $ok, string $label): void
{
    if (!$ok) {
        throw new RuntimeException($label);
    }
    echo "OK {$label}\n";
}
function reject(callable $fn): bool
{
    try {
        $fn();
    } catch (DomainException) {
        return true;
    }

    return false;
}
$id = bin2hex(random_bytes(12));
$balance = static fn () => $ledger->balance($id)['available'];
foreach (['refused', 'cancelled', 'paid'] as $s) {
    $checkout->order($id, 'Découverte', $id . $s);
    $checkout->receive($id . $s, $id . $s, $s, 500);
    check($balance() === 0, 'no grant before processing ' . $s);
    $checkout->process($id . $s);
}
$n = $id . 'paid';
$checkout->receive($n, $n, 'paid', 500);
$checkout->receive($n . '2', $n, 'paid', 500);
$checkout->process($n . '2');
check(!$checkout->process($n) && $balance() === 500, 'replay, second event same payment');
check(reject(static fn () => $checkout->receive($n, $n, 'paid', 400)), 'event collision');
$ledger->post($id, $id . 'p', 'grant', 90, bucket: 'promo');
check($balance() === 500, 'promotional isolation');
foreach (['release', 'confirm', 'expire'] as $s) {
    $r = $id . $s;
    $ledger->post($id, $r, 'reserve', 50, null, time() + ($s === 'expire' ? 2 : 60));
    check($ledger->balance($id)['reserved'] === 50, 'hold ' . $s);
    if ($s === 'expire') {
        sleep(3);
        $ledger->expire();
    } else {
        $ledger->post($id, $r . 'x', $s, 50, $r);
    }
    check($ledger->balance($id)['reserved'] === 0 && reject(static fn () => $ledger->post($id, $r . 'y', 'confirm', 50, $r)), 'single settlement ' . $s);
}
$checkout->receive($id . 'half', $n, 'refund', 250);
$checkout->process($id . 'half');
check($balance() === 200, 'partial reversal');
$checkout->receive($id . 'full', $n, 'refund', 500);
check(reject(static fn () => $checkout->process($id . 'full')) && $balance() === 200, 'spent credits manual review');
$ledger->post($id, $id . 'restore', 'restore', 50, $id . 'confirmx');
check($checkout->process($id . 'full') && $balance() === 0, 'recovery full reversal');
$x = $id . 'late';
$checkout->order($id, 'Standard', $x);
$checkout->receive($x, $x, 'refund', 1000);
check(!$checkout->process($x), 'early refund pending');
$checkout->receive($x . 'ok', $x, 'paid', 1000);
$checkout->process($x . 'ok');
$checkout->process($x);
check($balance() === 0, 'out of order recovered');
check(reject(static fn () => $ledger->post($id, $id, 'increase', 100)), 'admin justification');
$ledger->post($id, $id, 'increase', 100, null, null, 'demo-admin', 'test');
$jobs = [];
foreach (range(1, 8) as $i) {
    $jobs[] = proc_open([PHP_BINARY, '-d', 'apc.enable_cli=1', __FILE__, $id, $id . '-' . $i], [], $pipes);
}
foreach ($jobs as $job) {
    if (proc_close($job) !== 0) {
        throw new RuntimeException('worker failed');
    }
}
check($balance() === 20, '8 processes one debit');

try {
    $db->executeStatement('DELETE FROM darkwood_portal_credit_movement WHERE reference=?', [$id]);

    throw new RuntimeException('mutable');
} catch (Exception $e) {
    check(str_contains($e->getMessage(), 'Immutable ledger'), 'immutable');
}

$session = new Session(new MockArraySessionStorage());
$preview = new WalletPreview($db, $ledger, $checkout, new Environment(new FilesystemLoader(dirname(__DIR__, 2) . '/templates'), ['strict_variables' => true]));
$view = static function (array $params = []) use ($preview, $session, $id) {
    $request = Request::create('/account/credits', $params ? 'POST' : 'GET', $params);
    $request->setSession($session);

    return $preview->render($request, $id, false, '/tokens.css');
};
check(!str_contains($view()->getContent(), 'value="staff"'), 'no admin action for user');
$key = 'commerce:' . $id;
$view(['op' => 'staff', 'csrf' => $session->get($key)['csrf']]);
check(!($session->get($key)['staff'] ?? false), 'forged staff denied');
$view();
$view(['op' => 'adjust', 'units' => 100, 'reason' => 'fake', 'csrf' => $session->get($key)['csrf']]);
check($balance() === 20, 'forged credit denied');
putenv('PORTAL_FAKE_COMMERCE=0');

try {
    $view();

    throw new RuntimeException('Gate failed');
} catch (NotFoundHttpException) {
    check(true, 'disabled by default');
}
