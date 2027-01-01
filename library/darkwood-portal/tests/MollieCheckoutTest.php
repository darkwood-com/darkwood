<?php

declare(strict_types=1);

namespace App\Tests;

use App\Album\GameCredits;
use App\Commerce\ArticleRights;
use App\Commerce\ContractNotices;
use App\Commerce\CreditLedger;
use App\Commerce\DarkPlans;
use App\Commerce\MollieApi;
use App\Commerce\MollieCheckout;
use App\Commerce\Payments;
use App\Controller\User\CheckoutController;
use DateTimeImmutable;
use Doctrine\DBAL\DriverManager;
use Doctrine\DBAL\Tools\DsnParser;
use DomainException;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Mailer\MailerInterface;
use Symfony\Component\Mime\Email;
use Twig\Environment;
use Twig\Loader\FilesystemLoader;
use Twig\TwigFunction;

use function strlen;

#[CoversClass(MollieCheckout::class)]
#[CoversClass(MollieApi::class)]
final class MollieCheckoutTest extends TestCase
{
    public function testIsolationAndPriceBinding(): void
    {
        $http = new MockHttpClient();
        $key = 'test_' . str_repeat('x', 30);
        self::assertNull(new MollieApi($http, 'prod', $key)->mode());
        self::assertNull(new MollieApi($http, 'dev', str_replace('test_', 'live_', $key))->mode());
        self::assertSame('test', new MollieApi($http, 'test', $key)->mode());
        foreach (DarkPlans::all() as $plan) {
            $order = ['ref' => 'ref', 'customer' => 'cst_example', 'cents' => $plan['cents'], 'environment' => 'test'];
            $payment = ['mode' => 'test', 'metadata' => ['order' => 'ref'], 'amount' => MollieApi::amount($plan['cents']), 'customerId' => 'cst_example'];
            self::assertTrue(MollieApi::matches($payment, $order));
            foreach ([['mode' => 'live'], ['metadata' => ['order' => 'other']], ['customerId' => 'cst_other'], ['amount' => MollieApi::amount(1)], ['amount' => ['currency' => 'USD', 'value' => $payment['amount']['value']]]] as $wrong) {
                self::assertFalse(MollieApi::matches($wrong + $payment, $order));
            }
        }
        $this->expectException(DomainException::class);
        MollieApi::checkout(['_links' => ['checkout' => ['href' => 'https://www.mollie.com.example.org/']]]);
    }

    public function testReversalAmounts(): void
    {
        self::assertSame(0, MollieApi::reversalCents(null));
        self::assertSame(0, MollieApi::reversalCents(MollieApi::amount(0)));
        self::assertSame(1199, MollieApi::reversalCents(MollieApi::amount(1199)));
        foreach ([false, [], ['currency' => 'USD', 'value' => '0.00'], ['currency' => 'EUR', 'value' => '-1.00'], ['currency' => 'EUR', 'value' => '1.001'], ['currency' => 'EUR', 'value' => 1.00]] as $invalid) {
            try {
                MollieApi::reversalCents($invalid);
                self::fail('Invalid reversal accepted');
            } catch (DomainException $e) {
                self::assertSame('Invalid reversal amount', $e->getMessage());
            }
        }
    }

    public function testDeclarationNames(): void
    {
        self::assertTrue(ContractNotices::validName('Zoé Le Gall'));
        self::assertFalse(ContractNotices::validName(' '));
        self::assertFalse(ContractNotices::validName("Nom\nAutre déclaration"));
        self::assertFalse(ContractNotices::validName(str_repeat('x', 151)));
    }

    public function testLiveSalesRequireApprovalAndDelivery(): void
    {
        $env = $_ENV;
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $ledger = new CreditLedger($db);
        $game = new GameCredits($db, $ledger);
        $api = new MollieApi(new MockHttpClient(), 'prod', 'live_' . str_repeat('x', 30));
        $checkout = new MollieCheckout($db, $game, new Payments($db, $game, $ledger), $api, 'https://darkwood.test');

        try {
            $_ENV['PORTAL_DARKS_ARTICLE_PRICE'] = '30';
            $flags = ['ARTICLES', 'MOLLIE', 'MOLLIE_APPROVED', 'AUTOMATIC'];
            foreach ($flags as $flag) {
                $_ENV['PORTAL_DARKS_' . $flag] = '1';
            }
            self::assertTrue($checkout->available());
            foreach ($flags as $flag) {
                $_ENV['PORTAL_DARKS_' . $flag] = '0';
                self::assertFalse($checkout->available(), $flag);
                $_ENV['PORTAL_DARKS_' . $flag] = '1';
            }
        } finally {
            $_ENV = $env;
        }
    }

