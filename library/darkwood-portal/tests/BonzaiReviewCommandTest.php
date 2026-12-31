<?php

declare(strict_types=1);

namespace App\Tests;

use App\Command\BonzaiReviewCommand;
use App\Service\Bonzai\BonzaiApiClient;
use App\Service\Bonzai\BonzaiOrderVerifier;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\JsonMockResponse;

#[CoversClass(BonzaiReviewCommand::class)]
final class BonzaiReviewCommandTest extends TestCase
{
    public function testOperatorCanReviewOrdersWithoutLinkingAccountsOrCrediting(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE darkwood_portal_external_purchase (id INTEGER, provider TEXT, provider_purchase_id TEXT, user_uid TEXT, state TEXT, verified_at TEXT)');
        $db->insert('darkwood_portal_external_purchase', ['id' => 1, 'provider' => 'bonzai', 'provider_purchase_id' => '101', 'user_uid' => 'private-owner', 'state' => 'pending']);
        $db->executeStatement('PRAGMA query_only=ON');
        $response = ['product' => ['id' => 2168], 'price_id' => 42, 'amount_excl_vat' => '12.30', 'currency' => 'EUR', 'metadata' => ['secret' => 'private-data']];
        $http = new MockHttpClient([new JsonMockResponse(['id' => 101] + $response), new JsonMockResponse(['id' => 102] + $response), new JsonMockResponse(['id' => 103, 'product' => ['id' => 999]])]);
        $tester = new CommandTester(new BonzaiReviewCommand($db, new BonzaiOrderVerifier(new BonzaiApiClient($http, 'fixture'), '2168')));
        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertStringContainsString('101', $tester->getDisplay());
        self::assertStringNotContainsString('private-owner', $tester->getDisplay());
        self::assertSame(Command::INVALID, $tester->execute(['order' => 'x']));
        self::assertSame(Command::SUCCESS, $tester->execute(['order' => '101']));
        self::assertStringContainsString('12.30 EUR', $tester->getDisplay());
        self::assertStringNotContainsString('private-', $tester->getDisplay());
        self::assertSame(Command::SUCCESS, $tester->execute(['order' => '102']));
        self::assertStringContainsString('commande absente', $tester->getDisplay());
        self::assertSame(Command::FAILURE, $tester->execute(['order' => '103']));
    }
}
