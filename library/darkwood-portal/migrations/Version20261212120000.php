<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212120000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Link historical contact addresses to existing customers and drop the redundant contact email column.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL is required.');

        $this->addSql("SET LOCAL lock_timeout = '10s'");
        $this->addSql('LOCK TABLE darkwood_contact IN ACCESS EXCLUSIVE MODE');
        $this->addSql(<<<'SQL'
            UPDATE darkwood_contact AS contact
            SET customer_uid = customer.uid
            FROM darkwood_bundle_customer AS customer
            WHERE contact.customer_uid IS NULL
              AND customer.email = translate(
                  btrim(contact.email, chr(9) || chr(10) || chr(11) || chr(13) || chr(32)),
                  'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'
              )
            SQL);
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (
                    SELECT 1
                    FROM darkwood_contact AS contact
                    LEFT JOIN darkwood_bundle_customer AS customer ON customer.uid = contact.customer_uid
                    WHERE customer.uid IS NULL
                       OR (contact.email IS NOT NULL AND customer.email IS DISTINCT FROM translate(
                           btrim(contact.email, chr(9) || chr(10) || chr(11) || chr(13) || chr(32)),
                           'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'
                       ))
                ) THEN
                    RAISE EXCEPTION 'A historical contact address has no matching customer.';
                END IF;
            END
            $$
            SQL);
        $this->addSql('ALTER TABLE darkwood_contact ALTER COLUMN customer_uid SET NOT NULL, DROP COLUMN email');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL is required.');

        // Keep the repaired links. The previous application reads linked addresses from Customer.
        $this->addSql('ALTER TABLE darkwood_contact ADD COLUMN email VARCHAR(255) DEFAULT NULL, ALTER COLUMN customer_uid DROP NOT NULL');
    }
}