    public function testPaidPeriodAfterCancellationInShop(): void
    {
        $twig = new Environment(new FilesystemLoader(__DIR__ . '/../templates'), ['strict_variables' => true]);
        $twig->addFunction(new TwigFunction('path', static fn (string $route): string => '/' . $route));
        $twig->addFunction(new TwigFunction('csrf_token', static fn (): string => 'token'));
        $context = [
            'app' => new class {
                public string $environment = 'prod';

                public function flashes(string $key): array
                {
                    return [];
                }
            },
            'headings' => [['FR', 'EN', 'DE'], ['FR', 'EN', 'DE']],
            'articles' => true, 'articlePrice' => 30, 'accepting' => true, 'monthly' => true, 'topups' => true,
            'catalog' => DarkPlans::all(), 'version' => DarkPlans::VERSION, 'nonce' => 'example',
        ];
        foreach (['Renouvellement arrêté', 'Renewal stopped', 'Verlängerung beendet'] as $n => $label) {
            $contract = ['state' => 'canceled', 'subscription' => 'sub_demo', 'plan' => 150, 'deadline' => '2027-01-31T00:00:00Z'];
            $html = $twig->render('commerce/offers.html.twig', ['n' => $n, 'contract' => $contract, 'subscriptionProvider' => 'mollie'] + $context);
            self::assertStringContainsString($label, $html);
            self::assertStringContainsString('2027-01-31 00:00 UTC', $html);
            self::assertStringNotContainsString('bonzai.pro', $html);
            self::assertStringNotContainsString('darks_notice', $html);
            self::assertSame(5, substr_count($html, '/darks_checkout'));
            $legacy = $twig->render('commerce/offers.html.twig', ['n' => $n, 'contract' => [], 'subscriptionProvider' => 'bonzai'] + $context);
            self::assertStringContainsString('bonzai.pro', $legacy);
            $expired = $twig->render('commerce/offers.html.twig', ['n' => $n, 'contract' => [], 'subscriptionProvider' => false] + $context);
            self::assertSame(8, substr_count($expired, '/darks_checkout'));
            self::assertStringContainsString('26 ◈', $expired);
            foreach (DarkPlans::all() as $units => $plan) {
                $order = ['plan' => $units, 'monthly' => (int) $plan['monthly'], 'cents' => $plan['cents'], 'state' => 'paid', 'receipt' => null, 'ref' => 'pending'];
                $args = ['n' => $n, 'contract' => [], 'subscriptionProvider' => false] + $context;
                $pending = $twig->render('commerce/offers.html.twig', ['checkoutOrder' => $order] + $args);
                $confirmed = ['Paiement confirmé.', 'Payment confirmed.', 'Zahlung bestätigt.'][$n];
                self::assertStringNotContainsString($confirmed, $pending);
                $order['receipt'] = 'paid';
                $success = $twig->render('commerce/offers.html.twig', ['checkoutOrder' => $order] + $args);
                self::assertSame(1, substr_count($success, $confirmed));
                self::assertStringContainsString($confirmed, explode('</section>', $success)[(int) $plan['monthly']]);
                $order['receipt'] = 'refunded';
                self::assertStringNotContainsString($confirmed, $twig->render('commerce/offers.html.twig', ['checkoutOrder' => $order] + $args));
            }
        }
    }

