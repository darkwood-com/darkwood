<?php

declare(strict_types=1);

namespace DoctrineMigrations;

use Doctrine\DBAL\Platforms\PostgreSQLPlatform;
use Doctrine\DBAL\Schema\Schema;
use Doctrine\Migrations\AbstractMigration;

final class Version20261212130000 extends AbstractMigration
{
    public function getDescription(): string
    {
        return 'Use Customer as the sole source of Portal account email addresses.';
    }

    public function up(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL is required.');

        $this->addSql("SET LOCAL lock_timeout = '10s'");
        $this->addSql('LOCK TABLE darkwood_user IN ACCESS EXCLUSIVE MODE');
        $this->addSql(<<<'SQL'
            DO $$
            BEGIN
                IF EXISTS (
                    SELECT 1
                    FROM darkwood_user AS account
                    LEFT JOIN darkwood_bundle_customer AS customer ON customer.id = account.customer_id
                    WHERE customer.id IS NULL OR customer.email IS DISTINCT FROM translate(
                        btrim(account.email, chr(9) || chr(10) || chr(11) || chr(13) || chr(32)),
                        'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'
                    )
                ) THEN
                    RAISE EXCEPTION 'A Portal account has a missing or mismatched customer address.';
                END IF;
            END
            $$
            SQL);
        $this->addSql('ALTER TABLE darkwood_user ADD COLUMN pending_customer_id INT DEFAULT NULL');
        $this->addSql('ALTER TABLE darkwood_user ADD CONSTRAINT fk_user_pending_customer FOREIGN KEY (pending_customer_id) REFERENCES darkwood_bundle_customer (id)');
        $this->addSql('CREATE INDEX idx_user_pending_customer ON darkwood_user (pending_customer_id)');
        $this->addSql('ALTER TABLE darkwood_user ADD CONSTRAINT chk_user_has_one_customer CHECK (num_nonnulls(customer_id, pending_customer_id) = 1)');
        $this->addSql('CREATE UNIQUE INDEX uniq_user_email_customer ON darkwood_user ((COALESCE(customer_id, pending_customer_id)))');
        $this->addSql('ALTER TABLE darkwood_user DROP COLUMN email');
    }

    public function down(Schema $schema): void
    {
        $this->abortIf(!$this->connection->getDatabasePlatform() instanceof PostgreSQLPlatform, 'PostgreSQL is required.');

        $this->addSql("SET LOCAL lock_timeout = '10s'");
        $this->addSql('ALTER TABLE darkwood_user ADD COLUMN email VARCHAR(255)');
        $this->addSql(<<<'SQL'
            UPDATE darkwood_user AS account
            SET email = customer.email
            FROM darkwood_bundle_customer AS customer
            WHERE customer.id = COALESCE(account.customer_id, account.pending_customer_id)
            SQL);
        $this->addSql('ALTER TABLE darkwood_user ALTER COLUMN email SET NOT NULL');
        $this->addSql('CREATE UNIQUE INDEX uniq_8d93d649e7927c74 ON darkwood_user (email)');
        $this->addSql(<<<'SQL'
            CREATE UNIQUE INDEX uniq_user_normalized_email ON darkwood_user (
                (translate(btrim(email, chr(9) || chr(10) || chr(11) || chr(13) || chr(32)),
                    'ABCDEFGHIJKLMNOPQRSTUVWXYZ', 'abcdefghijklmnopqrstuvwxyz'))
            )
            SQL);
        $this->addSql('ALTER TABLE darkwood_user DROP COLUMN pending_customer_id');
    }
}
