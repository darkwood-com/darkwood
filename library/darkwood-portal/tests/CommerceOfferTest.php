<?php

declare(strict_types=1);

namespace App\Tests;

use App\Commerce\ImportCatalog;
use App\Entity\CommerceOffer;
use Doctrine\DBAL\DriverManager;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class CommerceOfferTest extends TestCase
{
    public function testReplayAndConflictAreAtomicAndPaymentStaysInMemory(): void
    {
        $db = DriverManager::getConnection(['driver' => 'pdo_sqlite', 'memory' => true]);
        $db->executeStatement('CREATE TABLE darkwood_portal_commerce_offer (product_code TEXT, variant_code TEXT, channel_code TEXT, currency TEXT, price INTEGER, PRIMARY KEY (variant_code, channel_code))');
        $import = new ImportCatalog($db);
        $row = ['product' => 'test', 'variant' => 'one', 'channel' => 'local', 'currency' => 'EUR', 'price' => 777];
        self::assertSame(1, $import->import([$row]));
        self::assertSame(0, $import->import([$row]));

        try {
            $import->import([['variant' => 'two'] + $row, ['price' => 999] + $row]);
            self::fail('Conflicting snapshot accepted');
        } catch (RuntimeException $exception) {
            self::assertSame('Conflicting snapshot.', $exception->getMessage());
        }

        self::assertSame(1, $db->fetchOne('SELECT COUNT(*) FROM darkwood_portal_commerce_offer'));
        $quote = (new CommerceOffer('test', 'one', 'local', 'EUR', 777))->preview();
        self::assertFalse($quote['product']->isEnabled());
        self::assertSame(777, $quote['order']->getTotal());
        self::assertSame(777, $quote['payment']->getAmount());
        self::assertNull($quote['payment']->getMethod());
    }
}