    public function testPostgresCheckout(): void
    {
        $url = getenv('DARKS_TEST_DB');
        if (!$url) {
            self::markTestSkipped('Requires a migrated, isolated PostgreSQL fixture with an eligible user and Creator article');
        }
        $db = DriverManager::getConnection(new DsnParser(['postgresql' => 'pdo_pgsql'])->parse($url));
        self::assertStringEndsWith('_receipts', $db->fetchOne('SELECT current_database()'));
        $uid = $db->fetchOne('SELECT uuid FROM darkwood_portal_user WHERE uuid NOT IN (SELECT owner FROM darkwood_portal_credit_movement) AND enabled AND (is_verified OR NOT email_verification_required) LIMIT 1');
        self::assertIsString($uid);
        $ledger = new CreditLedger($db);
        $game = new GameCredits($db, $ledger);
        $payments = new Payments($db, $game, $ledger);
        $rights = new ArticleRights($db, $ledger, $game, $payments);
        $env = $_ENV;

        try {
            foreach (['MOLLIE', 'TOPUPS', 'MONTHLY', 'ARTICLES'] as $name) {
                $_ENV['PORTAL_DARKS_' . $name] = '1';
            }
            $_ENV['PORTAL_DARKS_ARTICLE_PRICE'] = '30';
            foreach (DarkPlans::all() as $units => $plan) {
                $db->beginTransaction();

                try {
                    $ref = bin2hex(random_bytes(16));
                    $payment = [];
                    $contract = [];
                    $created = 0;
                    $failCancel = true;
                    $client = new MockHttpClient(static function (string $method, string $url, array $options) use (&$payment, &$contract, &$created, &$failCancel, $ref): JsonMockResponse {
                        $path = substr($url, strlen('https://api.mollie.com/v2/'));
                        if ($method === 'POST') {
                            self::assertArrayHasKey('idempotency-key', $options['normalized_headers']);
                            $payload = json_decode($options['body'], true, flags: JSON_THROW_ON_ERROR);
                            if ($path === 'customers') {
                                return new JsonMockResponse(['id' => 'cst_demo']);
                            }
                            self::assertSame($ref, $payload['metadata']['order']);
                            if ($path === 'payments') {
                                $created++;
                                $payment = $payload + ['status' => 'open', 'id' => 'tr_demo', 'mode' => 'test', '_links' => ['checkout' => ['href' => 'https://www.mollie.com/checkout/demo']]];

                                return new JsonMockResponse($payment);
                            }
                            self::assertSame('customers/cst_demo/subscriptions', $path);
                            $contract = $payload + ['id' => 'sub_demo', 'status' => 'active', 'nextPaymentDate' => $payload['startDate']];

                            if ($payload['amount']['value'] === '3.99') {
                                throw new DomainException('Lost response');
                            }

                            return new JsonMockResponse($contract);
                        }
                        if ($path === 'customers/cst_demo/subscriptions') {
                            return new JsonMockResponse(['_embedded' => ['subscriptions' => [$contract]]]);
                        }
                        if (str_starts_with($path, 'payments/')) {
                            return new JsonMockResponse($payment);
                        }
                        self::assertSame('customers/cst_demo/subscriptions/sub_demo', $path);
                        if ($method === 'DELETE') {
                            $contract['status'] = 'canceled';
                            if ($failCancel) {
                                $failCancel = false;

                                throw new DomainException('Cancellation response lost');
                            }
                        }

                        return new JsonMockResponse($contract);
                    });
                    $checkout = new MollieCheckout($db, $game, $payments, new MollieApi($client, 'test', 'test_' . str_repeat('x', 30)), 'https://darkwood.test');
                    $outbox = [];
                    $mailer = $this->createMock(MailerInterface::class);
                    $mailer->expects(self::atLeastOnce())->method('send')->willReturnCallback(static function (Email $mail) use (&$outbox): void {
                        if ($outbox === []) {
                            $outbox[] = 'failed';

                            throw new DomainException('Transport failure');
                        }
                        $outbox[] = $mail->getTextBody();
                    });
                    $notices = new ContractNotices($db, $checkout, new Environment(new FilesystemLoader(__DIR__ . '/../templates'), ['strict_variables' => true]), $mailer);
                    self::assertSame([], $notices->details($uid, $ref, 'withdraw'));
                    $controller = new CheckoutController();
                    $notification = Request::create('/webhooks/mollie/' . $ref, 'POST', ['id' => 'tr_demo']);
                    $_ENV['PORTAL_DARKS_AUTOMATIC'] = '0';
                    self::assertFalse($checkout->available());
                    self::assertSame(503, $controller->notify($notification, $checkout, $ref)->getStatusCode());
                    self::assertSame(400, $controller->notify(new Request(), $checkout, $ref)->getStatusCode());
                    $_ENV['PORTAL_DARKS_AUTOMATIC'] = '1';
                    $url1 = $checkout->start($uid, $ref, $units, 'fr');
                    self::assertSame($url1, $checkout->start($uid, $ref, $units, 'fr'));
                    self::assertSame(1, $created);
                    $checkout->sync($ref, 'tr_demo');
                    self::assertSame(0, $ledger->balance($uid)['available']);
                    $payment['status'] = 'paid';
                    $payment['paidAt'] = new DateTimeImmutable('-1 minute')->format('c');
                    $payment['mandateId'] = 'mdt_demo';
                    $db->beginTransaction();

                    try {
                        $payment['amountChargedBack'] = $payment['amount'];
                        $checkout->sync($ref, 'tr_demo');
                        unset($payment['amountChargedBack']);
                        $checkout->sync($ref, 'tr_demo');
                        self::assertSame(0, $ledger->balance($uid)['available']);
                        self::assertSame(0, $db->fetchOne('SELECT count(*) FROM darks_receipt WHERE purchase=?', [$ref]));
                    } finally {
                        $db->rollBack();
                    }
                    if ($units === 150) {
                        try {
                            $checkout->sync($ref, 'tr_demo');
                            self::fail('Expected lost response');
                        } catch (DomainException $e) {
                            self::assertSame('Lost response', $e->getMessage());
                        }
                        self::assertSame(0, $ledger->balance($uid)['available']);
                        $db->executeStatement("UPDATE darks_checkout SET attempted=now()-interval '2 hours' WHERE ref=?", [$ref]);
                    }
                    $_ENV['PORTAL_DARKS_AUTOMATIC'] = '0';
                    self::assertSame(503, $controller->notify($notification, $checkout, $ref)->getStatusCode());
                    self::assertSame(0, $ledger->balance($uid)['available']);
                    // A manual reconciliation remains possible during a webhook outage.
                    if ($units === 30) {
                        $checkout->sync($ref, 'tr_demo');
                        self::assertSame($units, $ledger->balance($uid)['available']);
                    }
                    $_ENV['PORTAL_DARKS_AUTOMATIC'] = '1';
                    $_ENV['PORTAL_DARKS_MOLLIE'] = '0';
                    self::assertFalse($checkout->available());
                    self::assertSame(200, $controller->notify($notification, $checkout, $ref)->getStatusCode());
                    self::assertSame(200, $controller->notify(clone $notification, $checkout, $ref)->getStatusCode());
                    $_ENV['PORTAL_DARKS_MOLLIE'] = '1';
                    self::assertSame($units, $ledger->balance($uid)['available']);
                    self::assertSame($units, $rights->summary($uid)['total']);
                    self::assertSame(0, $game->total($uid));
                    self::assertSame([], $notices->details('foreign', $ref, 'withdraw'));
                    self::assertSame([], $notices->details($uid, $ref, 'unknown'));
                    self::assertSame($ref, $notices->purchases($uid)[0]['ref']);
                    $notices->record($uid, $ref, 'withdraw', 'Client Test', 'client@example.org', 'fr');
                    $notices->record($uid, $ref, 'withdraw', 'Other Name', null, 'en');
                    self::assertSame([1, 0], [$notices->deliver(), $notices->deliver()]);
                    $db->executeStatement('UPDATE darks_notice SET retry_at=now() WHERE ref=?', [$ref]);
                    self::assertSame([0, 0], [$notices->deliver(), $notices->deliver()]);
                    self::assertCount(2, $outbox);
                    self::assertStringContainsString('Client Test', $outbox[1]);
                    self::assertStringContainsString('Je me rétracte', $outbox[1]);
                    self::assertStringContainsString($ref, $outbox[1]);
                    self::assertSame($units, $ledger->balance($uid)['available']);
                    $payment['amountRefunded'] = MollieApi::amount(1);
                    $checkout->sync($ref, 'tr_demo');
                    $checkout->sync($ref, 'tr_demo');
                    self::assertSame(1, $db->fetchOne('SELECT count(*) FROM darks_reversal WHERE ref=?', [$ref]));
                    self::assertSame($units, $ledger->balance($uid)['available']);
                    unset($payment['amountRefunded']);
                    if (!$plan['monthly']) {
                        self::assertSame([], $notices->details($uid, $ref, 'cancel'));
                    }
                    if ($plan['monthly']) {
                        $payment['id'] = 'tr_next';
                        $payment['subscriptionId'] = 'sub_demo';
                        $payment['sequenceType'] = 'recurring';
                        $payment['status'] = 'failed';
                        $checkout->sync($ref, 'tr_next');
                        self::assertSame($units, $ledger->balance($uid)['available']);
                        $db->executeStatement("UPDATE darks_receipt SET starts=date_trunc('second',now())-interval '1 month 1 day',ends=date_trunc('second',now())-interval '1 day' WHERE owner=?", [$uid]);
                        $db->executeStatement("UPDATE darks_checkout SET deadline=date_trunc('second',now())-interval '1 day' WHERE ref=?", [$ref]);
                        $contract['nextPaymentDate'] = new DateTimeImmutable('+28 days')->format('Y-m-d');
                        $payment['status'] = 'paid';
                        $checkout->sync($ref, 'tr_next');
                        $checkout->sync($ref, 'tr_next');
                        $active = $checkout->current($uid);
                        self::assertSame('active', $active['state']);
                        $notices->record($uid, $ref, 'cancel', 'Client Test', 'client@example.org', 'fr');

                        try {
                            $notices->process($ref, 'cancel');
                            self::fail('Expected provider outage');
                        } catch (DomainException $e) {
                            self::assertSame('Cancellation response lost', $e->getMessage());
                        }
                        self::assertNull($notices->details($uid, $ref, 'cancel')['confirmed']);
                        $notices->record($uid, $ref, 'cancel', 'Client Test', 'client@example.org', 'fr');
                        self::assertSame([0, 0], [$notices->deliver(), $notices->deliver()]);
                        self::assertCount(3, $outbox);
                        self::assertStringContainsString('Renouvellement arrêté', $outbox[2]);
                        self::assertNotEmpty($notices->details($uid, $ref, 'cancel')['confirmed']);
                        $canceled = $checkout->current($uid);
                        self::assertSame('canceled', $canceled['state']);
                        self::assertSame($active['deadline'], $canceled['deadline']);
                        self::assertSame($units, $canceled['plan']);

                        try {
                            $checkout->start($uid, bin2hex(random_bytes(16)), $units, 'fr');
                            self::fail('Overlapping subscription accepted');
                        } catch (DomainException $e) {
                            self::assertSame('Already subscribed', $e->getMessage());
                        }
                        $db->beginTransaction();

                        try {
                            $db->executeStatement("UPDATE darks_receipt SET ends=now()-interval '1 second' WHERE owner=? AND state='paid'", [$uid]);
                            self::assertSame([], $checkout->current($uid));
                            $payments->expire($uid);
                            self::assertSame(0, $ledger->balance($uid)['available']);
                        } finally {
                            $db->rollBack();
                        }
                        self::assertSame('canceled', $contract['status']);
                        self::assertSame($units, $ledger->balance($uid)['available']);
                    }
                    $db->beginTransaction();

                    try {
                        $rights->buy($uid, 1, 30);
                        self::assertSame($units - 30, $ledger->balance($uid)['available']);
                        $payments->settle('mollie', $uid, 'other_invoice', 'other_purchase', 'test.30', 30, 100, null, null, 'grant:other_invoice', 'mollie', 'paid');
                        $payment['amountChargedBack'] = $payment['amount'];
                        $checkout->sync($ref, $payment['id']);
                        $checkout->sync($ref, $payment['id']);
                        self::assertSame(30, $ledger->balance($uid)['available']);
                        self::assertSame(30, $rights->summary($uid)['permanent']);
                        self::assertTrue($rights->has($uid, 1));
                        self::assertSame('dispute', $db->fetchOne('SELECT state FROM darks_receipt WHERE invoice=?', ['mollie_' . $payment['id']]));
                        self::assertSame(2, $db->fetchOne('SELECT count(*) FROM darks_reversal WHERE ref=?', [$ref]));
                    } finally {
                        unset($payment['amountChargedBack']);
                        $db->rollBack();
                    }
                    $payment['amountRefunded'] = MollieApi::amount(1);
                    $payment['amountChargedBack'] = MollieApi::amount($plan['cents'] - 1);
                    $checkout->sync($ref, $payment['id']);
                    self::assertSame($units, $ledger->balance($uid)['available']);
                    if ($plan['monthly']) {
                        self::assertSame('canceled', $checkout->current($uid)['state']);
                    }
                    unset($payment['amountChargedBack']);
                    $payment['amountRefunded'] = $payment['amount'];
                    $checkout->sync($ref, $payment['id']);
                    $checkout->sync($ref, $payment['id']);
                    self::assertSame(0, $ledger->balance($uid)['available']);
                    self::assertSame([], $checkout->current($uid));
                } finally {
                    $db->rollBack();
                }
            }
        } finally {
            $_ENV = $env;
        }
    }
}
