<?php

declare(strict_types=1);

namespace App\Commerce;

use App\Entity\CommerceOffer;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use RuntimeException;

/** Explicit offline handoff. An altered quote needs review, never a silent upsert. */
final readonly class ImportCatalog
{
    public function __construct(private Connection $connection) {}

    /** @param iterable<array{product:string,variant:string,channel:string,currency:string,price:int|string}> $rows */
    public function import(iterable $rows): int
    {
        return $this->connection->transactional(static function (Connection $db) use ($rows): int {
            $inserted = 0;
            foreach ($rows as $row) {
                $price = filter_var($row['price'], FILTER_VALIDATE_INT);
                if (false === $price || $price > 2147483647) {
                    throw new InvalidArgumentException('Invalid minor units.');
                }

                $offer = new CommerceOffer($row['product'], $row['variant'], $row['channel'], $row['currency'], $price);
                if ($offer->preview()['payment']->getAmount() !== $price) {
                    throw new RuntimeException('Sylius total mismatch.');
                }

                $args = [$row['product'], $row['variant'], $row['channel'], $row['currency'], $price];
                $inserted += $db->executeStatement('INSERT INTO darkwood_portal_commerce_offer (product_code, variant_code, channel_code, currency, price) VALUES (?, ?, ?, ?, ?) ON CONFLICT DO NOTHING', $args);
                if (!$db->fetchOne('SELECT 1 FROM darkwood_portal_commerce_offer WHERE product_code=? AND variant_code=? AND channel_code=? AND currency=? AND price=?', $args)) {
                    throw new RuntimeException('Conflicting snapshot.');
                }
            }

            return $inserted;
        });
    }
}
