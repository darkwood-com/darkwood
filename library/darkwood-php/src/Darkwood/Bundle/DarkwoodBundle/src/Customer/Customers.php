<?php

declare(strict_types=1);

namespace Darkwood\Bundle\DarkwoodBundle\Customer;

use Darkwood\Bundle\DarkwoodBundle\Customer\Entity\Customer;
use Doctrine\DBAL\Connection;
use InvalidArgumentException;
use RuntimeException;

final readonly class Customers
{
    public function __construct(private Connection $connection) {}

    /** @return array{id: int, uid: string} */
    public function findOrCreate(string $email): array
    {
        $customer = new Customer($email);
        $email = $customer->getEmail();
        if ('' === $email || strlen($email) > 255) {
            throw new InvalidArgumentException('A customer requires an email of 1 to 255 bytes.');
        }

        // PostgreSQL arbitrates conflicting inserts even when two products use different databases.
        $this->connection->executeStatement(
            'INSERT INTO darkwood_bundle_customer (email, uid) VALUES (?, ?) ON CONFLICT (email) DO NOTHING',
            [$email, $customer->getUid()],
        );

        return $this->findByEmail($email) ?? throw new RuntimeException('The customer could not be resolved.');
    }

    /** @return array{id: int, uid: string}|null */
    public function findByEmail(string $email): ?array
    {
        $row = $this->connection->fetchAssociative(
            'SELECT id, uid FROM darkwood_bundle_customer WHERE email = ?',
            [Customer::normalizeEmail($email)],
        );

        return false === $row ? null : ['id' => (int) $row['id'], 'uid' => $row['uid']];
    }

    public function email(string $uid): string
    {
        $email = $this->connection->fetchOne('SELECT email FROM darkwood_bundle_customer WHERE uid = ?', [$uid]);

        return false === $email ? throw new RuntimeException('Unknown customer UID.') : $email;
    }
}
